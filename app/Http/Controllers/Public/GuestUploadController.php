<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\GuestUploadRequest;
use App\Models\Event;
use App\Models\Photo;
use App\Services\GuestSessionService;
use App\Services\StorageService;
use App\Services\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class GuestUploadController extends Controller
{
    public function __construct(
        private readonly GuestSessionService $sessions,
        private readonly UploadService $uploads,
        private readonly StorageService $storage,
    ) {}

    public function store(GuestUploadRequest $request, string $slug): JsonResponse
    {
        $event = Event::query()
            ->with('setting')
            ->where('slug', $slug)
            ->firstOrFail();

        $session = $this->sessions->resolveFromRequest($request, $event);

        if ($session === null) {
            throw ValidationException::withMessages([
                'session' => 'Please enter your name to start a guest session before uploading.',
            ]);
        }

        $validated = $request->validated();

        $result = $this->uploads->uploadForSession(
            event: $event,
            session: $session,
            file: $request->file('photo'),
            idempotencyKey: (string) $validated['idempotency_key'],
            templateId: isset($validated['template_id']) ? (int) $validated['template_id'] : null,
            caption: $validated['caption'] ?? null,
            frameCrop: [
                'crop_mode' => $validated['crop_mode'] ?? 'cover',
                'zoom' => isset($validated['crop_zoom']) ? (float) $validated['crop_zoom'] : 1.0,
                'offset_x' => isset($validated['crop_offset_x']) ? (float) $validated['crop_offset_x'] : 0.0,
                'offset_y' => isset($validated['crop_offset_y']) ? (float) $validated['crop_offset_y'] : 0.0,
                'rotate' => isset($validated['crop_rotate']) ? (float) $validated['crop_rotate'] : 0.0,
                'filter' => $validated['crop_filter'] ?? 'none',
            ],
        );

        $photo = $result['photo'];

        return response()->json([
            'duplicate' => $result['duplicate'],
            'photo' => [
                'id' => $photo->getKey(),
                'guest_name' => $photo->guest_name,
                'status' => $photo->status->value,
                'captured_at' => $photo->captured_at?->setTimezone($event->timezone)->toIso8601String(),
                'uploaded_at' => $photo->uploaded_at?->setTimezone($event->timezone)->toIso8601String(),
                'thumb_url' => route('events.public.session-photo.thumb', [$event->slug, $photo->getKey()]),
            ],
            'session' => $this->sessions->present($result['session']),
        ], $result['duplicate'] ? 200 : 201);
    }

    public function presign(Request $request, string $slug): JsonResponse
    {
        $event = Event::query()->with('setting')->where('slug', $slug)->firstOrFail();
        $session = $this->sessions->resolveFromRequest($request, $event);

        if ($session === null) {
            throw ValidationException::withMessages([
                'session' => 'Please enter your name to start a guest session before uploading.',
            ]);
        }

        $validated = $request->validate([
            'mime_type' => ['required', 'string'],
            'size_bytes' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);

        return response()->json(
            $this->uploads->presignForSession(
                event: $event,
                session: $session,
                mimeType: (string) $validated['mime_type'],
                sizeBytes: (int) $validated['size_bytes'],
                idempotencyKey: (string) $validated['idempotency_key'],
            ),
        );
    }

    public function finalize(Request $request, string $slug): JsonResponse
    {
        $event = Event::query()->with('setting')->where('slug', $slug)->firstOrFail();
        $session = $this->sessions->resolveFromRequest($request, $event);

        if ($session === null) {
            throw ValidationException::withMessages([
                'session' => 'Please enter your name to start a guest session before uploading.',
            ]);
        }

        $validated = $request->validate([
            'disk' => ['required', 'string', 'max:32'],
            'object_key' => ['required', 'string', 'max:512'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'template_id' => ['nullable', 'integer'],
            'caption' => ['nullable', 'string', 'max:280'],
        ]);

        $result = $this->uploads->finalizeDirectUpload(
            event: $event,
            session: $session,
            diskName: (string) $validated['disk'],
            objectKey: (string) $validated['object_key'],
            idempotencyKey: (string) $validated['idempotency_key'],
            templateId: isset($validated['template_id']) ? (int) $validated['template_id'] : null,
            caption: $validated['caption'] ?? null,
        );

        $photo = $result['photo'];

        return response()->json([
            'duplicate' => $result['duplicate'],
            'photo' => [
                'id' => $photo->getKey(),
                'guest_name' => $photo->guest_name,
                'status' => $photo->status->value,
                'thumb_url' => route('events.public.session-photo.thumb', [$event->slug, $photo->getKey()]),
            ],
            'session' => $this->sessions->present($result['session']),
        ], $result['duplicate'] ? 200 : 201);
    }

    public function sessionThumbnail(Request $request, string $slug, Photo $photo): Response
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();
        $session = $this->sessions->resolveFromRequest($request, $event);

        abort_if(
            $session === null
            || $photo->event_id !== $event->getKey()
            || $photo->guest_session_id !== $session->getKey(),
            403,
        );

        $object = $photo->thumbnailObject ?? $photo->framedObject ?? $photo->storageObject;
        abort_if($object === null, 404);

        $bytes = $this->storage->getBytes($object);

        return response($bytes, 200, [
            'Content-Type' => $object->mime_type,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
