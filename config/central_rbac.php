<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Central (platform) RBAC catalog
|--------------------------------------------------------------------------
|
| Resources and actions for central admin routes guarded by
| `check.central.permission:<resource>,<action>` in routes/api.php.
| When adding a central route with a new action, add that action here
| in the same change. Run `php artisan central:sync-rbac` afterwards.
|
*/

$crud = ['view', 'add', 'edit', 'delete'];

return [
    'super_admin_role' => 'Super Admin',

    'resources' => [
        'overview' => ['label' => 'Overview', 'actions' => ['view']],
        'tenants' => ['label' => 'Tenants', 'actions' => $crud],
        // edit = choose a tenant's modules and switch pages on / off.
        'tenant_modules' => ['label' => 'Tenant Modules', 'actions' => ['view', 'edit']],
        // edit = send password-reset links and change the tenant owner.
        'tenant_users' => ['label' => 'Tenant Users', 'actions' => ['view', 'edit']],
        'plans' => ['label' => 'Subscription Plans', 'actions' => $crud],
        // edit = recalculate usage now (it is also refreshed hourly).
        'tenant_usage' => ['label' => 'Tenant Usage', 'actions' => ['view', 'edit']],
        // edit = set module prices.
        'modules' => ['label' => 'Modules Catalog', 'actions' => ['view', 'edit']],
        'users' => ['label' => 'Central Users', 'actions' => $crud],
        'roles' => ['label' => 'Central Roles', 'actions' => $crud],
        'permissions' => ['label' => 'Central Permissions', 'actions' => ['view', 'edit']],
        'audits' => ['label' => 'Central Audit Log', 'actions' => ['view', 'export']],
        'platform_settings' => ['label' => 'Platform Settings', 'actions' => ['view', 'edit']],
        'platform_email' => ['label' => 'Platform Email', 'actions' => ['view', 'edit']],
        'announcements' => ['label' => 'Announcements', 'actions' => $crud],
        'maintenance' => ['label' => 'Maintenance Mode', 'actions' => ['view', 'edit']],
        // edit = retry / delete failed background jobs, and the email alert settings.
        'system_health' => ['label' => 'System Health', 'actions' => ['view', 'edit']],
    ],
];
