<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ModuleEntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Server tools used by deploy/scripts: tenants:create (create-tenant.sh) and the safety lock of
 * staging:reset (reset-staging.sh). The reset itself is not run here: it would wipe the shared
 * test database.
 */
final class TenantCommandsTest extends TestCase
{
    use RefreshDatabase;

    /** Tenant schemas are created by DDL on their own connection: no wrapping transaction. */
    protected array $connectionsToTransact = [];

    private const TENANT_ID = 'cmd-test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.central_domains' => ['staging.test']]);
        // On servers ModuleSeeder loads the module catalog (reset-staging.sh does it too).
        app(ModuleEntitlementService::class)->syncCatalog();
        $this->removeTestTenant();
    }

    protected function tearDown(): void
    {
        putenv('TENANT_OWNER_PASSWORD');
        $this->removeTestTenant();
        parent::tearDown();
    }

    public function test_creates_company_with_owner_on_main_domain(): void
    {
        putenv('TENANT_OWNER_PASSWORD=Str0ng-Passw0rd!x');

        $this->artisan('tenants:create', ['name' => 'Command Test', 'subdomain' => self::TENANT_ID, 'email' => 'owner@cmd.test'])
            ->expectsOutputToContain('https://cmd-test.staging.test')
            ->assertSuccessful();

        $tenant = Tenant::query()->with('domains')->findOrFail(self::TENANT_ID);
        $this->assertSame('Command Test', $tenant->name);
        $this->assertSame(['cmd-test.staging.test'], $tenant->domains->pluck('domain')->all());

        $owner = $tenant->run(fn () => User::query()->where('email', 'owner@cmd.test')->first());
        $this->assertNotNull($owner);
        $this->assertTrue($tenant->run(fn () => Hash::check('Str0ng-Passw0rd!x', $owner->password)));
    }

    public function test_all_modules_option_turns_on_every_module_and_owner_gets_owner_role(): void
    {
        putenv('TENANT_OWNER_PASSWORD=Str0ng-Passw0rd!x');

        $this->artisan('tenants:create', [
            'name' => 'Command Test', 'subdomain' => self::TENANT_ID, 'email' => 'owner@cmd.test', '--all-modules' => true,
        ])->assertSuccessful();

        $all = Module::query()->pluck('code')->sort()->values()->all();
        $this->assertGreaterThan(1, count($all));
        $granted = collect(app(ModuleEntitlementService::class)->codesForTenant(self::TENANT_ID))->sort()->values()->all();
        $this->assertSame($all, $granted);

        $tenant = Tenant::query()->findOrFail(self::TENANT_ID);
        $ownerHasOwnerRole = $tenant->run(function (): bool {
            $owner = User::query()->where('email', 'owner@cmd.test')->firstOrFail();
            $ownerRoleId = DB::table('roles')->where('name', 'Owner')->value('id');

            return $owner->branches()->wherePivot('role_id', $ownerRoleId)->exists();
        });
        $this->assertTrue($ownerHasOwnerRole);
    }

    public function test_rejects_underscores_reserved_names_and_weak_passwords(): void
    {
        putenv('TENANT_OWNER_PASSWORD=Str0ng-Passw0rd!x');
        $this->artisan('tenants:create', ['name' => 'X', 'subdomain' => 'bad_name', 'email' => 'o@x.test'])->assertFailed();
        $this->artisan('tenants:create', ['name' => 'X', 'subdomain' => 'admin', 'email' => 'o@x.test'])->assertFailed();

        putenv('TENANT_OWNER_PASSWORD=short');
        $this->artisan('tenants:create', ['name' => 'X', 'subdomain' => 'weakpw', 'email' => 'o@x.test'])->assertFailed();

        $this->assertSame(0, Tenant::query()->whereIn('id', ['bad_name', 'admin', 'weakpw'])->count());
    }

    public function test_reset_refuses_outside_staging_and_local(): void
    {
        config(['app.deploy_env' => 'production']);

        $this->artisan('staging:reset', ['--force' => true])
            ->expectsOutputToContain('Refused')
            ->assertFailed();
    }

    private function removeTestTenant(): void
    {
        $tenant = Tenant::query()->find(self::TENANT_ID);
        if ($tenant !== null) {
            $tenant->delete();
        }
        DB::statement('DROP SCHEMA IF EXISTS "'.self::TENANT_ID.'" CASCADE');
    }
}
