<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StartGuestSessionRequest;
use App\Models\Event;
use App\Services\GuestSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class GuestSessionController extends Controller
{
    public function __construct(
        private readonly GuestSessionService $sessions,
    ) {}

    public function store(StartGuestSessionRequest $request, string $slug): RedirectResponse|JsonResponse
    {
        $event = Event::query()
            ->with('setting')
            ->where('slug', $slug)
            ->firstOrFail();

        $validated = $request->validated();
        $existingToken = $this->sessions->extractRawToken($request, $event);

        $result = $this->sessions->startOrResume(
            event: $event,
            guestName: (string) $validated['guest_name'],
            existingRawToken: $existingToken,
            accessPin: $validated['access_pin'] ?? null,
            consentAccepted: (bool) ($validated['consent'] ?? false),
            userAgent: $request->userAgent(),
        );

        $expiryMinutes = $event->setting?->session_expiry_minutes ?? 1440;
        $cookie = cookie(
            name: $this->sessions->cookieNameForEvent($event),
            value: $result['raw_token'],
            minutes: $expiryMinutes,
            path: '/',
            domain: null,
            secure: $request->isSecure(),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );

        if ($request->expectsJson()) {
            return response()->json([
                'resumed' => $result['resumed'],
                'session' => $this->sessions->present($result['session']),
            ], $result['resumed'] ? 200 : 201)->withCookie($cookie);
        }

        return redirect()
            ->route('events.public.show', $event->slug)
            ->withCookie($cookie)
            ->with('status', $result['resumed'] ? 'Resumed your existing guest session.' : 'Guest session started.');
    }
}
