<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TenantSwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
        ]);

        $tenant = Tenant::query()
            ->whereKey($validated['tenant_id'])
            ->where('status', 'active')
            ->firstOrFail();

        Gate::authorize('view', $tenant);

        $request->session()->put('active_tenant_id', $tenant->getKey());

        return back()->with('status', "Switched active workspace to {$tenant->name}.");
    }
}
