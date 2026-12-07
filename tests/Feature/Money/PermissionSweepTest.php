<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Models\User;
use App\Modules\Branch\Models\Branch;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Services\PermissionService;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;

/** Every tenant API route, as a user whose role may do nothing and as the owner. */
class PermissionSweepTest extends MoneyTestCase
{
    /** Routes every signed-in user may call (their own profile, notifications, shared reference data). */
    private const OPEN = [
        'auth/', 'branch-context', 'broadcasting/auth', 'company-profile', 'company-settings', 'countries', 'notifications', 'overview',
        'tenant/assigned-modules', 'sanctum/', 'storage/', 'tenancy/', 'api', 'announcements',
    ];

    /** Their permission depends on the request (document type, direction), so they need a valid one to refuse it. */
    private const CHECKED_INSIDE = [
        ['GET', 'document-emails/defaults?type=sales_invoice&id=00000000-0000-7000-8000-000000000000&locale=en', []],
        ['GET', 'document-emails?type=sales_invoice&id=00000000-0000-7000-8000-000000000000', []],
        ['POST', 'document-emails', ['type' => 'sales_invoice', 'id' => '00000000-0000-7000-8000-000000000000', 'to' => ['a@b.test'], 'subject' => 'x', 'body' => 'x', 'locale' => 'en']],
        ['POST', 'budgets/check', ['source' => 'expense_voucher', 'id' => '00000000-0000-7000-8000-000000000000']],
        ['PUT', 'accounting/period', ['books_closed_through' => '2026-01-31']],
    ];

    public function test_a_user_without_permissions_is_refused_everywhere(): void
    {
        $this->signInWithoutPermissions();

        $problems = [];
        foreach ($this->routes() as [$method, $uri]) {
            if (str_contains($uri, '{') || collect(self::CHECKED_INSIDE)->contains(fn (array $c): bool => $c[0] === $method && strtok($c[1], '?') === $uri)) {
                continue;
            }
            $status = $this->send($method, $uri)->getStatusCode();
            if (! in_array($status, [401, 403], true)) {
                $problems[] = "{$method} {$uri} => {$status}";
            }
        }
        foreach (self::CHECKED_INSIDE as [$method, $uri, $body]) {
            $response = $this->send($method, $uri, $body);
            if ($response->getStatusCode() !== 403) {
                $problems[] = "{$method} {$uri} => ".$response->getStatusCode().' '.mb_substr((string) $response->getContent(), 0, 200);
            }
        }
        $this->assertSame([], $problems);
    }

    public function test_every_single_record_route_is_guarded(): void
    {
        // Own record, or checked in the controller (below; lookups: LookupController with LookupAccess).
        $open = ['api/tenants/{tenant}/modules', 'notifications/{notification}/read', 'lookups/{lookup}', 'lookups/{lookup}/{id}', 'auth/sessions/{session}', 'api/auth/sessions/{session}'];
        $problems = [];
        foreach ($this->allRoutes() as $route) {
            $guarded = collect($route->gatherMiddleware())->contains(fn ($m): bool => is_string($m) && (str_contains($m, 'check.permission') || str_contains($m, 'check.central.permission') || str_contains($m, 'check.lookup')));
            if (! $guarded && str_contains($route->uri(), '{') && ! in_array($route->uri(), $open, true) && ! str_starts_with($route->uri(), 'users/{user}/attachments')) {
                $problems[] = $route->uri();
            }
        }
        $this->assertSame([], $problems);

        // One transfer stays on the way: its value is not in any warehouse.
        $this->checkBooks = false;
        $this->opening(10, 1);
        $real = [
            'sales-invoices/'.$this->sell(1, 10)['id'],
            'purchase-invoices/'.$this->purchase(1, 1)['id'],
            'stock/goods-receipts/'.$this->receive(1, 1)['id'],
            'stock/transfers/'.$this->dispatchTransfer(1)['id'],
            'customers/'.$this->ids['customer'],
            'suppliers/'.$this->ids['supplier'],
            'items/'.$this->ids['item'],
            'users/'.$this->tenantUser->id,
            'users/'.$this->tenantUser->id.'/attachments',
        ];
        $this->signInWithoutPermissions();
        foreach ($real as $path) {
            foreach (['GET', 'DELETE'] as $method) {
                if ($method === 'DELETE' && str_ends_with($path, '/attachments')) {
                    continue;
                }
                $this->assertSame(403, $this->send($method, $path)->getStatusCode(), "{$method} {$path}");
            }
            foreach (['post', 'reverse'] as $action) {
                $this->assertContains($this->send('POST', "{$path}/{$action}")->getStatusCode(), [403, 404, 405], "POST {$path}/{$action}");
            }
        }
        foreach ($this->routes() as [$method, $uri]) {
            if (! str_contains($uri, '{')) {
                continue;
            }
            foreach (['1', '00000000-0000-7000-8000-000000000000'] as $id) {
                $status = $this->send($method, (string) preg_replace('/\{[^}]+\}/', $id, $uri))->getStatusCode();
                if (! in_array($status, [401, 403, 404], true)) {
                    $problems[] = "{$method} {$uri} ({$id}) => {$status}";
                }
            }
        }
        $this->assertSame([], $problems);
    }

    public function test_malformed_input_is_refused_not_a_crash(): void
    {
        $this->send('GET', 'brands/abc')->assertNotFound();
        $this->send('DELETE', 'warehouses/abc')->assertNotFound();
        $this->send('POST', 'notifications/abc/read')->assertNotFound();
        $this->send('GET', 'stock/movements/abc')->assertNotFound();
        $this->send('GET', 'sales-credit-notes/invoice-lines')->assertNotFound();
        $this->send('GET', 'purchase-invoices?from=zz')->assertStatus(422)->assertJsonPath('code', 'INVALID_DATE');
    }

    public function test_the_owner_can_open_every_list_and_report(): void
    {
        $this->opening(10, 1);
        $this->sell(2, 10);
        $problems = [];
        foreach ($this->routes() as [$method, $uri]) {
            if ($method !== 'GET' || str_contains($uri, '{')) {
                continue;
            }
            $response = $this->send('GET', $uri);
            $status = $response->getStatusCode();
            if ($status === 403 || $status >= 500) {
                $problems[] = "{$uri} => {$status} ".mb_substr((string) $response->getContent(), 0, 160);
            }
        }
        $this->assertSame([], $problems);
    }

    public function test_every_route_permission_exists_in_the_catalog(): void
    {
        $known = $this->tenant->run(fn (): array => Permission::query()->pluck('resource_key')->all());
        $problems = [];
        foreach ($this->allRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/^check\.permission:([a-z_]+)/', $middleware, $m) && ! in_array($m[1], $known, true)) {
                    $problems[] = $route->uri().' '.$middleware;
                }
            }
        }
        $this->assertSame([], $problems);
    }

    private function signInWithoutPermissions(): void
    {
        $this->token = $this->tenant->run(function (): string {
            $role = Role::query()->create(['name' => 'Nothing', 'is_active' => true]);
            $user = User::factory()->create(['name' => 'Nobody', 'email' => 'nobody@test.local', 'is_active' => true]);
            $user->branches()->attach(Branch::query()->where('is_default', true)->value('id'), ['role_id' => $role->id]);
            app(PermissionService::class)->invalidateCacheForAllUsers();

            return $user->createToken('nobody')->plainTextToken;
        });
    }

    /** @return list<array{string, string}> */
    private function routes(): array
    {
        $out = [];
        foreach ($this->allRoutes() as $route) {
            $uri = $route->uri();
            if ($uri === '/' || collect(self::OPEN)->contains(fn (string $open): bool => str_starts_with($uri, $open))) {
                continue;
            }
            $out[] = [$route->methods()[0], $uri];
        }

        return $out;
    }

    /** @return list<Route> */
    private function allRoutes(): array
    {
        return array_values(array_filter(
            iterator_to_array(Routes::getRoutes()),
            fn (Route $route): bool => collect($route->gatherMiddleware())->contains(fn ($m): bool => is_string($m) && str_contains($m, 'auth:')),
        ));
    }
}
