<?php

namespace Tests\Feature\Auth;

use App\Enums\PlanCode;
use App\Enums\TenantRole;
use App\Models\PartnerInvitation;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
    }

    public function test_public_registration_without_invitation_is_blocked(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('invitation', null)
            );

        $this->post('/register', [
            'invite_token' => 'missing-or-invalid-token',
            'name' => 'Stranger',
            'workspace_name' => 'Random Studio',
            'email' => 'stranger@example.com',
            'password' => 'SecretPass123!',
            'timezone' => 'Asia/Jakarta',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'stranger@example.com']);
        $this->assertGuest();
    }

    public function test_partner_registration_with_valid_invitation_provisions_workspace_once(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $invitation = PartnerInvitation::query()->create([
            'token' => 'wo-invite-token-123',
            'label' => 'Mitra WO Bandung',
            'workspace_name' => 'Siti Moments Studio',
            'email' => 'siti@example.com',
            'plan_code' => PlanCode::Business,
            'initial_event_credits' => 3,
            'created_by' => $admin->getKey(),
            'expires_at' => now()->addDays(7),
        ]);

        $this->get('/register?invite=wo-invite-token-123')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('invitation.token', 'wo-invite-token-123')
                ->where('invitation.email_locked', true)
                ->where('invitation.plan_code', PlanCode::Business->value)
            );

        // Mismatched email fails validation and leaves invitation usable
        $this->post('/register', [
            'invite_token' => 'wo-invite-token-123',
            'name' => 'Other Person',
            'workspace_name' => 'Other Studio',
            'email' => 'other@example.com',
            'password' => 'SecretPass123!',
            'timezone' => 'Asia/Jakarta',
        ])->assertSessionHasErrors('email');

        $response = $this->post('/register', [
            'invite_token' => 'wo-invite-token-123',
            'name' => 'Siti Organizer',
            'workspace_name' => 'Siti Moments Studio',
            'email' => 'siti@example.com',
            'password' => 'SecretPass123!',
            'timezone' => 'Asia/Jakarta',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'siti@example.com')->firstOrFail();
        $tenant = Tenant::query()->where('owner_id', $user->getKey())->firstOrFail();

        $this->assertSame('Siti Moments Studio', $tenant->name);
        $this->assertSame('Asia/Jakarta', $tenant->default_timezone);
        $this->assertSame(3, $tenant->event_credits);
        $this->assertTrue($user->belongsToTenant($tenant, TenantRole::TenantAdmin));
        $this->assertSame(PlanCode::Business, $tenant->activeSubscription?->plan_code);
        $this->assertSame(10, $tenant->activeSubscription?->default_photo_limit_per_session);

        $invitation->refresh();
        $this->assertNotNull($invitation->used_at);
        $this->assertSame($user->getKey(), $invitation->used_by_user_id);
        $this->assertSame($tenant->getKey(), $invitation->created_tenant_id);

        // Reusing the same one-time invite is forbidden
        $this->post('/logout');
        $this->post('/register', [
            'invite_token' => 'wo-invite-token-123',
            'name' => 'Second Attempt',
            'workspace_name' => 'Second Studio',
            'email' => 'second@example.com',
            'password' => 'SecretPass123!',
            'timezone' => 'Asia/Jakarta',
        ])->assertForbidden();
    }

    public function test_active_user_can_authenticate_and_suspended_user_is_rejected(): void
    {
        $activeUser = User::factory()->create([
            'email' => 'active@example.com',
            'password' => 'SecretPass123!',
        ]);

        $this->post('/login', [
            'email' => 'active@example.com',
            'password' => 'SecretPass123!',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($activeUser);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();

        User::factory()->suspended()->create([
            'email' => 'suspended@example.com',
            'password' => 'SecretPass123!',
        ]);

        $this->post('/login', [
            'email' => 'suspended@example.com',
            'password' => 'SecretPass123!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_authenticated_user_can_update_profile_and_password(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
            'password' => 'OldSecret123!',
        ]);

        $this->actingAs($user)->get('/account')->assertOk();

        $this->actingAs($user)
            ->patch('/account/profile', [
                'name' => 'New Master Name',
                'email' => 'newmaster@example.com',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'name' => 'New Master Name',
            'email' => 'newmaster@example.com',
        ]);

        $this->actingAs($user)
            ->patch('/account/password', [
                'current_password' => 'WrongPass123!',
                'password' => 'NewSecret123!',
                'password_confirmation' => 'NewSecret123!',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->patch('/account/password', [
                'current_password' => 'OldSecret123!',
                'password' => 'NewSecret123!',
                'password_confirmation' => 'NewSecret123!',
            ])
            ->assertRedirect();

        $this->post('/logout');
        $this->post('/login', [
            'email' => 'newmaster@example.com',
            'password' => 'NewSecret123!',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }
}
