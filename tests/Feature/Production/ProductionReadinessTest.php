<?php

namespace Tests\Feature\Production;

use App\Enums\EventStatus;
use App\Enums\GuestSessionStatus;
use App\Models\AlbumExport;
use App\Models\GuestSession;
use App\Models\StorageObject;
use App\Models\User;
use App\Services\EventService;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_readiness_endpoint_reports_ok(): void
    {
        $this->getJson('/health/ready')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.storage', 'ok');
    }

    public function test_security_headers_and_noindex_apply_to_public_event_routes(): void
    {
        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Sec Studio');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Private Link Event',
            'slug' => 'private-link-event',
            'status' => EventStatus::Active->value,
        ]);

        $response = $this->get("/e/{$event->slug}/gallery")->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString('camera=(self)', (string) $response->headers->get('Permissions-Policy'));
    }

    public function test_cleanup_expired_command_marks_overdue_sessions_and_purges_expired_exports(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Cleanup Studio');
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Cleanup Event',
            'slug' => 'cleanup-event',
            'status' => EventStatus::Active->value,
        ]);

        $expiredSession = GuestSession::factory()->create([
            'event_id' => $event->getKey(),
            'status' => GuestSessionStatus::Active->value,
            'expires_at' => now()->subMinute(),
        ]);

        $activeSession = GuestSession::factory()->create([
            'event_id' => $event->getKey(),
            'status' => GuestSessionStatus::Active->value,
            'expires_at' => now()->addHour(),
        ]);

        Storage::disk('local')->put('events/1/exports/old.zip', 'zip-bytes');
        $obj = StorageObject::query()->create([
            'tenant_id' => $tenant->getKey(),
            'event_id' => $event->getKey(),
            'disk' => 'local',
            'object_key' => 'events/1/exports/old.zip',
            'mime_type' => 'application/zip',
            'size_bytes' => 9,
        ]);

        $export = AlbumExport::query()->create([
            'event_id' => $event->getKey(),
            'status' => 'ready',
            'photo_count' => 1,
            'storage_object_id' => $obj->getKey(),
            'expires_at' => now()->subHour(),
        ]);

        $this->artisan('wedmoments:cleanup-expired')->assertExitCode(0);

        $this->assertSame(GuestSessionStatus::Expired, $expiredSession->fresh()->status);
        $this->assertSame(GuestSessionStatus::Active, $activeSession->fresh()->status);
        $this->assertDatabaseMissing('album_exports', ['id' => $export->getKey()]);
        Storage::disk('local')->assertMissing('events/1/exports/old.zip');
    }
}
