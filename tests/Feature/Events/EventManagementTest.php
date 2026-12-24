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

    public function test_event_activation_consumes_one_credit_and_archiving_does_not_refund(): void
    {
        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Starter Studio', PlanCode::Starter, initialCredits: 1);

        // Creating a Draft event does not consume credits
        $this->actingAs($owner)->post('/events', [
            'title' => 'First Wedding Draft',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Draft->value,
        ])->assertRedirect();

        $firstEvent = Event::query()->where('title', 'First Wedding Draft')->firstOrFail();
        $this->assertSame(1, $tenant->fresh()->event_credits);
        $this->assertNull($firstEvent->credit_consumed_at);

        // Activating consumes 1 credit
        $this->actingAs($owner)->patch("/events/{$firstEvent->getKey()}/status", [
            'status' => EventStatus::Active->value,
        ])->assertRedirect();

        $this->assertSame(0, $tenant->fresh()->event_credits);
        $this->assertNotNull($firstEvent->fresh()->credit_consumed_at);

        // Pausing and re-activating the same event does not consume another credit
        $this->actingAs($owner)->patch("/events/{$firstEvent->getKey()}/status", [
            'status' => EventStatus::Paused->value,
        ])->assertRedirect();
        $this->actingAs($owner)->patch("/events/{$firstEvent->getKey()}/status", [
            'status' => EventStatus::Active->value,
        ])->assertRedirect();

        // Archiving does NOT refund the credit
        $this->actingAs($owner)->patch("/events/{$firstEvent->getKey()}/status", [
            'status' => EventStatus::Archived->value,
        ])->assertRedirect();
        $this->assertSame(0, $tenant->fresh()->event_credits);

        // Second event can be saved as Draft for prep, but activating it is blocked with 0 credits
        $this->actingAs($owner)->post('/events', [
            'title' => 'Second Wedding Blocked Live',
            'timezone' => 'Asia/Jayapura',
            'status' => EventStatus::Active->value,
        ])->assertSessionHasErrors('status');

        $this->actingAs($owner)->post('/events', [
            'title' => 'Second Wedding Draft',
            'timezone' => 'Asia/Jayapura',
            'status' => EventStatus::Draft->value,
        ])->assertRedirect();

        $secondEvent = Event::query()->where('title', 'Second Wedding Draft')->firstOrFail();
        $this->actingAs($owner)->patch("/events/{$secondEvent->getKey()}/status", [
            'status' => EventStatus::Active->value,
        ])->assertSessionHasErrors('status');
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
