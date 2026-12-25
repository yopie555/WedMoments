<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\PartnerInvitation;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TenantProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    public function __construct(
        private readonly TenantProvisioningService $provisioning,
        private readonly AuditLogService $auditLogs,
    ) {}

    public function create(Request $request): Response
    {
        $token = trim((string) $request->query('invite', ''));
        $invitation = $token !== ''
            ? PartnerInvitation::query()->where('token', $token)->first()
            : null;

        $inviteError = null;
        if ($token !== '' && (! $invitation || ! $invitation->isUsable())) {
            $inviteError = match ($invitation?->statusLabel()) {
                'used' => 'This partner invitation link has already been used.',
                'revoked' => 'This partner invitation link has been revoked by the owner.',
                'expired' => 'This partner invitation link has expired.',
                default => 'This partner invitation link is invalid.',
            };
        }

        return Inertia::render('Auth/Register', [
            'invitation' => ($invitation && $invitation->isUsable()) ? [
                'token' => $invitation->token,
                'label' => $invitation->label,
                'workspace_name' => $invitation->workspace_name,
                'email' => $invitation->email,
                'email_locked' => filled($invitation->email),
                'plan_code' => $invitation->plan_code->value,
                'expires_at' => $invitation->expires_at?->toIso8601String(),
            ] : null,
            'inviteError' => $inviteError,
        ]);
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        [$user, $tenant] = DB::transaction(function () use ($validated, $request): array {
            $invitation = PartnerInvitation::query()
                ->where('token', $validated['invite_token'])
                ->lockForUpdate()
                ->first();

            if (! $invitation || ! $invitation->isUsable()) {
                abort(403, 'Partner registration requires a valid invitation from the WedMoments owner.');
            }

            if ($invitation->email !== null && strcasecmp($validated['email'], $invitation->email) !== 0) {
                throw ValidationException::withMessages([
                    'email' => "This invitation is restricted to {$invitation->email}.",
                ]);
            }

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
                plan: $invitation->plan_code,
                timezone: $validated['timezone'] ?? 'Asia/Jakarta',
                ipAddress: $request->ip(),
                initialCredits: (int) $invitation->initial_event_credits,
                city: $validated['city'] ?? null,
            );

            $invitation->update([
                'used_at' => now(),
                'used_by_user_id' => $user->getKey(),
                'created_tenant_id' => $tenant->getKey(),
            ]);

            $this->auditLogs->record(
                action: 'partner_invitation.accepted',
                actor: $user,
                tenant: $tenant,
                subject: $invitation,
                metadata: [
                    'plan_code' => $invitation->plan_code->value,
                    'label' => $invitation->label,
                ],
                ipAddress: $request->ip(),
            );

            return [$user, $tenant];
        });

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('active_tenant_id', $tenant->getKey());

        return redirect()->route('dashboard')
            ->with('status', 'Partner workspace activated. Welcome to WedMoments.');
    }
}
