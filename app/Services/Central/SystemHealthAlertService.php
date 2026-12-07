<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Models\Central\PlatformHealthAlert;
use App\Models\User;
use App\Support\FrontendUrl;
use Illuminate\Support\Carbon;

/**
 * System health email alerts. Every 5 minutes (scheduler) the checks of the System health page run;
 * the platform admins chosen in the settings get one email when a check turns red, a reminder while it
 * stays red, and (optionally) a note when it is back to normal.
 *
 * Runs in the scheduler process and sends right away (not queued), so a stuck queue is still reported.
 * The last state of each check is kept in the database, not Redis.
 */
final class SystemHealthAlertService
{
    /** A check that keeps going red and back is alerted at most once per this many minutes. */
    private const FLAP_MINUTES = 30;

    public const REMINDER_CHOICES = [0, 1, 3, 6, 12, 24];

    public const MAX_EXTRA_EMAILS = 10;

    public function __construct(
        private readonly SystemHealthService $health,
        private readonly PlatformEmailService $platformEmail,
        private readonly PlatformBrandingService $branding,
    ) {}

    public function settings(): PlatformHealthAlert
    {
        return PlatformHealthAlert::singleton();
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdateHealthAlertRequest
     */
    public function update(array $data): PlatformHealthAlert
    {
        $settings = $this->settings();
        $settings->update([
            'is_enabled' => (bool) $data['is_enabled'],
            'recipient_user_ids' => array_values(array_unique(array_map('strval', $data['recipient_user_ids'] ?? []))),
            'extra_emails' => array_values(array_unique(array_map(fn ($e): string => mb_strtolower(trim((string) $e)), $data['extra_emails'] ?? []))),
            'notify_recovery' => (bool) $data['notify_recovery'],
            'reminder_hours' => (int) $data['reminder_hours'],
        ]);

        return $settings->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(PlatformHealthAlert $s): array
    {
        $red = [];
        foreach ($s->check_states ?? [] as $key => $state) {
            if (($state['status'] ?? null) === 'error') {
                $red[] = ['key' => (string) $key, 'since' => $state['since'] ?? null, 'alerted_at' => $state['alerted_at'] ?? null];
            }
        }

        return [
            'is_enabled' => $s->is_enabled,
            'recipient_user_ids' => $s->recipient_user_ids ?? [],
            'extra_emails' => $s->extra_emails ?? [],
            'notify_recovery' => $s->notify_recovery,
            'reminder_hours' => $s->reminder_hours,
            'last_checked_at' => $s->last_checked_at?->toIso8601String(),
            'last_alert_at' => $s->last_alert_at?->toIso8601String(),
            'red_checks' => $red,
            'mailbox_ready' => $this->platformEmail->isReady(),
            'recipients_count' => count($this->recipients($s)),
        ];
    }

    /**
     * One run (scheduler): compare the checks with the last run and email what changed.
     *
     * @return array{new: list<string>, reminders: list<string>, recovered: list<string>, sent: int}
     */
    public function evaluate(): array
    {
        $settings = $this->settings();
        $result = ['new' => [], 'reminders' => [], 'recovered' => [], 'sent' => 0];
        if (! $settings->is_enabled) {
            return $result;
        }

        $now = Carbon::now();
        $report = $this->health->report();
        $previous = $settings->check_states ?? [];
        $states = [];
        $byKey = [];

        foreach ($report['checks'] as $check) {
            $key = $check['key'];
            $byKey[$key] = $check;
            $prev = $previous[$key] ?? null;
            $wasRed = ($prev['status'] ?? null) === 'error';
            $lastRedAlert = $this->time($prev['last_red_alert_at'] ?? null);

            $state = [
                'status' => $check['status'],
                'since' => ($prev['status'] ?? null) === $check['status'] ? ($prev['since'] ?? $now->toIso8601String()) : $now->toIso8601String(),
                'alerted_at' => null,
                'last_red_alert_at' => $lastRedAlert?->toIso8601String(),
            ];

            if ($check['status'] === 'error') {
                $alertedAt = $wasRed ? $this->time($prev['alerted_at'] ?? null) : null;
                if ($alertedAt === null) {
                    // Newly red (or the last email failed). Quiet if it flaps.
                    if ($lastRedAlert === null || $lastRedAlert->diffInMinutes($now) >= self::FLAP_MINUTES) {
                        $result['new'][] = $key;
                    } else {
                        $alertedAt = $lastRedAlert;
                    }
                } elseif ($settings->reminder_hours > 0 && $alertedAt->diffInMinutes($now) >= $settings->reminder_hours * 60) {
                    $result['reminders'][] = $key;
                }
                $state['alerted_at'] = $alertedAt?->toIso8601String();
            } elseif ($wasRed && ($prev['alerted_at'] ?? null) !== null && $settings->notify_recovery) {
                $result['recovered'][] = $key;
            }

            $states[$key] = $state;
        }

        $toAlert = [...$result['new'], ...$result['reminders']];
        if ($toAlert !== [] || $result['recovered'] !== []) {
            $result['sent'] = $this->send(
                $settings,
                array_map(fn (string $k): array => $byKey[$k], $result['new']),
                array_map(fn (string $k): array => $byKey[$k], $result['reminders']),
                $result['recovered'],
                false,
            );
            if ($result['sent'] > 0) {
                foreach ($toAlert as $key) {
                    $states[$key]['alerted_at'] = $now->toIso8601String();
                    $states[$key]['last_red_alert_at'] = $now->toIso8601String();
                }
                $settings->last_alert_at = $now;
            }
            // If nothing could be sent, `alerted_at` stays empty and the next run tries again.
        }

        $settings->check_states = $states;
        $settings->last_checked_at = $now;
        $settings->saveQuietly();

        return $result;
    }

    /**
     * Emails the current state to the recipients now ("Send test alert").
     *
     * @return array{sent: int, recipients: int}
     */
    public function sendTest(): array
    {
        $settings = $this->settings();
        if (! $this->platformEmail->isReady()) {
            abort(422, 'Set up the platform email (Settings → Email) first.', ['X-Error-Code' => 'EMAIL_NOT_CONFIGURED']);
        }
        $recipients = $this->recipients($settings);
        if ($recipients === []) {
            abort(422, 'Choose at least one person or email address and save first.', ['X-Error-Code' => 'HEALTH_ALERT_NO_RECIPIENTS']);
        }

        $red = array_values(array_filter($this->health->report()['checks'], fn (array $c): bool => $c['status'] === 'error'));
        $sent = $this->send($settings, $red, [], [], true);

        return ['sent' => $sent, 'recipients' => count($recipients)];
    }

    /**
     * @return list<string>
     */
    public function recipients(PlatformHealthAlert $settings): array
    {
        $ids = $settings->recipient_user_ids ?? [];
        $emails = $ids === [] ? [] : User::query()
            ->whereIn('id', $ids)
            ->whereNotNull('central_role_id')
            ->where('is_active', true)
            ->pluck('email')
            ->map(fn ($e): string => mb_strtolower((string) $e))
            ->all();

        return array_values(array_unique(array_filter([...$emails, ...($settings->extra_emails ?? [])])));
    }

    /**
     * @param  list<array{key: string, status: string, details: array<string, mixed>}>  $new
     * @param  list<array{key: string, status: string, details: array<string, mixed>}>  $reminders
     * @param  list<string>  $recovered
     * @return int emails sent
     */
    private function send(PlatformHealthAlert $settings, array $new, array $reminders, array $recovered, bool $test): int
    {
        $platform = (string) $this->branding->get()->name;
        $locale = 'en';
        $problems = count($new) + count($reminders);

        $subject = $test
            ? __('platform_emails.health.subject_test', ['platform' => $platform], $locale)
            : ($problems > 0
                ? trans_choice('platform_emails.health.subject_problems', $problems, ['platform' => $platform, 'count' => $problems], $locale)
                : __('platform_emails.health.subject_recovered', ['platform' => $platform], $locale));

        $lines = [];
        $lines[] = $test
            ? __('platform_emails.health.intro_test', ['platform' => $platform, 'time' => Carbon::now()->toDayDateTimeString()], $locale)
            : __('platform_emails.health.intro', ['platform' => $platform, 'time' => Carbon::now()->toDayDateTimeString()], $locale);

        if ($test && $new === []) {
            $lines[] = '';
            $lines[] = (string) __('platform_emails.health.all_ok', [], $locale);
        }
        if ($new !== []) {
            $lines[] = '';
            $lines[] = (string) __($test ? 'platform_emails.health.heading_red_now' : 'platform_emails.health.heading_new', [], $locale);
            foreach ($new as $check) {
                $lines[] = '• '.$this->describe($check, $locale);
            }
        }
        if ($reminders !== []) {
            $lines[] = '';
            $lines[] = (string) __('platform_emails.health.heading_still', [], $locale);
            foreach ($reminders as $check) {
                $lines[] = '• '.$this->describe($check, $locale);
            }
        }
        if ($recovered !== []) {
            $lines[] = '';
            $lines[] = (string) __('platform_emails.health.heading_recovered', [], $locale);
            foreach ($recovered as $key) {
                $lines[] = '• '.$this->label($key, $locale);
            }
        }
        $lines[] = '';
        $lines[] = (string) __('platform_emails.health.footer', [], $locale);

        $url = $this->centralUrl('/central/system-health');
        $sent = 0;
        foreach ($this->recipients($settings) as $to) {
            $ok = $this->platformEmail->sendMessage(
                to: $to,
                subject: (string) $subject,
                body: implode("\n", array_map('strval', $lines)),
                actionText: (string) __('platform_emails.health.action', [], $locale),
                actionUrl: $url,
                locale: $locale,
                context: 'System health alert',
            );
            $sent += $ok ? 1 : 0;
        }

        return $sent;
    }

    /**
     * @param  array{key: string, status: string, details: array<string, mixed>}  $check
     */
    private function describe(array $check, string $locale): string
    {
        $d = $check['details'];
        $label = $this->label($check['key'], $locale);

        if (isset($d['error']) && is_string($d['error'])) {
            return $label.' — '.$d['error'];
        }

        $detail = match ($check['key']) {
            'queue' => __('platform_emails.health.detail_queue', [
                'minutes' => (int) round(((int) ($d['oldest_pending_seconds'] ?? 0)) / 60),
                'pending' => (int) ($d['pending'] ?? 0),
            ], $locale),
            'scheduler' => ($d['last_run_at'] ?? null) === null
                ? __('platform_emails.health.detail_scheduler_never', [], $locale)
                : __('platform_emails.health.detail_scheduler', ['minutes' => (int) round(((int) ($d['seconds_ago'] ?? 0)) / 60)], $locale),
            'failed_jobs' => __('platform_emails.health.detail_failed_jobs', ['count' => (int) ($d['last_24h'] ?? 0)], $locale),
            'disk' => __('platform_emails.health.detail_disk', ['percent' => (int) ($d['used_percent'] ?? 0)], $locale),
            'realtime' => __('platform_emails.health.detail_realtime', ['address' => (string) ($d['address'] ?? '')], $locale),
            'app' => __('platform_emails.health.detail_app', [], $locale),
            default => '',
        };

        return $detail !== '' ? $label.' — '.$detail : $label;
    }

    private function label(string $key, string $locale): string
    {
        $text = __("platform_emails.health.checks.{$key}", [], $locale);

        return is_string($text) && $text !== "platform_emails.health.checks.{$key}" ? $text : $key;
    }

    private function centralUrl(string $path): string
    {
        $host = (string) (config('tenancy.central_domains')[0] ?? '');

        return $host !== '' ? FrontendUrl::baseForHost($host).$path : '';
    }

    private function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
