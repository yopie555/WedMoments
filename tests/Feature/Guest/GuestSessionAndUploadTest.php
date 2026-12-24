<?php

namespace Tests\Feature\Guest;

use App\Enums\EventStatus;
use App\Enums\GuestSessionStatus;
use App\Models\Event;
use App\Models\GuestSession;
use App\Models\Photo;
use App\Models\User;
use App\Services\EventService;
use App\Services\GuestSessionService;
use App\Services\TenantProvisioningService;
use App\Services\UploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GuestSessionAndUploadTest extends TestCase
{
    use RefreshDatabase;

    private function makeActiveEvent(array $overrides = []): Event
    {
        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Wedding Host');

        return app(EventService::class)->create($tenant, $owner, array_merge([
            'title' => 'Laras & Dion',
            'slug' => 'laras-dion-'.Str::lower(Str::random(5)),
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
        ], $overrides));
    }

    public function test_guest_cannot_upload_without_a_session_and_name_is_mandatory(): void
    {
        Storage::fake('local');
        $event = $this->makeActiveEvent();

        // Uploading without starting a named session fails
        $this->postJson("/e/{$event->slug}/uploads", [
            'photo' => UploadedFile::fake()->image('test.jpg', 400, 400),
            'idempotency_key' => 'key-1',
        ])->assertUnprocessable();

        // Empty name is rejected
        $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => '   ',
            'consent' => true,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('guest_sessions', 0);
    }

    public function test_new_guest_session_receives_default_limit_10_and_resumes_on_qr_rescan_and_refresh(): void
    {
        Storage::fake('local');
        $event = $this->makeActiveEvent();
        $cookieName = app(GuestSessionService::class)->cookieNameForEvent($event);

        $startResponse = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Budi Santoso',
            'consent' => true,
        ])->assertCreated();

        $startResponse->assertJsonPath('session.photo_limit', 10)
            ->assertJsonPath('session.photo_count', 0)
            ->assertJsonPath('session.remaining_quota', 10);

        $rawToken = $startResponse->getCookie($cookieName)?->getValue();
        $this->assertNotNull($rawToken);

        // Upload 7 photos
        for ($i = 1; $i <= 7; $i++) {
            $res = $this->withHeader('X-Guest-Session-Token', $rawToken)
                ->postJson("/e/{$event->slug}/uploads", [
                    'photo' => UploadedFile::fake()->image("photo-{$i}.jpg", 400, 400),
                    'idempotency_key' => "upload-{$i}",
                ]);
            $res->assertCreated();
        }

        // Refresh / QR re-scan resumes same session with 7 used and 3 remaining
        $this->withHeader('X-Guest-Session-Token', $rawToken)
            ->get("/e/{$event->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('guestSession.photo_count', 7)
                ->where('guestSession.photo_limit', 10)
                ->where('guestSession.remaining_quota', 3)
            );

        // Attempting to re-submit session start in same browser resumes instead of resetting
        $this->withHeader('X-Guest-Session-Token', $rawToken)
            ->postJson("/e/{$event->slug}/sessions", [
                'guest_name' => 'Budi Santoso',
                'consent' => true,
            ])
            ->assertOk()
            ->assertJsonPath('resumed', true)
            ->assertJsonPath('session.photo_count', 7)
            ->assertJsonPath('session.remaining_quota', 3);
    }

    public function test_11th_upload_is_impossible_and_failed_uploads_do_not_consume_quota(): void
    {
        Storage::fake('local');
        $event = $this->makeActiveEvent();

        $start = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Citra',
            'consent' => true,
        ])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        // Rejected invalid file does NOT consume quota
        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->create('malicious.txt', 10, 'text/plain'),
                'idempotency_key' => 'bad-file',
            ])
            ->assertUnprocessable();

        $session = GuestSession::query()->firstOrFail();
        $this->assertSame(0, $session->photo_count);

        // Upload 10 valid photos
        for ($i = 1; $i <= 10; $i++) {
            $this->withHeader('X-Guest-Session-Token', $token)
                ->postJson("/e/{$event->slug}/uploads", [
                    'photo' => UploadedFile::fake()->image("ok-{$i}.jpg", 300, 300),
                    'idempotency_key' => "ok-{$i}",
                ])
                ->assertCreated();
        }

        $session->refresh();
        $this->assertSame(10, $session->photo_count);
        $this->assertSame(GuestSessionStatus::Exhausted, $session->status);

        // 11th upload is blocked
        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('eleventh.jpg', 300, 300),
                'idempotency_key' => 'ok-11',
            ])
            ->assertUnprocessable();

        $this->assertSame(10, Photo::query()->where('guest_session_id', $session->getKey())->count());
    }

    public function test_retried_uploads_with_same_idempotency_key_do_not_duplicate_or_double_count(): void
    {
        Storage::fake('local');
        $event = $this->makeActiveEvent();

        $start = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Dina',
            'consent' => true,
        ])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $payload = [
            'photo' => UploadedFile::fake()->image('retry.jpg', 400, 400),
            'idempotency_key' => 'same-key-uuid',
        ];

        $first = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", $payload)
            ->assertCreated()
            ->assertJsonPath('duplicate', false)
            ->assertJsonPath('session.photo_count', 1);

        $second = $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('retry.jpg', 400, 400),
                'idempotency_key' => 'same-key-uuid',
            ])
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('session.photo_count', 1);

        $this->assertSame($first->json('photo.id'), $second->json('photo.id'));
        $this->assertDatabaseCount('photos', 1);
    }

    public function test_two_guests_with_same_name_remain_separate_sessions(): void
    {
        Storage::fake('local');
        $event = $this->makeActiveEvent();
        $cookieName = app(GuestSessionService::class)->cookieNameForEvent($event);

        $s1 = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Andi Pratama',
            'consent' => true,
        ])->assertCreated();
        $t1 = $s1->getCookie($cookieName)->getValue();

        $s2 = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Andi Pratama',
            'consent' => true,
        ])->assertCreated();
        $t2 = $s2->getCookie($cookieName)->getValue();

        $this->assertNotSame($s1->json('session.id'), $s2->json('session.id'));

        $this->withHeader('X-Guest-Session-Token', $t1)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('a1.jpg', 300, 300),
                'idempotency_key' => 'a1',
            ])->assertCreated();

        $this->withHeader('X-Guest-Session-Token', $t2)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('b1.jpg', 300, 300),
                'idempotency_key' => 'b1',
            ])->assertCreated();

        $this->assertSame(1, GuestSession::query()->find($s1->json('session.id'))->photo_count);
        $this->assertSame(1, GuestSession::query()->find($s2->json('session.id'))->photo_count);
    }

    public function test_expired_revoked_and_owner_configured_limit_are_enforced_server_side(): void
    {
        Storage::fake('local');
        $event = $this->makeActiveEvent(['photo_limit_per_session' => 2]);

        $start = $this->postJson("/e/{$event->slug}/sessions", [
            'guest_name' => 'Eko',
            'consent' => true,
        ])->assertCreated()
            ->assertJsonPath('session.photo_limit', 2);

        $session = GuestSession::query()->findOrFail($start->json('session.id'));
        $uploadService = app(UploadService::class);

        $uploadService->uploadForSession($event, $session, UploadedFile::fake()->image('1.jpg', 300, 300), 'k1');
        $uploadService->uploadForSession($event, $session->fresh(), UploadedFile::fake()->image('2.jpg', 300, 300), 'k2');

        // 3rd blocked by owner limit=2
        $this->expectException(ValidationException::class);
        $uploadService->uploadForSession($event, $session->fresh(), UploadedFile::fake()->image('3.jpg', 300, 300), 'k3');
    }

    public function test_expired_and_revoked_sessions_cannot_upload_and_cross_event_session_is_blocked(): void
    {
        Storage::fake('local');
        $eventA = $this->makeActiveEvent(['slug' => 'event-a-guest']);
        $eventB = $this->makeActiveEvent(['slug' => 'event-b-guest']);
        $cookieA = app(GuestSessionService::class)->cookieNameForEvent($eventA);

        $startA = $this->postJson("/e/{$eventA->slug}/sessions", [
            'guest_name' => 'Farah',
            'consent' => true,
        ])->assertCreated();
        $tokenA = $startA->getCookie($cookieA)->getValue();
        $sessionA = GuestSession::query()->findOrFail($startA->json('session.id'));

        // Cross-event usage of tokenA on eventB fails
        $this->withHeader('X-Guest-Session-Token', $tokenA)
            ->postJson("/e/{$eventB->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('cross.jpg', 300, 300),
                'idempotency_key' => 'cross-1',
            ])->assertUnprocessable();

        // Expired session cannot upload
        $sessionA->update(['expires_at' => now()->subMinute()]);
        $this->withHeader('X-Guest-Session-Token', $tokenA)
            ->postJson("/e/{$eventA->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('exp.jpg', 300, 300),
                'idempotency_key' => 'exp-1',
            ])->assertUnprocessable();

        // Revoked session cannot upload
        $sessionA->update(['expires_at' => now()->addHour(), 'status' => GuestSessionStatus::Revoked->value]);
        $this->withHeader('X-Guest-Session-Token', $tokenA)
            ->postJson("/e/{$eventA->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('rev.jpg', 300, 300),
                'idempotency_key' => 'rev-1',
            ])->assertUnprocessable();
    }
}
