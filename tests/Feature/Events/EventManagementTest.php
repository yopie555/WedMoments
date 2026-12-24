<?php

namespace Tests\Feature\Events;

use App\Enums\EventStatus;
use App\Enums\GalleryVisibility;
use App\Enums\ModerationMode;
use App\Enums\PlanCode;
use App\Enums\TenantRole;
use App\Models\Event;
use App\Models\User;
use App\Services\EventService;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_newly_created_event_applies_required_defaults_and_generates_qr(): void
    {
        $owner = User::factory()->create();
        app(TenantProvisioningService::class)->createForOwner($owner, 'Studio Satu', PlanCode::Premium);

        $response = $this->actingAs($owner)->post('/events', [
            'title' => 'Nadia & Bagas Reception',
            'subtitle' => 'Balikpapan Evening Celebration',
            'venue_name' => 'Grand Ballroom',
            'event_date' => '2027-01-15',
            'timezone' => 'Asia/Makassar',
            'status' => EventStatus::Active->value,
        ]);

        $event = Event::query()->where('title', 'Nadia & Bagas Reception')->firstOrFail();
        $response->assertRedirect(route('events.show', $event));

        $this->assertSame('Asia/Makassar', $event->timezone);
        $this->assertSame(10, $event->setting->photo_limit_per_session);
        $this->assertSame(GalleryVisibility::Public, $event->setting->gallery_visibility);
        $this->assertTrue($event->setting->guest_download_enabled);
        $this->assertTrue($event->setting->live_gallery_enabled);
        $this->assertSame(ModerationMode::AutoPublish, $event->setting->moderation_mode);
        $this->assertNotNull($event->primaryQrCode);
    }

    public function test_starter_plan_event_limit_is_enforced_server_side(): void
    {
        $owner = User::factory()->create();
        app(TenantProvisioningService::class)->createForOwner($owner, 'Starter Studio', PlanCode::Starter);

        $this->actingAs($owner)->post('/events', [
            'title' => 'First Event',
            'timezone' => 'Asia/Jakarta',
        ])->assertRedirect();

        $this->actingAs($owner)->post('/events', [
            'title' => 'Second Event Exceeds Limit',
            'timezone' => 'Asia/Jakarta',
        ])->assertSessionHasErrors('title');

        $firstEvent = Event::query()->where('title', 'First Event')->firstOrFail();
        $this->actingAs($owner)->patch("/events/{$firstEvent->getKey()}/status", [
            'status' => EventStatus::Archived->value,
        ])->assertRedirect();

        $this->actingAs($owner)->post('/events', [
            'title' => 'Replacement Event',
            'timezone' => 'Asia/Jayapura',
        ])->assertRedirect();

        $this->assertDatabaseHas('events', ['title' => 'Replacement Event', 'timezone' => 'Asia/Jayapura']);
    }

    public function test_events_are_isolated_across_tenants_and_restricted_for_staff(): void
    {
        $provisioning = app(TenantProvisioningService::class);
        $eventService = app(EventService::class);

        $ownerA = User::factory()->create();
        $tenantA = $provisioning->createForOwner($ownerA, 'Studio Alpha', PlanCode::Business);
        $eventA = $eventService->create($tenantA, $ownerA, ['title' => 'Alpha Event', 'timezone' => 'Asia/Jakarta']);

        $staffA = User::factory()->create();
        $tenantA->members()->attach($staffA->getKey(), [
            'role' => TenantRole::EventStaff->value,
            'permissions' => ['moderate_photos'],
            'joined_at' => now(),
        ]);

        $ownerB = User::factory()->create();
        $tenantB = $provisioning->createForOwner($ownerB, 'Studio Beta', PlanCode::Business);
        $eventB = $eventService->create($tenantB, $ownerB, ['title' => 'Beta Event', 'timezone' => 'Asia/Jakarta']);

        // Owner A cannot access Owner B's event
        $this->actingAs($ownerA)->get("/events/{$eventB->getKey()}")->assertForbidden();
        $this->actingAs($ownerA)->get("/events/{$eventB->getKey()}/edit")->assertForbidden();
        $this->actingAs($ownerA)->get("/events/{$eventB->getKey()}/qr")->assertForbidden();

        // Staff A can view & download QR for Alpha, but cannot create or edit
        $this->actingAs($staffA)->get("/events/{$eventA->getKey()}")->assertOk();
        $this->actingAs($staffA)->get("/events/{$eventA->getKey()}/qr")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');

        $this->actingAs($staffA)->get('/events/create')->assertForbidden();
        $this->actingAs($staffA)->get("/events/{$eventA->getKey()}/edit")->assertForbidden();
        $this->actingAs($staffA)->patch("/events/{$eventA->getKey()}/status", [
            'status' => EventStatus::Paused->value,
        ])->assertForbidden();
    }

    public function test_owner_can_update_gallery_and_quota_settings(): void
    {
        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Studio Update', PlanCode::Premium);
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Raka & Maya',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
        ]);

        $this->actingAs($owner)->patch("/events/{$event->getKey()}", [
            'title' => 'Raka & Maya Wedding',
            'slug' => 'raka-maya-2027',
            'timezone' => 'Asia/Makassar',
            'status' => EventStatus::Active->value,
            'photo_limit_per_session' => 15,
            'session_expiry_minutes' => 720,
            'gallery_visibility' => GalleryVisibility::PrivateOwnerStaffOnly->value,
            'guest_download_enabled' => false,
            'live_gallery_enabled' => false,
            'show_guest_name' => true,
            'show_capture_time' => false,
            'moderation_mode' => ModerationMode::ManualApproval->value,
            'require_frame' => true,
            'require_consent' => true,
        ])->assertRedirect(route('events.show', $event));

        $event->refresh()->load('setting');
        $this->assertSame('raka-maya-2027', $event->slug);
        $this->assertSame(15, $event->setting->photo_limit_per_session);
        $this->assertSame(GalleryVisibility::PrivateOwnerStaffOnly, $event->setting->gallery_visibility);
        $this->assertFalse($event->setting->guest_download_enabled);
        $this->assertFalse($event->setting->live_gallery_enabled);
        $this->assertSame(ModerationMode::ManualApproval, $event->setting->moderation_mode);
        $this->assertTrue($event->setting->require_frame);
    }

    public function test_public_qr_redirect_tracks_scans_and_landing_page_reflects_event_status(): void
    {
        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Public Studio');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Tari & Hendra',
            'slug' => 'tari-hendra',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
        ]);

        $qr = $event->primaryQrCode;
        $this->assertSame(0, $qr->scan_count);

        $this->get("/q/{$qr->code}")
            ->assertRedirect(route('events.public.show', 'tari-hendra'));

        $qr->refresh();
        $this->assertSame(1, $qr->scan_count);
        $this->assertNotNull($qr->last_scanned_at);

        $this->get('/e/tari-hendra')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Public/EventLanding')
                ->where('event.is_accepting_guests', true)
                ->where('guestPolicy.photo_limit_per_session', 10)
                ->where('guestPolicy.gallery_accessible', true)
                ->where('guestPolicy.guest_download_enabled', true)
                ->where('guestPolicy.live_gallery_enabled', true)
            );

        $event->update(['status' => EventStatus::Paused->value]);

        $this->get('/e/tari-hendra')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('event.is_accepting_guests', false)
                ->where('event.status', 'paused')
            );
    }
}
