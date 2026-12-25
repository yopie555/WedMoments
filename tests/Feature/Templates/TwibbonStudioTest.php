<?php

namespace Tests\Feature\Templates;

use App\Enums\EventStatus;
use App\Models\User;
use App\Services\EventService;
use App\Services\GuestSessionService;
use App\Services\TemplateService;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TwibbonStudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_publish_default_template_and_guest_upload_composites_frame(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Frame Studio');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Fajar & Putri',
            'slug' => 'fajar-putri',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
        ]);

        // Create studio-generated transparent PNG frame
        $this->actingAs($owner)->post("/events/{$event->getKey()}/templates", [
            'name' => 'Golden Border',
            'headline' => 'Fajar & Putri',
            'date_label' => '24 Dec 2026',
            'primary_color' => '#b45309',
            'accent_color' => '#fef3c7',
            'is_published' => true,
            'is_default' => true,
        ])->assertRedirect();

        $template = $event->templates()->firstOrFail();
        $this->assertTrue($template->is_published);
        $this->assertTrue($template->is_default);
        $this->assertNotNull($template->overlayObject);

        // Public overlay image accessible when published
        $this->get("/e/{$event->slug}/templates/{$template->getKey()}/overlay")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // Start guest session and upload photo with selected template
        $start = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Hana',
            'consent' => true,
        ])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $upload = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('guest.jpg', 800, 600),
                'idempotency_key' => 'framed-1',
                'template_id' => $template->getKey(),
            ])
            ->assertCreated();

        $photo = $event->photos()->with(['storageObject', 'framedObject'])->findOrFail($upload->json('photo.id'));
        $this->assertSame($template->getKey(), $photo->template_id);
        $this->assertNotNull($photo->storage_object_id);
        $this->assertNotNull($photo->framed_object_id);
        $this->assertNotNull($photo->thumbnail_object_id);
        $this->assertSame(800, $photo->storageObject->width);
        $this->assertSame(600, $photo->storageObject->height);
        $this->assertSame(1080, $photo->framedObject->width);
        $this->assertSame(1080, $photo->framedObject->height);

        // Unpublishing blocks public overlay endpoint
        app(TemplateService::class)->setPublished($template, $owner, false);
        $this->get("/e/{$event->slug}/templates/{$template->getKey()}/overlay")
            ->assertNotFound();
    }

    public function test_owner_can_customize_existing_template_and_toggle_frame_requirement(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Studio Custom');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Lina & Reza',
            'slug' => 'lina-reza',
            'status' => EventStatus::Active->value,
        ]);

        $this->actingAs($owner)->post("/events/{$event->getKey()}/templates", [
            'name' => 'Initial Frame',
            'layout_style' => 'classic_border',
            'headline' => 'Lina & Reza',
            'primary_color' => '#b45309',
            'accent_color' => '#fef3c7',
            'is_published' => true,
        ])->assertRedirect();

        $template = $event->templates()->firstOrFail();

        $this->actingAs($owner)->post("/events/{$event->getKey()}/templates/{$template->getKey()}", [
            'name' => 'Polaroid Custom',
            'layout_style' => 'polaroid',
            'headline' => 'Lina & Reza Forever',
            'sub_label' => '#LinaReza2026',
            'typography' => 'script',
            'text_align' => 'center',
            'border_width' => 30,
            'banner_opacity' => 95,
            'show_ornaments' => false,
            'is_published' => true,
            'is_default' => true,
        ])->assertRedirect();

        $template->refresh();
        $this->assertSame('Polaroid Custom', $template->name);
        $this->assertSame('polaroid', $template->config['layout_style']);
        $this->assertSame('#LinaReza2026', $template->config['sub_label']);
        $this->assertTrue($template->is_default);

        $this->actingAs($owner)->patch("/events/{$event->getKey()}/templates/frame-policy", [
            'require_frame' => true,
        ])->assertRedirect();

        $this->assertTrue($event->setting->fresh()->require_frame);
    }

    public function test_gallery_upload_accepts_contain_and_pan_zoom_crop_parameters(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Crop Studio');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Crop Event',
            'slug' => 'crop-event',
            'status' => EventStatus::Active->value,
        ]);

        $this->actingAs($owner)->post("/events/{$event->getKey()}/templates", [
            'name' => 'Square Frame',
            'is_published' => true,
            'is_default' => true,
        ])->assertRedirect();

        $template = $event->templates()->firstOrFail();

        $start = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Tari',
            'consent' => true,
        ])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $upload = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('portrait.jpg', 900, 1600),
                'idempotency_key' => 'contain-zoom-1',
                'template_id' => $template->getKey(),
                'crop_mode' => 'contain',
                'crop_zoom' => 1.4,
                'crop_offset_x' => 0.25,
                'crop_offset_y' => -0.5,
                'crop_rotate' => 90,
                'crop_filter' => 'warm',
            ])
            ->assertCreated();

        $photo = $event->photos()->with('framedObject')->findOrFail($upload->json('photo.id'));
        $this->assertSame(1080, $photo->framedObject->width);
        $this->assertSame(1080, $photo->framedObject->height);
    }

    public function test_studio_supports_story_aspect_ratio_and_cutout_presets(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Twibbonize Studio');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Story Event',
            'slug' => 'story-event',
            'status' => EventStatus::Active->value,
        ]);

        $this->actingAs($owner)->post("/events/{$event->getKey()}/templates", [
            'name' => 'Story Arch Frame',
            'aspect_ratio' => '9:16',
            'layout_style' => 'arch_cutout',
            'badge_label' => 'THE WEDDING OF',
            'headline' => 'Story Event',
            'use_gradient' => true,
            'secondary_color' => '#78350f',
            'text_position' => 'split',
            'banner_style' => 'pill',
            'is_published' => true,
        ])->assertRedirect();

        $template = $event->templates()->with('overlayObject')->firstOrFail();
        $this->assertSame('9:16', $template->config['aspect_ratio']);
        $this->assertSame('arch_cutout', $template->config['layout_style']);
        $this->assertSame(1080, $template->overlayObject->width);
        $this->assertSame(1920, $template->overlayObject->height);
    }

    public function test_wo_can_upload_marketing_watermark_and_embed_in_photos_and_twibbon_slots(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Magnolia WO');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Watermark Wedding',
            'slug' => 'watermark-wedding',
            'status' => EventStatus::Active->value,
        ]);

        // 1. WO uploads marketing watermark logo
        $this->actingAs($owner)
            ->post("/tenants/{$tenant->getKey()}/watermark", [
                'watermark' => UploadedFile::fake()->image('wo-logo.png', 240, 80),
                'enabled' => true,
                'position' => 'bottom-right',
                'opacity' => 80,
                'scale' => 20,
                'tagline' => '@magnolia.wo',
            ])
            ->assertRedirect();

        $tenant->refresh();
        $this->assertTrue($tenant->hasActiveWatermark());
        $this->actingAs($owner)->get("/tenants/{$tenant->getKey()}/watermark")->assertOk();
        $this->get("/e/{$event->slug}/watermark")->assertOk();

        // 2. Twibbon created with reserved watermark slot
        $this->actingAs($owner)->post("/events/{$event->getKey()}/templates", [
            'name' => 'Branded Frame',
            'aspect_ratio' => '1:1',
            'layout_style' => 'classic_border',
            'headline' => 'Watermark Wedding',
            'watermark_slot' => 'bottom-left',
            'watermark_label' => 'Photo by Magnolia WO',
            'is_published' => true,
        ])->assertRedirect();

        $template = $event->templates()->firstOrFail();
        $this->assertSame('bottom-left', $template->config['watermark_slot']);

        // 3. Guest upload WITHOUT frame still gets watermarked framedObject
        $start = $this->postJson("/e/{$event->slug}/sessions", ['guest_name' => 'Dina', 'consent' => true])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $noFrameUpload = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('plain.jpg', 900, 600),
                'idempotency_key' => 'wm-plain-1',
            ])->assertCreated();

        $plainPhoto = $event->photos()->with('framedObject')->findOrFail($noFrameUpload->json('photo.id'));
        $this->assertNotNull($plainPhoto->framed_object_id);

        // 4. Guest upload WITH frame applies both frame + watermark
        $framedUpload = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('framed.jpg', 900, 900),
                'template_id' => $template->getKey(),
                'idempotency_key' => 'wm-framed-1',
            ])->assertCreated();

        $framedPhoto = $event->photos()->with('framedObject')->findOrFail($framedUpload->json('photo.id'));
        $this->assertSame(1080, $framedPhoto->framedObject->width);

        // 5. Removing watermark cleans up cleanly
        $this->actingAs($owner)
            ->delete("/tenants/{$tenant->getKey()}/watermark")
            ->assertRedirect();

        $this->assertFalse($tenant->fresh()->hasActiveWatermark());
        $this->get("/e/{$event->slug}/watermark")->assertNotFound();
    }
}
