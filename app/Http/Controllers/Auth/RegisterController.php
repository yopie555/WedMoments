<?php

namespace App\Http\Controllers\Auth;

use App\Enums\PlanCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\TenantProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    public function __construct(
        private readonly TenantProvisioningService $provisioning,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        [$user, $tenant] = DB::transaction(function () use ($validated, $request): array {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'is_super_admin' => false,
                'status' => 'active',
                'last_login_at' => now(),
            ]);

            $tenant = $this->provisioning->createForOwner(
                owner: $user,
                name: $validated['workspace_name'],
                plan: PlanCode::Starter,
                timezone: $validated['timezone'] ?? 'Asia/Jakarta',
                ipAddress: $request->ip(),
            );

            return [$user, $tenant];
        });

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('active_tenant_id', $tenant->getKey());

        return redirect()->route('dashboard')
            ->with('status', 'Workspace created. Welcome to WedMoments.');
    }
}
