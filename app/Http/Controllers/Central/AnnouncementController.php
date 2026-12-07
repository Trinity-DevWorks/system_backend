<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\DTOs\Central\AnnouncementResponseData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\StoreAnnouncementRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Central\Announcement;
use App\Services\Central\AnnouncementService;
use App\Services\Central\PlatformEmailService;
use App\Support\ListPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Central → Announcements: messages shown inside tenants (banner + "What's new").
 */
class AnnouncementController extends Controller
{
    public function __construct(
        private readonly AnnouncementService $announcements,
        private readonly PlatformEmailService $platformEmail,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');

        return ListPagination::json(
            $this->announcements->paginate(
                ListPagination::search($request),
                is_string($status) ? $status : null,
                ListPagination::perPage($request)
            ),
            fn (Announcement $a): array => AnnouncementResponseData::fromModel($a)->toArray(),
            'Announcements fetched successfully.'
        );
    }

    public function store(StoreAnnouncementRequest $request): JsonResponse
    {
        $this->assertEmailReady($request);
        $userId = $request->user()?->getAuthIdentifier();

        return ApiResponse::created(
            $this->toArray($this->announcements->create($request->validated(), $userId !== null ? (string) $userId : null)),
            'Announcement created successfully.'
        );
    }

    public function show(Announcement $announcement): JsonResponse
    {
        return ApiResponse::success(
            $this->toArray($this->announcements->withCounts($announcement)),
            'Announcement fetched successfully.'
        );
    }

    public function update(StoreAnnouncementRequest $request, Announcement $announcement): JsonResponse
    {
        $this->assertEmailReady($request, $announcement);

        return ApiResponse::success(
            $this->toArray($this->announcements->update($announcement, $request->validated())),
            'Announcement updated successfully.'
        );
    }

    public function publish(Request $request, Announcement $announcement): JsonResponse
    {
        $published = $request->boolean('is_published', true);
        if ($published && $announcement->send_email && $announcement->emailed_at === null && ! $this->platformEmail->isReady()) {
            $this->emailNotReady();
        }

        return ApiResponse::success(
            $this->toArray($this->announcements->setPublished($announcement, $published)),
            $published ? 'Announcement published.' : 'Announcement unpublished.'
        );
    }

    public function stats(Announcement $announcement): JsonResponse
    {
        return ApiResponse::success($this->announcements->stats($announcement), 'Announcement stats fetched successfully.');
    }

    public function destroy(Announcement $announcement): JsonResponse
    {
        $this->announcements->delete($announcement);

        return ApiResponse::success(null, 'Announcement deleted successfully.');
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(Announcement $a): array
    {
        return AnnouncementResponseData::fromModel($a)->toArray();
    }

    /** An email copy needs the platform mailbox (Settings → Email); say so before saving. */
    private function assertEmailReady(Request $request, ?Announcement $existing = null): void
    {
        $alreadySent = $existing?->emailed_at !== null;
        if ($request->boolean('send_email') && $request->boolean('is_published') && ! $alreadySent && ! $this->platformEmail->isReady()) {
            $this->emailNotReady();
        }
    }

    private function emailNotReady(): never
    {
        abort(422, 'Set up the platform email (Settings → Email) to send announcements by email.', ['X-Error-Code' => 'EMAIL_NOT_CONFIGURED']);
    }
}
