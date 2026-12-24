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

        $photo = $event->photos()->findOrFail($upload->json('photo.id'));
        $this->assertSame($template->getKey(), $photo->template_id);
        $this->assertNotNull($photo->storage_object_id);
        $this->assertNotNull($photo->framed_object_id);
        $this->assertNotNull($photo->thumbnail_object_id);

        // Unpublishing blocks public overlay endpoint
        app(TemplateService::class)->setPublished($template, $owner, false);
        $this->get("/e/{$event->slug}/templates/{$template->getKey()}/overlay")
            ->assertNotFound();
    }
}
