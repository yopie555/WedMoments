<?php

namespace Tests\Feature\Storage;

use App\Enums\EventStatus;
use App\Jobs\ProcessUploadedPhoto;
use App\Models\User;
use App\Services\EventService;
use App\Services\GuestSessionService;
use App\Services\StorageService;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorageAndProcessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_photo_object_keys_and_hour_buckets_respect_event_timezone(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Timezone Studio');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Makassar Evening',
            'slug' => 'makassar-evening',
            'timezone' => 'Asia/Makassar', // UTC+8
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Rizky',
            'consent' => true,
        ])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $upload = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('moment.jpg', 600, 600),
                'idempotency_key' => 'tz-key-1',
            ])
            ->assertCreated();

        $photo = $event->photos()->with(['storageObject', 'thumbnailObject'])->findOrFail($upload->json('photo.id'));

        $expectedLocalHour = now('Asia/Makassar')->format('Y/m/d/H');
        $expectedBucket = now('Asia/Makassar')->format('Y-m-d-H');

        $this->assertSame('Asia/Makassar', $photo->timezone);
        $this->assertSame($expectedBucket, $photo->event_hour_bucket);
        $this->assertStringStartsWith("events/{$event->getKey()}/{$expectedLocalHour}/photo-", $photo->storageObject->object_key);
        $this->assertStringStartsWith("events/{$event->getKey()}/{$expectedLocalHour}/thumb-", $photo->thumbnailObject->object_key);
        Storage::disk('local')->assertExists($photo->storageObject->object_key);
        Storage::disk('local')->assertExists($photo->thumbnailObject->object_key);
    }

    public function test_processing_job_regenerates_missing_thumbnail_from_original_storage_object(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Queue Studio');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Queue Event',
            'slug' => 'queue-event',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Sari',
            'consent' => true,
        ])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $upload = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('repair.jpg', 500, 500),
                'idempotency_key' => 'repair-1',
            ])
            ->assertCreated();

        $photo = $event->photos()->with('thumbnailObject')->findOrFail($upload->json('photo.id'));
        $oldThumb = $photo->thumbnailObject;
        $photo->forceFill(['thumbnail_object_id' => null])->save();
        app(StorageService::class)->deleteQuietly($oldThumb);

        $this->assertNull($photo->fresh()->thumbnail_object_id);

        ProcessUploadedPhoto::dispatchSync($photo->getKey());

        $photo->refresh()->load('thumbnailObject');
        $this->assertNotNull($photo->thumbnailObject);
        Storage::disk('local')->assertExists($photo->thumbnailObject->object_key);
    }

    public function test_presign_and_finalize_verify_object_and_reject_invalid_object_keys_without_consuming_quota(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'S3 Flow Studio');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Presign Event',
            'slug' => 'presign-event',
            'timezone' => 'Asia/Jayapura',
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Tono',
            'consent' => true,
        ])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads/presign", [
                'mime_type' => 'image/jpeg',
                'size_bytes' => 1024,
                'idempotency_key' => 'presign-1',
            ])
            ->assertOk()
            ->assertJsonPath('mode', 'direct_server');

        // Finalizing missing or cross-event key fails without consuming quota
        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads/finalize", [
                'disk' => 'local',
                'object_key' => 'events/999999/hacked.jpg',
                'idempotency_key' => 'presign-1',
            ])
            ->assertUnprocessable();

        // Put real staged bytes under valid event prefix and finalize
        $stagedKey = "events/{$event->getKey()}/2026/12/24/15/staged-1.jpg";
        $fakeFile = UploadedFile::fake()->image('staged.jpg', 320, 320);
        Storage::disk('local')->put($stagedKey, file_get_contents($fakeFile->getRealPath()));

        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads/finalize", [
                'disk' => 'local',
                'object_key' => $stagedKey,
                'idempotency_key' => 'presign-1',
            ])
            ->assertCreated()
            ->assertJsonPath('session.photo_count', 1);
    }
}
