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
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
            'redirect_to' => ['nullable', 'string', 'in:dashboard,events'],
        ]);

        if (empty($validated['tenant_id'])) {
            abort_unless($request->user()?->isSuperAdmin(), 403);
            $request->session()->forget('active_tenant_id');

            return redirect()->route('dashboard')
                ->with('status', 'Switched to Platform Overview (all workspaces).');
        }

        $tenant = Tenant::query()
            ->whereKey($validated['tenant_id'])
            ->where('status', 'active')
            ->firstOrFail();

        Gate::authorize('view', $tenant);

        $request->session()->put('active_tenant_id', $tenant->getKey());

        $message = "Switched active workspace to {$tenant->name}.";

        if (($validated['redirect_to'] ?? null) === 'events') {
            return redirect()->route('events.index')->with('status', $message);
        }

        return back()->with('status', $message);
    }
}
