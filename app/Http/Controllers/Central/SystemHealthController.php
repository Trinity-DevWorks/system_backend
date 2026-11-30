<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\AuditWriter;
use App\Services\Central\SystemHealthService;
use App\Support\ListPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Central System health page: service checks, and failed background jobs (retry / delete).
 */
class SystemHealthController extends Controller
{
    public function __construct(
        private readonly SystemHealthService $health,
        private readonly AuditWriter $auditWriter,
    ) {}

    public function show(): JsonResponse
    {
        return ApiResponse::success($this->health->report(), 'System health checked.');
    }

    public function failedJobs(Request $request): JsonResponse
    {
        $result = $this->health->failedJobList(max(1, (int) $request->query('page', '1')), ListPagination::perPage($request));

        return ApiResponse::success($result, 'Failed jobs fetched successfully.');
    }

    public function retry(string $job): JsonResponse
    {
        $this->health->retry($job);
        $this->audit('failed_job_retried', ['job_id' => $job]);

        return ApiResponse::success(null, 'Job sent back to the queue.');
    }

    public function destroy(string $job): JsonResponse
    {
        $this->health->forget($job);
        $this->audit('failed_job_deleted', ['job_id' => $job]);

        return ApiResponse::success(null, 'Failed job deleted.');
    }

    public function retryAll(): JsonResponse
    {
        $count = $this->health->retryAll();
        $this->audit('failed_jobs_retried', ['count' => $count]);

        return ApiResponse::success(['count' => $count], 'Failed jobs sent back to the queue.');
    }

    public function destroyAll(): JsonResponse
    {
        $count = $this->health->forgetAll();
        $this->audit('failed_jobs_deleted', ['count' => $count]);

        return ApiResponse::success(['count' => $count], 'Failed jobs deleted.');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function audit(string $event, array $values): void
    {
        // No model is involved: the admin who acted is the subject (else it would show as "tenant unknown").
        $actor = auth()->user();
        $this->auditWriter->write(
            event: $event,
            auditable: $actor instanceof User ? $actor : null,
            newValues: $values,
            tags: 'central,system_health',
        );
    }
}
