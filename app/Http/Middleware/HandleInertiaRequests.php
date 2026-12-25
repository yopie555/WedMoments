<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $tenantContext = app(TenantContext::class);
        $activeTenant = $tenantContext->get();

        return [
            ...parent::share($request),
            'appName' => config('app.name', 'WedMoments'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_super_admin' => $user->isSuperAdmin(),
                    'status' => $user->status,
                ] : null,
            ],
            'activeTenant' => $activeTenant ? [
                'id' => $activeTenant->getKey(),
                'name' => $activeTenant->name,
                'slug' => $activeTenant->slug,
                'default_timezone' => $activeTenant->default_timezone,
                'role' => $user?->roleInTenant($activeTenant)?->value,
            ] : null,
            'tenants' => $user ? fn () => ($user->isSuperAdmin()
                ? Tenant::query()
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->get(['id', 'name', 'slug'])
                    ->map(fn ($tenant) => [
                        'id' => $tenant->getKey(),
                        'name' => $tenant->name,
                        'slug' => $tenant->slug,
                        'role' => 'super_admin',
                    ])
                : $user->tenants()
                    ->where('tenants.status', 'active')
                    ->orderBy('tenants.name')
                    ->get(['tenants.id', 'tenants.name', 'tenants.slug'])
                    ->map(fn ($tenant) => [
                        'id' => $tenant->getKey(),
                        'name' => $tenant->name,
                        'slug' => $tenant->slug,
                        'role' => $tenant->pivot?->role?->value ?? $tenant->pivot?->role,
                    ])) : [],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
