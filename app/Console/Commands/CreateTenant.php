<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\TenantProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Creates a company (tenant) from the terminal, the same way the central API does.
 *
 *   php artisan tenants:create "Demo Company" demo owner@example.com
 *
 * The address becomes <subdomain>.<main domain> (first CENTRAL_DOMAIN). The owner password is
 * asked for, or read from TENANT_OWNER_PASSWORD (deploy/scripts/create-tenant.sh) so it never
 * appears on the command line.
 */
final class CreateTenant extends Command
{
    protected $signature = 'tenants:create
        {name : Company name}
        {subdomain : Address label, e.g. "demo" for demo.<main domain> (letters, digits, hyphens)}
        {email : Owner login email}';

    protected $description = 'Create a company (tenant) with its owner account';

    public function handle(TenantProvisioner $provisioner): int
    {
        $subdomain = strtolower(trim((string) $this->argument('subdomain')));
        $centralDomain = (string) (config('tenancy.central_domains')[0] ?? '');

        $password = getenv('TENANT_OWNER_PASSWORD');
        if ($password === false || $password === '') {
            $password = (string) $this->secret('Owner password');
        }

        $validator = Validator::make([
            'name' => $this->argument('name'),
            'subdomain' => $subdomain,
            'email' => $this->argument('email'),
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            // No underscores: HTTPS certificates do not allow them in hostnames.
            'subdomain' => ['required', 'regex:/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', Password::defaults()],
        ], [
            'subdomain.regex' => 'Subdomain: letters, digits and hyphens only (no underscores), not starting or ending with a hyphen.',
        ]);

        if ($validator->fails() || $centralDomain === '') {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            if ($centralDomain === '') {
                $this->error('CENTRAL_DOMAIN is not set.');
            }

            return self::FAILURE;
        }

        $domain = "{$subdomain}.{$centralDomain}";

        try {
            $result = $provisioner->create(
                (string) $this->argument('name'),
                $domain,
                (string) $this->argument('email'),
                $password,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        }

        $this->info("Company created: {$result['tenant']->name}");
        $this->line("  Address: https://{$domain}");
        $this->line("  Owner:   {$result['owner']['email']}");

        return self::SUCCESS;
    }
}
