<?php

namespace Tests\Feature\Owner;

use App\Enums\EventStatus;
use App\Enums\GuestSessionStatus;
use App\Enums\PhotoStatus;
use App\Enums\PlanCode;
use App\Jobs\ExportEventAlbum;
use App\Models\AlbumExport;
use App\Models\GuestSession;
use App\Models\User;
use App\Services\EventService;
use App\Services\GuestSessionService;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerDashboardAndExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_analytics_revoke_session_and_export_zip_album_on_premium_plan(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Premium Studio', PlanCode::Premium);
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Tari & Bima',
            'slug' => 'tari-bima',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Kiki',
            'consent' => true,
        ])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();
        $sessionId = $start->json('session.id');

        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('k1.jpg', 400, 400),
                'idempotency_key' => 'k1',
            ])->assertCreated();

        // Owner views insights
        $this->actingAs($owner)
            ->get("/events/{$event->getKey()}/insights")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Events/Insights')
                ->where('analytics.sessions_total', 1)
                ->where('analytics.accepted_photos', 1)
                ->where('zipExportAllowed', true)
            );

        // Request ZIP export (sync queue in phpunit runs job immediately)
        $this->actingAs($owner)
            ->post("/events/{$event->getKey()}/exports")
            ->assertRedirect();

        $export = AlbumExport::query()->where('event_id', $event->getKey())->firstOrFail();
        $this->assertSame('ready', $export->status);
        $this->assertSame(1, $export->photo_count);

        $this->actingAs($owner)
            ->get("/events/{$event->getKey()}/exports/{$export->getKey()}/download")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip');

        // Revoke session
        $this->actingAs($owner)
            ->patch("/events/{$event->getKey()}/sessions/{$sessionId}/revoke")
            ->assertRedirect();

        $this->assertSame(GuestSessionStatus::Revoked, GuestSession::query()->findOrFail($sessionId)->status);
    }

    public function test_starter_plan_cannot_request_zip_export_or_add_staff_accounts(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Starter Studio', PlanCode::Starter);
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Starter Event',
            'slug' => 'starter-event',
            'status' => EventStatus::Active->value,
        ]);

        $this->actingAs($owner)
            ->post("/events/{$event->getKey()}/exports")
            ->assertSessionHas('error');

        Queue::assertNotPushed(ExportEventAlbum::class);

        $this->actingAs($owner)
            ->post("/tenants/{$tenant->getKey()}/members", [
                'name' => 'Staff Candidate',
                'email' => 'staff-candidate@example.com',
            ])
            ->assertSessionHas('error');

        // Business plan allows adding staff
        $tenant->activeSubscription()->update(['features' => PlanCode::Business->defaults()['features']]);

        $this->actingAs($owner)
            ->post("/tenants/{$tenant->getKey()}/members", [
                'name' => 'Staff Candidate',
                'email' => 'staff-candidate@example.com',
                'permissions' => ['moderate_photos'],
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', ['email' => 'staff-candidate@example.com']);
    }

    public function test_owner_can_adjust_guest_session_quota_and_retention_cleanup_purges_old_photos(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Retention Host', PlanCode::Premium);
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Old Retention Event',
            'slug' => 'old-retention-event',
            'event_date' => now()->subDays(45)->toDateString(),
            'photo_limit_per_session' => 1,
            'retention_days' => 30,
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", ['guest_name' => 'Keluarga VIP', 'consent' => true])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('vip1.jpg', 400, 400),
                'idempotency_key' => 'vip-1',
            ])->assertCreated();

        $session = GuestSession::query()->findOrFail($start->json('session.id'));
        $this->assertSame('exhausted', $session->status->value);

        // Owner grants +5 bonus quota -> session becomes active with limit 6
        $this->actingAs($owner)
            ->patch("/events/{$event->getKey()}/sessions/{$session->getKey()}/quota", ['add_quota' => 5])
            ->assertRedirect();

        $session->refresh();
        $this->assertSame(6, $session->photo_limit);
        $this->assertSame('active', $session->status->value);

        // Scheduled retention cleanup purges old photos & archives the expired event
        $this->artisan('wedmoments:cleanup-expired')->assertSuccessful();

        $this->assertSame(0, $event->photos()->where('status', '!=', PhotoStatus::Deleted->value)->count());
        $this->assertSame(0, $event->storageObjects()->count());
        $this->assertSame(EventStatus::Archived, $event->fresh()->status);
    }
}
