<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\StoreTenantRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Tenant;
use App\Services\TenantProvisioner;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class TenantController extends Controller
{
    private const RESERVED_TENANT_SLUGS = TenantProvisioner::RESERVED_TENANT_SLUGS;

    public function __construct(private readonly TenantProvisioner $provisioner) {}

    public function lookupByName(string $name): JsonResponse
    {
        $name = strtolower(trim($name));

        if ($name === '' || in_array($name, self::RESERVED_TENANT_SLUGS, true)) {
            return ApiResponse::notFound('Tenant not found.', 'TENANT_NOT_FOUND');
        }

        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/', $name) || strlen($name) > 63) {
            return ApiResponse::notFound('Tenant not found.', 'TENANT_NOT_FOUND');
        }

        $tenant = Tenant::query()->whereKey($name)->first();

        if ($tenant === null) {
            return ApiResponse::notFound('Tenant not found.', 'TENANT_NOT_FOUND');
        }

        $payload = [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
            ],
        ];

        $response = ApiResponse::success($payload, 'Tenant found.');
        $decoded = json_decode($response->content(), true);
        if (is_array($decoded)) {
            // inventory-management-backend compatibility: flat `tenant` id string for middleware / clients
            $decoded['tenant'] = $tenant->id;
        }

        return response()->json($decoded, $response->status());
    }

    public function index(): JsonResponse
    {
        $tenants = Tenant::query()
            ->with('domains')
            ->orderBy('created_at')
            ->get();

        return ApiResponse::success($tenants, 'Tenants fetched successfully.');
    }

    public function store(StoreTenantRequest $request): JsonResponse
    {
        /** @var array{name: string, domain: string, email: string, password: string} $validated */
        $validated = $request->validated();

        try {
            $result = $this->provisioner->create(
                $validated['name'],
                $validated['domain'],
                $validated['email'],
                $validated['password'],
            );
        } catch (RuntimeException $e) {
            return ApiResponse::error('Failed to create tenant owner user.', 500, null, [], null, null, 'TENANT_OWNER_CREATE_FAILED');
        }

        return ApiResponse::created([
            'tenant' => $result['tenant']->load('domains'),
            'modules' => $result['modules'],
            'owner' => $result['owner'],
        ], 'Tenant created successfully.');
    }
}
