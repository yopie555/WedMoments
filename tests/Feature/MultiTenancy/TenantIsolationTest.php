<?php

namespace Tests\Feature\MultiTenancy;

use App\Enums\PlanCode;
use App\Enums\TenantRole;
use App\Models\User;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_owner_can_access_and_update_only_their_own_tenant(): void
    {
        $provisioning = app(TenantProvisioningService::class);

        $ownerA = User::factory()->create();
        $tenantA = $provisioning->createForOwner($ownerA, 'Studio Alpha', PlanCode::Starter);

        $ownerB = User::factory()->create();
        $tenantB = $provisioning->createForOwner($ownerB, 'Studio Beta', PlanCode::Premium);

        $this->actingAs($ownerA)
            ->get("/tenants/{$tenantA->getKey()}/settings")
            ->assertOk();

        $this->actingAs($ownerA)
            ->patch("/tenants/{$tenantA->getKey()}/settings", [
                'name' => 'Studio Alpha Updated',
                'default_timezone' => 'Asia/Makassar',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tenants', [
            'id' => $tenantA->getKey(),
            'name' => 'Studio Alpha Updated',
            'default_timezone' => 'Asia/Makassar',
        ]);

        // Cross-tenant access must be blocked
        $this->actingAs($ownerA)
            ->get("/tenants/{$tenantB->getKey()}/settings")
            ->assertForbidden();

        $this->actingAs($ownerA)
            ->patch("/tenants/{$tenantB->getKey()}/settings", [
                'name' => 'Hijacked Name',
                'default_timezone' => 'UTC',
            ])
            ->assertForbidden();

        $this->actingAs($ownerA)
            ->post('/tenants/switch', [
                'tenant_id' => $tenantB->getKey(),
            ])
            ->assertForbidden();
    }

    public function test_event_staff_can_view_workspace_but_cannot_modify_tenant_settings(): void
    {
        $provisioning = app(TenantProvisioningService::class);

        $owner = User::factory()->create();
        $tenant = $provisioning->createForOwner($owner, 'Studio Gamma');

        $staff = User::factory()->create();
        $tenant->members()->attach($staff->getKey(), [
            'role' => TenantRole::EventStaff->value,
            'permissions' => ['moderate_photos'],
            'joined_at' => now(),
        ]);

        $this->actingAs($staff)
            ->get("/tenants/{$tenant->getKey()}/settings")
            ->assertOk();

        $this->actingAs($staff)
            ->patch("/tenants/{$tenant->getKey()}/settings", [
                'name' => 'Unauthorized Rename',
                'default_timezone' => 'UTC',
            ])
            ->assertForbidden();
    }

    public function test_super_admin_directory_is_restricted_to_platform_super_admins(): void
    {
        $owner = User::factory()->create();
        app(TenantProvisioningService::class)->createForOwner($owner, 'Studio Delta');

        $this->actingAs($owner)
            ->get('/admin/tenants')
            ->assertForbidden();

        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get('/admin/tenants')
            ->assertOk();
    }
}
