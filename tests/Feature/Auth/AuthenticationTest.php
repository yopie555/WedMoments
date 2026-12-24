<?php

namespace Tests\Feature\Auth;

use App\Enums\PlanCode;
use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
    }

    public function test_user_registration_provisions_tenant_workspace_and_starter_plan(): void
    {
        $response = $this->post('/register', [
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
        $this->assertTrue($user->belongsToTenant($tenant, TenantRole::TenantAdmin));
        $this->assertSame(PlanCode::Starter, $tenant->activeSubscription?->plan_code);
        $this->assertSame(10, $tenant->activeSubscription?->default_photo_limit_per_session);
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
}
