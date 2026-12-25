<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateTenantRequest;
use App\Models\Tenant;
use App\Services\AuditLogService;
use App\Services\ImageProcessingService;
use App\Services\StorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
        private readonly StorageService $storage,
        private readonly ImageProcessingService $images,
    ) {}

    public function show(Tenant $tenant): Response
    {
        Gate::authorize('view', $tenant);

        $tenant->load([
            'activeSubscription',
            'memberships.user:id,name,email,status',
        ]);

        $wmConfig = $tenant->watermarkConfig();

        return Inertia::render('Tenants/Settings', [
            'tenant' => [
                'id' => $tenant->getKey(),
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'default_timezone' => $tenant->default_timezone,
                'city' => $tenant->city ?? '',
            ],
            'watermark' => [
                'has_image' => filled($tenant->watermark_path),
                'image_url' => filled($tenant->watermark_path)
                    ? route('tenants.watermark.image', $tenant).'?v='.($tenant->updated_at?->timestamp ?? 1)
                    : null,
                ...$wmConfig,
            ],
            'subscription' => $tenant->activeSubscription ? [
                'plan_code' => $tenant->activeSubscription->plan_code->value,
                'status' => $tenant->activeSubscription->status->value,
                'max_events' => $tenant->activeSubscription->max_events,
                'max_storage_mb' => $tenant->activeSubscription->max_storage_mb,
                'default_photo_limit_per_session' => $tenant->activeSubscription->default_photo_limit_per_session,
            ] : null,
            'members' => $tenant->memberships->map(fn ($membership) => [
                'id' => $membership->getKey(),
                'user_id' => $membership->user_id,
                'name' => $membership->user?->name,
                'email' => $membership->user?->email,
                'role' => $membership->role->value,
                'role_label' => $membership->role->label(),
            ]),
            'canUpdate' => Gate::allows('update', $tenant),
            'timezones' => [
                'Asia/Jakarta',
                'Asia/Makassar',
                'Asia/Jayapura',
                'Asia/Singapore',
                'UTC',
            ],
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validated();

        $tenant->update([
            'name' => $validated['name'],
            'city' => filled($validated['city'] ?? null) ? trim((string) $validated['city']) : null,
            'default_timezone' => $validated['default_timezone'],
        ]);

        $this->auditLogs->record(
            action: 'tenant.updated',
            actor: $request->user(),
            tenant: $tenant,
            subject: $tenant,
            metadata: $validated,
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'Workspace settings updated.');
    }

    public function uploadWatermark(Request $request, Tenant $tenant): RedirectResponse
    {
        Gate::authorize('update', $tenant);

        $validated = $request->validate([
            'watermark' => [$tenant->watermark_path ? 'nullable' : 'required', 'image', 'mimes:png,webp,jpg,jpeg', 'max:4096'],
            'enabled' => ['nullable', 'boolean'],
            'position' => ['required', 'in:bottom-right,bottom-left,top-right,top-left,bottom-center'],
            'opacity' => ['required', 'integer', 'min:15', 'max:100'],
            'scale' => ['required', 'integer', 'min:8', 'max:35'],
            'tagline' => ['nullable', 'string', 'max:80'],
        ]);

        $diskName = $tenant->watermark_disk;
        $objectKey = $tenant->watermark_path;
        $mimeType = $tenant->watermark_mime;

        if ($request->hasFile('watermark')) {
            $bytes = (string) file_get_contents($request->file('watermark')->getRealPath());
            $meta = $this->images->inspectBinary($bytes);

            if (filled($objectKey) && filled($diskName)) {
                $this->storage->deleteKeyQuietly($diskName, $objectKey);
            }

            $diskName = $this->storage->activeDisk();
            $objectKey = sprintf('tenants/%d/watermark/wm-%s.%s', $tenant->getKey(), Str::ulid()->toBase32(), $meta['extension']);
            Storage::disk($diskName)->put($objectKey, $bytes, ['visibility' => 'private']);
            $mimeType = $meta['mime_type'];
        }

        $settings = [
            'enabled' => $request->hasFile('watermark') && ! array_key_exists('enabled', $validated)
                ? true
                : (bool) ($validated['enabled'] ?? false),
            'position' => $validated['position'],
            'opacity' => (int) $validated['opacity'],
            'scale' => (int) $validated['scale'],
            'tagline' => trim((string) ($validated['tagline'] ?? '')),
        ];

        $tenant->update([
            'watermark_disk' => $diskName,
            'watermark_path' => $objectKey,
            'watermark_mime' => $mimeType,
            'watermark_settings' => $settings,
        ]);

        $this->auditLogs->record(
            action: 'tenant.watermark_updated',
            actor: $request->user(),
            tenant: $tenant,
            subject: $tenant,
            metadata: $settings,
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'WO marketing watermark saved.');
    }

    public function deleteWatermark(Request $request, Tenant $tenant): RedirectResponse
    {
        Gate::authorize('update', $tenant);

        if (filled($tenant->watermark_path) && filled($tenant->watermark_disk)) {
            $this->storage->deleteKeyQuietly($tenant->watermark_disk, $tenant->watermark_path);
        }

        $settings = $tenant->watermarkConfig();
        $settings['enabled'] = false;

        $tenant->update([
            'watermark_disk' => null,
            'watermark_path' => null,
            'watermark_mime' => null,
            'watermark_settings' => $settings,
        ]);

        $this->auditLogs->record(
            action: 'tenant.watermark_deleted',
            actor: $request->user(),
            tenant: $tenant,
            subject: $tenant,
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'WO marketing watermark removed.');
    }

    public function watermarkImage(Tenant $tenant): HttpResponse
    {
        Gate::authorize('view', $tenant);
        abort_if(blank($tenant->watermark_path) || blank($tenant->watermark_disk), 404);
        abort_if(! Storage::disk($tenant->watermark_disk)->exists($tenant->watermark_path), 404);

        return response((string) Storage::disk($tenant->watermark_disk)->get($tenant->watermark_path), 200, [
            'Content-Type' => $tenant->watermark_mime ?: 'image/png',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
