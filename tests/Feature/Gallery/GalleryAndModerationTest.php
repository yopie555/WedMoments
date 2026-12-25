<?php

namespace Tests\Feature\Gallery;

use App\Enums\EventStatus;
use App\Enums\GalleryVisibility;
use App\Enums\ModerationMode;
use App\Enums\PhotoStatus;
use App\Enums\PlanCode;
use App\Events\PhotoPublishedToGallery;
use App\Models\GuestSession;
use App\Models\Photo;
use App\Models\User;
use App\Services\EventService;
use App\Services\GuestSessionService;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GalleryAndModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_browse_and_download_published_photos_without_session_or_quota_change(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Gallery Host');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Sinta & Arif',
            'slug' => 'sinta-arif',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
        ]);

        // Guest A uploads 1 photo
        $startA = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Guest A',
            'consent' => true,
        ])->assertCreated();
        $tokenA = $startA->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $up = $this->withHeader('X-Guest-Session-Token', $tokenA)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('a.jpg', 400, 400),
                'idempotency_key' => 'g-a-1',
            ])->assertCreated();

        $photoId = $up->json('photo.id');

        // Anonymous visitor (no upload session) can browse gallery & see Guest A's photo
        $this->get("/e/{$event->slug}/gallery")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Public/EventGallery')
                ->has('photos.data', 1)
                ->where('policy.guest_download_enabled', true)
                ->where('policy.live_gallery_enabled', true)
            );

        // Guest A downloading does NOT consume upload quota
        $this->withHeader('X-Guest-Session-Token', $tokenA)
            ->get("/e/{$event->slug}/gallery/{$photoId}/download")
            ->assertOk()
            ->assertHeader('Content-Disposition', "attachment; filename=\"wedmoments-{$event->slug}-{$photoId}.jpg\"");

        $sessionA = GuestSession::query()->findOrFail($startA->json('session.id'));
        $this->assertSame(1, $sessionA->photo_count);
        $this->assertDatabaseHas('download_logs', [
            'event_id' => $event->getKey(),
            'photo_id' => $photoId,
            'download_type' => 'single_photo',
        ]);
    }

    public function test_pending_rejected_deleted_and_cross_event_photos_are_hidden_from_guest_gallery(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Moderation Host', PlanCode::Premium);

        $event1 = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Moderated Event',
            'slug' => 'moderated-event',
            'moderation_mode' => ModerationMode::ManualApproval->value,
            'status' => EventStatus::Active->value,
        ]);

        $event2 = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Other Event',
            'slug' => 'other-event',
            'status' => EventStatus::Active->value,
        ]);

        $start1 = $this->postJson("/e/{$event1->slug}/sessions", ['guest_name' => 'Wawan', 'consent' => true])->assertCreated();
        $token1 = $start1->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event1))->getValue();

        $pendingUpload = $this->withHeader('X-Guest-Session-Token', $token1)
            ->postJson("/e/{$event1->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('p1.jpg', 300, 300),
                'idempotency_key' => 'p1',
            ])->assertCreated();

        $pendingId = $pendingUpload->json('photo.id');
        $this->assertSame(PhotoStatus::Pending->value, $pendingUpload->json('photo.status'));

        // Pending photo not visible in public gallery or direct view
        $this->get("/e/{$event1->slug}/gallery")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('photos.data', 0));
        $this->get("/e/{$event1->slug}/gallery/{$pendingId}/view")->assertNotFound();

        // Cross-event photo access returns 404
        $this->get("/e/{$event2->slug}/gallery/{$pendingId}/view")->assertNotFound();

        // Owner approves -> now visible + triggers Live Gallery broadcast event
        EventFacade::fake([PhotoPublishedToGallery::class]);
        $this->actingAs($owner)
            ->patch("/events/{$event1->getKey()}/photos/{$pendingId}/moderate", [
                'status' => PhotoStatus::Approved->value,
            ])->assertRedirect();

        EventFacade::assertDispatched(PhotoPublishedToGallery::class);

        $this->get("/e/{$event1->slug}/gallery")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('photos.data', 1));

        // Rejecting removes it again
        $this->actingAs($owner)
            ->patch("/events/{$event1->getKey()}/photos/{$pendingId}/moderate", [
                'status' => PhotoStatus::Rejected->value,
            ])->assertRedirect();

        $this->get("/e/{$event1->slug}/gallery/{$pendingId}/view")->assertNotFound();
    }

    public function test_disabling_downloads_live_gallery_and_changing_visibility_are_enforced(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Policy Host');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Controls Event',
            'slug' => 'controls-event',
            'guest_download_enabled' => false,
            'live_gallery_enabled' => false,
            'gallery_visibility' => GalleryVisibility::PrivateOwnerStaffOnly->value,
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", ['guest_name' => 'Yanti', 'consent' => true])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        EventFacade::fake([PhotoPublishedToGallery::class]);
        $up = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('y.jpg', 300, 300),
                'idempotency_key' => 'y1',
            ])->assertCreated();

        // Live gallery disabled -> no broadcast
        EventFacade::assertNotDispatched(PhotoPublishedToGallery::class);

        // Private gallery blocks unauthenticated guests
        $this->get("/e/{$event->slug}/gallery")->assertForbidden();

        // Switch to public, keep downloads disabled
        $event->setting()->update(['gallery_visibility' => GalleryVisibility::Public->value]);

        $this->get("/e/{$event->slug}/gallery")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('policy.guest_download_enabled', false)
                ->where('policy.live_gallery_enabled', false)
            );

        // Direct download request is blocked with 403
        $this->get("/e/{$event->slug}/gallery/{$up->json('photo.id')}/download")->assertForbidden();

        // Polling feed still works gracefully
        $this->getJson("/e/{$event->slug}/gallery/feed")
            ->assertOk()
            ->assertJsonPath('live_gallery_enabled', false)
            ->assertJsonCount(1, 'photos');
    }

    public function test_owner_search_by_guest_name_preserves_distinct_session_grouping(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Search Host');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Search Event',
            'slug' => 'search-event',
            'status' => EventStatus::Active->value,
        ]);

        $s1 = GuestSession::factory()->create(['event_id' => $event->getKey(), 'guest_name' => 'Andi Wijaya', 'guest_name_normalized' => 'andi wijaya']);
        $s2 = GuestSession::factory()->create(['event_id' => $event->getKey(), 'guest_name' => 'Andi Wijaya', 'guest_name_normalized' => 'andi wijaya']);

        Photo::factory()->create(['event_id' => $event->getKey(), 'guest_session_id' => $s1->getKey(), 'guest_name' => 'Andi Wijaya', 'guest_name_normalized' => 'andi wijaya']);
        Photo::factory()->create(['event_id' => $event->getKey(), 'guest_session_id' => $s2->getKey(), 'guest_name' => 'Andi Wijaya', 'guest_name_normalized' => 'andi wijaya']);

        $this->actingAs($owner)
            ->get("/events/{$event->getKey()}/gallery?q=andi")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('photos.data', 2)
                ->where('photos.data.0.guest_session_id', fn ($id) => in_array($id, [$s1->getKey(), $s2->getKey()], true))
                ->where('photos.data.1.guest_session_id', fn ($id) => in_array($id, [$s1->getKey(), $s2->getKey()], true))
            );
    }

    public function test_deleting_photos_restores_guest_session_quota_and_reclaims_storage(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Quota Refund Host');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Refund Quota Event',
            'slug' => 'refund-quota-event',
            'photo_limit_per_session' => 2,
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", ['guest_name' => 'Ado', 'consent' => true])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $up1 = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('a1.jpg', 400, 400),
                'idempotency_key' => 'ref-1',
            ])->assertCreated();

        $up2 = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('a2.jpg', 400, 400),
                'idempotency_key' => 'ref-2',
            ])->assertCreated();

        $session = GuestSession::query()->findOrFail($start->json('session.id'));
        $this->assertSame(2, $session->photo_count);
        $this->assertSame('exhausted', $session->status->value);

        // Delete 1 photo -> quota becomes 1/2 and session returns to active
        $this->actingAs($owner)
            ->patch("/events/{$event->getKey()}/photos/{$up1->json('photo.id')}/moderate", [
                'status' => PhotoStatus::Deleted->value,
            ])->assertRedirect();

        $session->refresh();
        $this->assertSame(1, $session->photo_count);
        $this->assertSame('active', $session->status->value);

        // Delete remaining photo -> quota becomes 0/2 and storage objects are cleaned up
        $this->actingAs($owner)
            ->patch("/events/{$event->getKey()}/photos/{$up2->json('photo.id')}/moderate", [
                'status' => PhotoStatus::Deleted->value,
            ])->assertRedirect();

        $session->refresh();
        $this->assertSame(0, $session->photo_count);
        $this->assertSame(0, $event->storageObjects()->count());

        // Guest can upload again cleanly
        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('a3.jpg', 400, 400),
                'idempotency_key' => 'ref-3',
            ])->assertCreated();

        $this->assertSame(1, $session->fresh()->photo_count);
    }

    public function test_owner_can_bulk_moderate_and_delete_photos_and_render_tv_slideshow_and_qr_card(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Bulk Host', PlanCode::Premium);
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Bulk & Slideshow Event',
            'slug' => 'bulk-slideshow-event',
            'city' => 'Bandung',
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", ['guest_name' => 'Rani', 'consent' => true])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $up1 = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('b1.jpg', 400, 400),
                'idempotency_key' => 'bulk-1',
            ])->assertCreated();

        $up2 = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('b2.jpg', 400, 400),
                'idempotency_key' => 'bulk-2',
            ])->assertCreated();

        // TV Live Slideshow & Printable QR Card render
        $this->get("/e/{$event->slug}/slideshow")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Public/EventSlideshow')
                ->has('photos', 2)
            );

        $this->actingAs($owner)
            ->get("/events/{$event->getKey()}/qr-card")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Events/QrCard')
                ->where('event.city', 'Bandung')
            );

        // Bulk delete restores quota to 0
        $this->actingAs($owner)
            ->post("/events/{$event->getKey()}/photos/bulk-moderate", [
                'photo_ids' => [$up1->json('photo.id'), $up2->json('photo.id')],
                'status' => PhotoStatus::Deleted->value,
            ])
            ->assertRedirect();

        $session = GuestSession::query()->findOrFail($start->json('session.id'));
        $this->assertSame(0, $session->photo_count);
    }
}
