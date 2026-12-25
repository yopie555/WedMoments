<?php

namespace App\Http\Controllers;

use App\Enums\GuestSessionStatus;
use App\Models\AlbumExport;
use App\Models\Event;
use App\Models\GuestSession;
use App\Services\AuditLogService;
use App\Services\EventAnalyticsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class EventInsightsController extends Controller
{
    public function __construct(
        private readonly EventAnalyticsService $analytics,
        private readonly AuditLogService $auditLogs,
    ) {}

    public function index(Request $request, Event $event): Response
    {
        Gate::authorize('view', $event);
        $event->load('tenant.activeSubscription');

        $search = Str::of((string) $request->query('q', ''))->squish()->lower()->toString();

        $sessions = $event->guestSessions()
            ->when($search !== '', fn ($q) => $q->where('guest_name_normalized', 'like', "%{$search}%"))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (GuestSession $session) => [
                'id' => $session->getKey(),
                'guest_name' => $session->guest_name,
                'photo_count' => $session->photo_count,
                'photo_limit' => $session->photo_limit,
                'remaining_quota' => $session->remainingQuota(),
                'status' => $session->status->value,
                'status_label' => $session->status->label(),
                'started_at' => $session->started_at?->setTimezone($event->timezone)->format('d M Y H:i'),
                'last_activity_at' => $session->last_activity_at?->setTimezone($event->timezone)->format('d M Y H:i'),
                'expires_at' => $session->expires_at?->setTimezone($event->timezone)->format('d M Y H:i'),
            ]);

        $exports = $event->hasMany(AlbumExport::class)
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn ($exp) => [
                'id' => $exp->getKey(),
                'status' => $exp->status,
                'photo_count' => $exp->photo_count,
                'error_message' => $exp->error_message,
                'created_at' => $exp->created_at?->setTimezone($event->timezone)->format('d M Y H:i'),
                'download_url' => $exp->status === 'ready'
                    ? route('events.exports.download', [$event, $exp])
                    : null,
            ]);

        return Inertia::render('Events/Insights', [
            'event' => [
                'id' => $event->getKey(),
                'title' => $event->title,
                'timezone' => $event->timezone,
            ],
            'analytics' => $this->analytics->summary($event),
            'sessions' => $sessions,
            'exports' => $exports,
            'zipExportAllowed' => (bool) ($event->tenant?->activeSubscription?->features['zip_export'] ?? false),
            'canUpdate' => Gate::allows('update', $event),
            'search' => $request->query('q', ''),
        ]);
    }

    public function revokeSession(Request $request, Event $event, GuestSession $guestSession): RedirectResponse
    {
        Gate::authorize('update', $event);
        abort_if($guestSession->event_id !== $event->getKey(), 404);

        $guestSession->forceFill(['status' => GuestSessionStatus::Revoked->value])->save();

        $this->auditLogs->record(
            action: 'guest_session.revoked',
            actor: $request->user(),
            tenant: $event->tenant,
            subject: $guestSession,
            metadata: ['event_id' => $event->getKey()],
            ipAddress: $request->ip(),
        );

        return back()->with('status', "Session #{$guestSession->getKey()} revoked.");
    }

    public function adjustQuota(Request $request, Event $event, GuestSession $guestSession): RedirectResponse
    {
        Gate::authorize('update', $event);
        abort_if($guestSession->event_id !== $event->getKey(), 404);

        $validated = $request->validate([
            'photo_limit' => ['nullable', 'integer', 'min:1', 'max:200', 'required_without:add_quota'],
            'add_quota' => ['nullable', 'integer', 'min:1', 'max:100', 'required_without:photo_limit'],
        ]);

        $newLimit = isset($validated['photo_limit'])
            ? (int) $validated['photo_limit']
            : min(200, (int) $guestSession->photo_limit + (int) $validated['add_quota']);

        $updates = ['photo_limit' => $newLimit];
        if ($guestSession->status === GuestSessionStatus::Exhausted && $guestSession->photo_count < $newLimit) {
            $updates['status'] = GuestSessionStatus::Active->value;
        } elseif ($guestSession->status === GuestSessionStatus::Active && $guestSession->photo_count >= $newLimit) {
            $updates['status'] = GuestSessionStatus::Exhausted->value;
        }

        $guestSession->forceFill($updates)->save();

        $this->auditLogs->record(
            action: 'guest_session.quota_adjusted',
            actor: $request->user(),
            tenant: $event->tenant,
            subject: $guestSession,
            metadata: ['event_id' => $event->getKey(), 'new_limit' => $newLimit],
            ipAddress: $request->ip(),
        );

        return back()->with('status', "Updated {$guestSession->guest_name} quota limit to {$newLimit} photos.");
    }
}
