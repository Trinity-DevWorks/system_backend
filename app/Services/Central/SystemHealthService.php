<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Models\Tenant;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Database\Query\Builder;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

/**
 * Central System health page: is each service the ERP depends on working?
 * Every check is "ok", "warning" or "error" with a short detail; a check that throws is "error".
 *
 * Two values come from elsewhere: the scheduler writes a heartbeat every minute
 * (bootstrap/app.php) and every processed job stamps the last-processed time (AppServiceProvider).
 */
final class SystemHealthService
{
    public const SCHEDULER_HEARTBEAT_KEY = 'system.health.scheduler_last_run';

    public const QUEUE_LAST_PROCESSED_KEY = 'system.health.queue_last_processed';

    /** Scheduler runs every minute: late after 3, stopped after 10. */
    private const SCHEDULER_WARN_SECONDS = 180;

    private const SCHEDULER_ERROR_SECONDS = 600;

    /** A job waiting this long means the worker is slow (warn) or stopped (error). */
    private const QUEUE_WARN_SECONDS = 120;

    private const QUEUE_ERROR_SECONDS = 600;

    private const DISK_WARN_PERCENT = 80;

    private const DISK_ERROR_PERCENT = 95;

    private const FAILED_JOBS_WINDOW_HOURS = 24;

    public function __construct(
        private readonly PlatformEmailService $platformEmail,
        private readonly QueueFactory $queues,
        private readonly FailedJobProviderInterface $failer,
    ) {}

    /**
     * @return array{status: string, checked_at: string, checks: list<array{key: string, status: string, details: array<string, mixed>}>}
     */
    public function report(): array
    {
        $checks = [
            $this->run('database', fn (): array => $this->database()),
            $this->run('redis', fn (): array => $this->redis()),
            $this->run('queue', fn (): array => $this->queue()),
            $this->run('scheduler', fn (): array => $this->scheduler()),
            $this->run('failed_jobs', fn (): array => $this->failedJobs()),
            $this->run('mail', fn (): array => $this->mail()),
            $this->run('realtime', fn (): array => $this->realtime()),
            $this->run('disk', fn (): array => $this->disk()),
            $this->run('app', fn (): array => $this->app()),
        ];

        $statuses = array_column($checks, 'status');
        $overall = in_array('error', $statuses, true) ? 'error' : (in_array('warning', $statuses, true) ? 'warning' : 'ok');

        return ['status' => $overall, 'checked_at' => now()->toIso8601String(), 'checks' => $checks];
    }

    /**
     * Failed background jobs, newest first.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function failedJobList(int $page, int $perPage): array
    {
        $query = $this->failedJobsTable();
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('failed_at')
            ->forPage(max(1, $page), $perPage)
            ->get(['uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(fn (object $row): array => $this->failedJobRow($row))
            ->all();

        return ['rows' => array_values($rows), 'total' => $total];
    }

    /** Puts the failed job back on its queue. */
    public function retry(string $uuid): void
    {
        $this->assertFailedJobExists($uuid);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
    }

    public function forget(string $uuid): void
    {
        $this->assertFailedJobExists($uuid);
        $this->failer->forget($uuid);
    }

    /** @return int number of jobs put back */
    public function retryAll(): int
    {
        $count = $this->failedJobsTable()->count();
        if ($count > 0) {
            Artisan::call('queue:retry', ['id' => ['all']]);
        }

        return $count;
    }

    /** @return int number of jobs deleted */
    public function forgetAll(): int
    {
        $count = $this->failedJobsTable()->count();
        $this->failer->flush();

        return $count;
    }

    /**
     * @param  callable(): array{status: string, details: array<string, mixed>}  $check
     * @return array{key: string, status: string, details: array<string, mixed>}
     */
    private function run(string $key, callable $check): array
    {
        try {
            return ['key' => $key, ...$check()];
        } catch (Throwable $e) {
            return ['key' => $key, 'status' => 'error', 'details' => ['error' => Str::limit($e->getMessage(), 300)]];
        }
    }

    /** @return array{status: string, details: array<string, mixed>} */
    private function database(): array
    {
        $connection = DB::connection(config('tenancy.database.central_connection'));
        $started = microtime(true);
        $connection->select('select 1');
        $ms = (int) round((microtime(true) - $started) * 1000);

        $size = $connection->getDriverName() === 'pgsql'
            ? (int) ($connection->selectOne('select pg_database_size(current_database()) as size')->size ?? 0)
            : null;

        return [
            'status' => $ms > 500 ? 'warning' : 'ok',
            'details' => ['latency_ms' => $ms, 'tenants' => Tenant::query()->count(), 'size_bytes' => $size],
        ];
    }

    /** @return array{status: string, details: array<string, mixed>} */
    private function redis(): array
    {
        $redis = Redis::connection();
        $started = microtime(true);
        $redis->ping();
        $ms = (int) round((microtime(true) - $started) * 1000);

        $info = $redis->info('memory');
        $memory = is_array($info) ? ($info['used_memory_human'] ?? $info['Memory']['used_memory_human'] ?? null) : null;

        return [
            'status' => $ms > 200 ? 'warning' : 'ok',
            'details' => ['latency_ms' => $ms, 'memory' => is_string($memory) ? $memory : null],
        ];
    }

    /** @return array{status: string, details: array<string, mixed>} */
    private function queue(): array
    {
        $driver = (string) config('queue.default');
        $queue = $this->queues->connection();
        $lastProcessed = $this->timestamp(Cache::get(self::QUEUE_LAST_PROCESSED_KEY));

        if ($driver === 'sync') {
            return ['status' => 'ok', 'details' => ['driver' => $driver, 'sync' => true]];
        }

        $pending = $queue->size();
        $oldestAge = null;
        if ($queue instanceof RedisQueue) {
            $pending = $queue->pendingSize();
            $created = $queue->creationTimeOfOldestPendingJob();
            $oldestAge = is_numeric($created) ? max(0, time() - (int) $created) : null;
        }

        $status = 'ok';
        if ($oldestAge !== null && $oldestAge >= self::QUEUE_ERROR_SECONDS) {
            $status = 'error';
        } elseif ($oldestAge !== null && $oldestAge >= self::QUEUE_WARN_SECONDS) {
            $status = 'warning';
        }

        return [
            'status' => $status,
            'details' => [
                'driver' => $driver,
                'pending' => $pending,
                'oldest_pending_seconds' => $oldestAge,
                'last_processed_at' => $lastProcessed?->toIso8601String(),
            ],
        ];
    }

    /** @return array{status: string, details: array<string, mixed>} */
    private function scheduler(): array
    {
        $lastRun = $this->timestamp(Cache::get(self::SCHEDULER_HEARTBEAT_KEY));
        if ($lastRun === null) {
            return ['status' => 'error', 'details' => ['last_run_at' => null]];
        }

        $age = max(0, now()->getTimestamp() - $lastRun->getTimestamp());
        $status = $age >= self::SCHEDULER_ERROR_SECONDS ? 'error' : ($age >= self::SCHEDULER_WARN_SECONDS ? 'warning' : 'ok');

        return ['status' => $status, 'details' => ['last_run_at' => $lastRun->toIso8601String(), 'seconds_ago' => $age]];
    }

    /** @return array{status: string, details: array<string, mixed>} */
    private function failedJobs(): array
    {
        $total = $this->failedJobsTable()->count();
        $recent = $this->failedJobsTable()->where('failed_at', '>=', now()->subHours(self::FAILED_JOBS_WINDOW_HOURS))->count();

        return [
            'status' => $recent > 0 ? 'error' : ($total > 0 ? 'warning' : 'ok'),
            'details' => ['total' => $total, 'last_24h' => $recent],
        ];
    }

    /** @return array{status: string, details: array<string, mixed>} */
    private function mail(): array
    {
        $ready = $this->platformEmail->isReady();

        return ['status' => $ready ? 'ok' : 'warning', 'details' => ['configured' => $ready, 'mailer' => (string) config('mail.default')]];
    }

    /** @return array{status: string, details: array<string, mixed>} */
    private function realtime(): array
    {
        $driver = (string) config('broadcasting.default');
        if ($driver !== 'reverb') {
            return ['status' => 'ok', 'details' => ['driver' => $driver, 'enabled' => false]];
        }

        $host = (string) (config('reverb.servers.reverb.host') ?: '127.0.0.1');
        $host = $host === '0.0.0.0' ? '127.0.0.1' : $host;
        $port = (int) config('reverb.servers.reverb.port', 8080);

        $started = microtime(true);
        $socket = @fsockopen($host, $port, $errno, $errstr, 1.0);
        $reachable = is_resource($socket);
        if ($reachable) {
            fclose($socket);
        }

        return [
            'status' => $reachable ? 'ok' : 'error',
            'details' => [
                'driver' => $driver,
                'enabled' => true,
                'address' => $host.':'.$port,
                'reachable' => $reachable,
                'latency_ms' => $reachable ? (int) round((microtime(true) - $started) * 1000) : null,
            ],
        ];
    }

    /** @return array{status: string, details: array<string, mixed>} */
    private function disk(): array
    {
        $path = storage_path();
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);
        if ($total === false || $free === false || $total <= 0) {
            return ['status' => 'warning', 'details' => ['unknown' => true]];
        }

        $usedPercent = (int) round((($total - $free) / $total) * 100);
        $status = $usedPercent >= self::DISK_ERROR_PERCENT ? 'error' : ($usedPercent >= self::DISK_WARN_PERCENT ? 'warning' : 'ok');

        return [
            'status' => $status,
            'details' => ['used_percent' => $usedPercent, 'free_bytes' => (int) $free, 'total_bytes' => (int) $total],
        ];
    }

    /** @return array{status: string, details: array<string, mixed>} */
    private function app(): array
    {
        $environment = (string) config('app.env');
        $debug = (bool) config('app.debug');

        return [
            // Debug mode shows error details to users: never in production.
            'status' => $debug && $environment === 'production' ? 'error' : 'ok',
            'details' => [
                'environment' => $environment,
                'debug' => $debug,
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
            ],
        ];
    }

    /**
     * @return Builder
     */
    private function failedJobsTable()
    {
        return DB::connection((string) config('queue.failed.database'))->table((string) config('queue.failed.table', 'failed_jobs'));
    }

    private function assertFailedJobExists(string $uuid): void
    {
        if (! $this->failedJobsTable()->where('uuid', $uuid)->exists()) {
            abort(404, 'Failed job not found.', ['X-Error-Code' => 'FAILED_JOB_NOT_FOUND']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function failedJobRow(object $row): array
    {
        $payload = json_decode((string) $row->payload, true);
        $payload = is_array($payload) ? $payload : [];
        $exception = (string) $row->exception;

        return [
            'id' => (string) $row->uuid,
            'job' => class_basename((string) ($payload['displayName'] ?? 'Unknown')),
            'job_class' => (string) ($payload['displayName'] ?? ''),
            'tenant_id' => isset($payload['tenant_id']) ? (string) $payload['tenant_id'] : null,
            'queue' => (string) $row->queue,
            'connection' => (string) $row->connection,
            'attempts' => isset($payload['attempts']) ? (int) $payload['attempts'] : null,
            // First line is the message; the full trace is for the details view.
            'error' => Str::limit(strtok($exception, "\n") ?: '', 300),
            'exception' => Str::limit($exception, 8000),
            'failed_at' => $this->timestamp($row->failed_at)?->toIso8601String(),
        ];
    }

    private function timestamp(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value)
            ? Carbon::createFromTimestamp((int) $value)
            : Carbon::parse((string) $value);
    }
}
