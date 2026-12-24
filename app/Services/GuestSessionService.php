<?php

namespace App\Services;

use App\Enums\GuestSessionStatus;
use App\Models\Event;
use App\Models\GuestSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manages cryptographically random guest upload sessions, QR re-scan resumption, and expiry.
 */
class GuestSessionService
{
    public function cookieNameForEvent(Event $event): string
    {
        return 'wm_gs_'.$event->getKey();
    }

    public function normalizeGuestName(string $name): string
    {
        return Str::of($name)->squish()->lower()->toString();
    }

    public function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    public function extractRawToken(Request $request, Event $event): ?string
    {
        $headerToken = $request->header('X-Guest-Session-Token');
        if (is_string($headerToken) && strlen($headerToken) >= 32) {
            return $headerToken;
        }

        $cookieToken = $request->cookie($this->cookieNameForEvent($event));

        return is_string($cookieToken) && strlen($cookieToken) >= 32 ? $cookieToken : null;
    }

    /**
     * Resolve an existing guest session for this event from request storage/cookies.
     */
    public function resolveFromRequest(Request $request, Event $event): ?GuestSession
    {
        $rawToken = $this->extractRawToken($request, $event);

        if ($rawToken === null) {
            return null;
        }

        return $this->resolveByRawToken($event, $rawToken);
    }

    public function resolveByRawToken(Event $event, string $rawToken): ?GuestSession
    {
        $session = GuestSession::query()
            ->where('event_id', $event->getKey())
            ->where('session_token_hash', $this->hashToken($rawToken))
            ->first();

        if ($session === null) {
            return null;
        }

        if (
            in_array($session->status, [GuestSessionStatus::Active, GuestSessionStatus::Exhausted], true)
            && $session->expires_at !== null
            && $session->expires_at->isPast()
        ) {
            $session->forceFill(['status' => GuestSessionStatus::Expired->value])->save();
        }

        return $session;
    }

    /**
     * Resume an existing active/exhausted session or create a new one when none is active.
     *
     * @return array{session: GuestSession, raw_token: string, resumed: bool}
     */
    public function startOrResume(
        Event $event,
        string $guestName,
        ?string $existingRawToken = null,
        ?string $accessPin = null,
        bool $consentAccepted = false,
        ?string $userAgent = null,
    ): array {
        $event->loadMissing('setting');
        $setting = $event->setting;

        if ($existingRawToken !== null) {
            $existing = $this->resolveByRawToken($event, $existingRawToken);

            if (
                $existing !== null
                && in_array($existing->status, [GuestSessionStatus::Active, GuestSessionStatus::Exhausted], true)
            ) {
                $existing->forceFill(['last_activity_at' => now()])->save();

                return [
                    'session' => $existing,
                    'raw_token' => $existingRawToken,
                    'resumed' => true,
                ];
            }
        }

        if (! $event->isAcceptingGuests()) {
            throw ValidationException::withMessages([
                'guest_name' => 'This event is not currently accepting guest uploads.',
            ]);
        }

        if ($setting !== null && $setting->hasAccessPin()) {
            if (! filled($accessPin) || ! Hash::check((string) $accessPin, (string) $setting->access_pin_hash)) {
                throw ValidationException::withMessages([
                    'access_pin' => 'Invalid event access PIN.',
                ]);
            }
        }

        if (($setting?->require_consent ?? true) && ! $consentAccepted) {
            throw ValidationException::withMessages([
                'consent' => 'Please accept the photo privacy notice before continuing.',
            ]);
        }

        $cleanName = Str::of($guestName)->squish()->toString();
        if ($cleanName === '') {
            throw ValidationException::withMessages([
                'guest_name' => 'Please enter your name before continuing.',
            ]);
        }

        $rawToken = bin2hex(random_bytes(32));
        $limit = $setting?->photo_limit_per_session ?? 10;
        $expiryMinutes = $setting?->session_expiry_minutes ?? 1440;

        $session = GuestSession::query()->create([
            'event_id' => $event->getKey(),
            'guest_name' => $cleanName,
            'guest_name_normalized' => $this->normalizeGuestName($cleanName),
            'session_token_hash' => $this->hashToken($rawToken),
            'device_hint_hash' => $userAgent !== null
                ? hash_hmac('sha256', substr($userAgent, 0, 250), (string) config('app.key'))
                : null,
            'photo_limit' => $limit,
            'photo_count' => 0,
            'status' => GuestSessionStatus::Active->value,
            'consent_accepted_at' => $consentAccepted ? now() : null,
            'started_at' => now(),
            'last_activity_at' => now(),
            'expires_at' => now()->addMinutes($expiryMinutes),
        ]);

        return [
            'session' => $session,
            'raw_token' => $rawToken,
            'resumed' => false,
        ];
    }

    /**
     * Format session state safely for frontend consumption without exposing token hashes or internal secrets.
     *
     * @return array<string, mixed>
     */
    public function present(GuestSession $session): array
    {
        return [
            'id' => $session->getKey(),
            'guest_name' => $session->guest_name,
            'photo_limit' => $session->photo_limit,
            'photo_count' => $session->photo_count,
            'remaining_quota' => $session->remainingQuota(),
            'status' => $session->status->value,
            'status_label' => $session->status->label(),
            'can_upload' => $session->canUpload(),
            'expires_at' => $session->expires_at?->toIso8601String(),
        ];
    }
}
