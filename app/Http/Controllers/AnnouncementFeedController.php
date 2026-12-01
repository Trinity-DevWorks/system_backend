<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Models\Tenant;
use App\Services\Central\AnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tenant host: central announcements for the signed-in user (banner + "What's new" list).
 */
class AnnouncementFeedController extends Controller
{
    public function __construct(
        private readonly AnnouncementService $announcements,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            $this->announcements->feedForUser($this->tenant(), $this->userId($request)),
            'Announcements fetched successfully.'
        );
    }

    /** Body: `{ids: number[], action: "seen" | "read" | "dismissed"}`. */
    public function mark(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
            'action' => ['required', 'in:seen,read,dismissed'],
        ]);

        $this->announcements->mark($this->tenant(), $this->userId($request), $data['ids'], $data['action']);

        return ApiResponse::success(null, 'Saved.');
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return tenant();
    }

    private function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
