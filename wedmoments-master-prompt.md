# WedMoments --- Master Product & Development Prompt

## 1. Product Overview

Build **WedMoments**, a reusable, multi-tenant SaaS web platform for
collecting, organizing, and sharing photos at weddings and other events.

**Tagline:** Every Moment Deserves to Be Remembered.

Guests scan an event QR code, enter their name, then capture photos
using their phone camera or upload existing photos from their gallery.
They may apply an event-specific photo frame/twibbon before uploading.
Event owners can view, search, moderate, download, and archive all
submitted photos.

The platform must support many independent customers and events. It is
not a one-event website.

## 2. Non-Negotiable Guest Upload Rules

Implement the following as mandatory product requirements:

1.  **Guest name is required** before the guest can access the
    capture/upload flow.
2.  **Default maximum: 10 successfully uploaded photos per guest
    session.**
3.  A guest session is created or resumed for a particular event and
    guest/device context.
4.  **Scanning the same event QR again must resume the existing active
    session**, not automatically grant a fresh quota.
5.  The remaining quota must be displayed clearly, for example
    `7 / 10 photos used` and `3 photos remaining`.
6.  The backend is the authoritative source for quota enforcement.
    Frontend-only checks are insufficient.
7.  Count only photos whose upload has been accepted and committed
    successfully. Failed, cancelled, or rejected uploads must not
    consume quota.
8.  Enforce quota atomically on the server to prevent concurrent uploads
    from exceeding the limit.
9.  A session that reaches 10 accepted photos becomes `exhausted`;
    further uploads are blocked with a clear explanation.
10. Store the guest name and session reference with every photo for
    reliable search and grouping.

### Session identity and QR re-scan behavior

-   Generate a cryptographically random session token for each guest
    session.
-   Store the token securely on the guest device using an appropriate
    browser storage mechanism; do not expose internal database IDs.
-   When the guest scans the same event QR again on the same
    browser/device, validate and resume the existing active session and
    its existing quota.
-   Do not use the guest's name alone as a unique identity: multiple
    guests may share the same name.
-   If browser storage is cleared, the guest changes device/browser, or
    the token is unavailable, do not silently assume it is the same
    person. Provide a deliberate recovery or new-session flow according
    to event settings.
-   New-session creation must not be an easy way to bypass the limit.
    Design configurable safeguards such as event PIN, rate limits,
    device/session fingerprinting with privacy-conscious handling, and
    owner-defined policies. Do not rely on invasive fingerprinting.
-   Provide session expiry settings and clearly communicate when a
    session has expired.
-   Make the default limit configurable by the event owner or
    subscription plan, while keeping **10 photos per session as the
    default**.

## 3. Recommended Technology Stack

Use a maintainable web-first architecture:

-   Backend: Laravel
-   Frontend: Vue 3 Composition API
-   Integration: Inertia.js
-   Styling: Tailwind CSS
-   Database: PostgreSQL
-   Queue/cache: Redis with Laravel Queue
-   Realtime gallery: Laravel Reverb or an equivalent Laravel-compatible
    realtime mechanism
-   Object storage: S3-compatible object storage
-   Image processing: Intervention Image or libvips
-   QR generation: Laravel-compatible QR library
-   PWA: installable/responsive web experience where appropriate

Keep versions mutually compatible and use currently supported stable
releases when implementation begins. Document version choices.

## 4. User Roles and Multi-Tenancy

Support these roles:

-   **Platform Super Admin:** manages tenants, plans, platform
    configuration, and system health.
-   **Event Owner / Tenant Admin:** manages their events, branding,
    templates, guest uploads, gallery, access, and downloads.
-   **Event Staff:** receives limited permissions assigned by the owner,
    such as moderation or gallery management.
-   **Guest:** enters through an event QR/link; no mandatory account
    registration.

Tenant data must be isolated. Every tenant-owned resource must be
authorized against the active tenant and event. Never trust a tenant or
event ID supplied by the client without server-side authorization.

## 5. Guest Experience

### Guest journey

1.  Guest scans the event QR code.
2.  Web app opens the event-specific landing page.
3.  Validate event status, availability, and access requirements.
4.  Ask for the guest's name before showing camera/upload controls.
5.  Create a session or resume the existing active session.
6.  Display the remaining photo quota.
7.  Guest chooses **Take Photo** or **Upload from Gallery**.
8.  Show preview and allow the guest to apply an available event
    twibbon/frame.
9.  Guest confirms upload and any required privacy/consent notice.
10. Upload photo with progress, retry handling, and clear
    success/failure feedback.
11. Update quota only after successful server-side acceptance.
12. Show the event gallery if the owner has enabled guest gallery
    access.

### Camera and upload requirements

-   Use browser camera APIs through
    `navigator.mediaDevices.getUserMedia()` where supported.
-   Camera access requires HTTPS and explicit user permission.
-   Provide a gallery/file-picker fallback.
-   Support mobile-first layouts and common mobile browsers.
-   Validate MIME type, actual file content, dimensions, and file size
    on the server.
-   Handle interrupted connections, retries, duplicate submissions, and
    upload cancellation.
-   Use upload idempotency keys to avoid duplicate photo records when a
    request is retried.
-   Consider direct-to-object-storage uploads using short-lived signed
    URLs for large files; finalize and count the photo only after server
    verification.

## 6. Guest Name and Photo Attribution

The guest name is mandatory before upload.

For each accepted photo, store: - `guest_session_id` - `guest_name` (a
snapshot of the name at upload time) - `event_id` - `captured_at` -
`uploaded_at` - `timezone` - `template_id` when a frame was applied -
storage object references - moderation and processing status

Allow the owner to search photos by guest name. Since names are not
unique, search results must preserve session grouping and must not merge
different sessions merely because their names match.

Provide sensible normalization for searching names while preserving the
original display value. Avoid exposing guest session tokens in URLs or
public metadata.

## 7. Twibbon / Frame Studio

Create an owner-facing editor to: - Upload transparent PNG overlays. -
Configure event logo, names, date, typography, colors, and decorative
elements. - Create multiple templates per event. - Preview frames with
sample photos. - Publish, unpublish, and set a default template. -
Configure whether a frame is optional or required for guests.

Render the final composition server-side or through a reliable
image-processing pipeline. Preserve the original upload when configured,
and store the framed output as a separate derivative where appropriate.

## 8. Event Owner Dashboard

Provide: - Event CRUD and event branding. - Event-specific public URL
and QR code. - Guest upload configuration, including the default
10-photo session limit. - Guest session list and quota usage. - Gallery
with search by guest name. - Filters by date, capture time, upload time,
template, and moderation status. - Hourly timeline/folder-style
browsing. - Photo preview, moderation, deletion, and download. - Bulk
download and ZIP album export. - Staff roles and permissions. - Event
analytics: number of sessions, accepted photos, rejected uploads,
storage usage, and upload activity. - Gallery visibility and access
controls. - Archive and retention settings.

The owner must be able to configure the maximum number of photos per
session. Default value is 10. Do not permit a client-side setting to
override the server-enforced limit.

## 9. Storage and Hourly Organization

Use object storage as the primary photo storage system. Do not use
Google Drive as the application's primary backend storage or CDN.

Organize object keys using event and time information, for example:

`events/{event_id}/{yyyy}/{mm}/{dd}/{HH}/photo-{photo_id}.jpg`

The database remains the source of truth; object-storage
folders/prefixes are organizational conveniences, not the query engine.

Store both: - `captured_at`: when the photo was taken, if reliable
metadata is available. - `uploaded_at`: when the server accepted the
upload.

Group photos by **capture time in the event's configured timezone** when
reliable. If capture time is unavailable or untrusted, use upload time
and mark the time source accordingly. A photo taken at 10:15 and
uploaded at 10:30 should appear in the 10:00--10:59 group when capture
time is reliable.

Support configurable event timezones, including `Asia/Jakarta`,
`Asia/Makassar`, and `Asia/Jayapura`.

Google Drive may be considered later as an optional export destination
only after reviewing applicable Google API policies and authorization
requirements. The core product must work without Google Drive.

## 10. Suggested Data Model

Create migrations, models, relationships, indexes, policies, and tests
for at least:

-   `users`
-   `tenants`
-   `subscriptions`
-   `events`
-   `event_members`
-   `event_settings`
-   `qr_codes`
-   `guest_sessions`
-   `templates`
-   `template_assets`
-   `photos`
-   `photo_uploads`
-   `photo_moderations`
-   `storage_objects`
-   `download_logs`
-   `audit_logs`

Important `guest_sessions` fields: - `id` - `event_id` - `guest_name` -
`session_token_hash` or another secure token representation -
`photo_limit` (default 10) - `photo_count` - `status` (`active`,
`exhausted`, `expired`, `revoked`) - `started_at` - `last_activity_at` -
`expires_at`

Important `photos` fields: - `id` - `event_id` - `guest_session_id` -
`guest_name` - `captured_at` - `uploaded_at` - `timezone` -
`time_source` - `template_id` - `storage_object_id` -
`thumbnail_object_id` - `status`

Add indexes for common access patterns, especially: -
`(event_id, captured_at)` - `(event_id, guest_name)` -
`(guest_session_id, uploaded_at)` - `(event_id, status)`

Use database transactions and appropriate row locking or atomic update
strategies when reserving/finalizing quota. Ensure simultaneous requests
cannot exceed `photo_limit`.

## 11. Upload Processing Pipeline

1.  Validate event and guest session.
2.  Validate the session is active and has remaining quota.
3.  Validate file type, size, and content.
4.  Reserve quota safely if the upload flow requires a reservation.
5.  Upload to object storage.
6.  Verify object existence and expected metadata.
7.  Generate thumbnail and framed derivative if required.
8.  Persist photo metadata and mark the photo accepted.
9.  Commit the quota increment exactly once.
10. Publish the photo to the gallery according to moderation settings.
11. Broadcast gallery updates if realtime mode is enabled.

Define rollback and cleanup behavior for failed uploads or processing
jobs. Prevent orphaned storage objects and quota leaks. Ensure retries
are idempotent.

## 12. Privacy, Security, and Abuse Prevention

-   Explain to guests who can view submitted photos.
-   Obtain appropriate consent before uploading.
-   Provide owner-controlled public/private gallery settings.
-   Use signed, expiring URLs for private photo access.
-   Enforce tenant and event authorization on every relevant endpoint.
-   Apply rate limits to session creation and uploads.
-   Validate uploads server-side; never trust file extensions.
-   Protect against oversized files, malicious files, and abusive
    traffic.
-   Avoid exposing private guest information in public gallery
    responses.
-   Provide moderation, takedown, retention, and deletion workflows.
-   Use privacy-conscious session continuity; do not depend on invasive
    device fingerprinting.
-   Log administrative actions without unnecessarily collecting personal
    data.

## 13. SaaS Plans and Monetization

Design the product to support: - Starter: one event, QR guest upload,
basic gallery, standard frames. - Premium: expanded storage, custom
branding, timeline filters, album export. - Business: multiple events,
staff accounts, custom domain. - Enterprise: white-label, API, advanced
permissions, custom retention and storage options.

Plan limits should be configurable and enforced server-side. Consider
storage add-ons, extended retention, premium templates, custom design
services, and white-label licensing.

## 14. Suggested Application Structure

Organize code by clear responsibilities.

Backend examples: - `app/Models` - `app/Services` --- EventService,
GuestSessionService, PhotoService, UploadService, TemplateService,
StorageService, QrCodeService - `app/Jobs` --- ProcessUploadedPhoto,
GenerateThumbnail, ExportEventAlbum - `app/Policies` -
`app/Http/Controllers` - `app/Http/Requests`

Frontend examples: - `resources/js/Components` -
`resources/js/Layouts` - `resources/js/Pages/Guest` -
`resources/js/Pages/Owner` - `resources/js/Pages/Admin` -
`resources/js/Pages/Events` - `resources/js/Pages/Gallery` -
`resources/js/Pages/Templates` - `resources/js/Composables` -
`resources/js/Services`

Keep controllers thin, business rules in services/actions, and
authorization in policies. Use form requests for validation.

## 15. Implementation Roadmap

Build incrementally, with working software and tests at every stage.

### Phase 1 --- Foundation

-   Create Laravel application and configure Vue 3, Inertia, Tailwind,
    PostgreSQL, Redis.
-   Implement authentication and tenant-aware authorization.
-   Add initial migrations, factories, and seeders.

### Phase 2 --- Event Management

-   Event CRUD, branding, settings, timezone, public slug, and QR
    generation.
-   Event access and lifecycle states.

### Phase 3 --- Guest Session and Upload

-   Guest landing page and mandatory name form.
-   Session creation and secure resume behavior.
-   Default 10-photo quota and visible remaining count.
-   Camera capture and gallery upload.
-   Backend quota enforcement, atomic concurrency handling, idempotency,
    and tests.

### Phase 4 --- Twibbon Studio

-   Template and transparent PNG asset management.
-   Guest preview and image composition.
-   Template publication and event-level configuration.

### Phase 5 --- Cloud Storage and Processing

-   S3-compatible storage integration.
-   Secure upload flow, processing queue, thumbnails, metadata, and
    failure cleanup.
-   Hourly organization using event timezone.

### Phase 6 --- Gallery

-   Live or refreshable gallery.
-   Search by guest name and session.
-   Date/hour filters, moderation, previews, and downloads.

### Phase 7 --- Owner Dashboard

-   Session and quota monitoring.
-   ZIP album export, analytics, staff permissions, and privacy
    settings.

### Phase 8 --- SaaS Platform

-   Plans, subscriptions, billing integration, tenant management, and
    plan enforcement.

### Phase 9 --- Production Readiness

-   Security review, load tests, monitoring, backups, retention
    lifecycle, deployment automation, and operational documentation.

## 16. Required Acceptance Tests

Do not consider the guest upload feature complete until these cases
pass:

1.  Guest cannot reach camera/upload controls without entering a name.
2.  A new guest session receives a default limit of 10.
3.  After 7 successful uploads, the UI reports 7 used and 3 remaining.
4.  The 11th accepted upload is impossible in the same session.
5.  Failed or rejected uploads do not consume quota.
6.  Re-scanning the same event QR in the same browser resumes the
    existing session and remaining quota.
7.  Refreshing the page does not reset the quota.
8.  Two guests with the same name remain separate sessions.
9.  Concurrent upload requests cannot cause the session to exceed its
    limit.
10. Retried upload requests do not create duplicate photos or
    double-count quota.
11. Expired or revoked sessions cannot upload.
12. Event owners can search photos by guest name and distinguish
    separate sessions with identical names.
13. Photos are grouped by the configured event timezone and reliable
    capture time.
14. Guests cannot access another event's private photos or session data.
15. Owner-configured limits are enforced by the backend.

## 17. Development Instructions for the Coding Agent

-   Start by inspecting the repository and reporting its current state
    before changing files.
-   Present the proposed implementation plan and file changes for each
    phase.
-   Implement one phase at a time; do not generate the entire
    application in one uncontrolled step.
-   Before coding, confirm the selected versions and environment
    compatibility.
-   Use migrations and seeders rather than manual database changes.
-   Write automated tests for business rules, authorization, quota
    enforcement, concurrency, and upload retries.
-   Do not leave mock functionality in a feature presented as complete.
-   Use realistic loading, empty, error, success, and quota-exhausted
    states.
-   Keep the interface polished, modern, responsive, accessible, and
    mobile-first.
-   Document environment variables, storage setup, queue workers,
    deployment, and operational commands.
-   Never weaken the required 10-photo-per-session default, mandatory
    guest name, or QR re-scan resume behavior without an explicit
    product decision.

## 18. Guest Gallery --- Public Access, Downloads, and Live Updates

Implement a guest-facing event gallery as a core feature. The gallery is
separate from the guest's upload quota: **viewing and downloading
published photos must not consume any of the guest's 10-photo upload
allowance.**

### Required default event settings

Use these defaults for every newly created event:

-   `gallery_visibility`: `public`
-   `guest_download_enabled`: `true`
-   `live_gallery_enabled`: `true`

Interpret `public` as accessible to anyone who has the event's QR code
or event URL. Do not expose the gallery through an unrestricted global
directory or search engine index by default. The event owner must be
able to change the visibility setting.

### Guest gallery behavior

-   Provide a prominent **View Gallery** entry point on the event
    landing page.
-   Guests can view all photos for that event that are
    approved/published, including photos uploaded by other guests.
-   Guests do not need to create an upload session merely to browse the
    gallery. If the event requires a name before upload, that
    requirement must not block read-only gallery access.
-   Guests may download published photos because
    `guest_download_enabled` defaults to `true`.
-   Download access can be disabled by the event owner at any time.
-   Do not display pending, rejected, deleted, or still-processing
    photos.
-   Display uploader name and capture time where available, subject to
    event privacy settings.
-   Provide pagination or infinite scrolling, responsive photo grids,
    optimized thumbnails, and a fullscreen/lightbox view.
-   Support search by uploader name and filtering by date/time where
    enabled.
-   Use event-scoped authorization and ensure guests can never retrieve
    photos belonging to another event.

### Live Gallery behavior

-   When `live_gallery_enabled` is true, newly approved/published photos
    should appear in the guest gallery automatically without requiring a
    manual page refresh.
-   Use Laravel Reverb, WebSockets, or another suitable realtime
    mechanism.
-   Broadcast only the minimum necessary event/photo metadata. Do not
    broadcast private storage URLs or guest session tokens.
-   Use short-lived signed URLs or an authorized image-delivery endpoint
    for protected assets.
-   Provide a graceful polling or refresh fallback if realtime
    connectivity is unavailable.
-   Respect moderation: a photo must not appear in the public gallery
    until it has reached the configured published/approved state.

### Owner controls

In event settings, provide controls for: - Gallery visibility: `public`,
`pin_protected`, or `private_owner_staff_only`. - Guest photo downloads:
enabled/disabled. - Live Gallery: enabled/disabled. - Guest name and
capture-time attribution visibility. - Moderation mode and whether
uploads appear immediately or only after approval.

The defaults above are product defaults, not immutable restrictions.
Event owners may change them, subject to subscription-plan limits where
applicable.

### Suggested event settings fields

Add or confirm these fields in `event_settings` (or an equivalent
normalized settings model): - `gallery_visibility` (default `public`) -
`guest_download_enabled` (default `true`) - `live_gallery_enabled`
(default `true`) - `show_guest_name` (default `true`) -
`show_capture_time` (default `true`) - `moderation_mode` (document the
selected default and supported values)

### Additional acceptance tests

1.  A newly created event defaults to a public event-link/QR-accessible
    gallery.
2.  Guest downloads are enabled by default for published photos.
3.  Live Gallery is enabled by default for newly created events.
4.  A guest can browse the gallery without creating an upload session.
5.  Browsing or downloading photos does not change the guest's upload
    quota.
6.  A guest can see published photos uploaded by other guests in the
    same event.
7.  A guest cannot see photos from another event by changing a URL or
    request parameter.
8.  Pending, rejected, deleted, and processing photos are not visible in
    the guest gallery.
9.  Disabling downloads prevents guest download actions and direct
    unauthorized download requests.
10. Disabling Live Gallery stops realtime delivery while leaving
    ordinary gallery browsing functional.
11. With Live Gallery enabled, a newly published photo appears without a
    manual page refresh.
12. If realtime connectivity fails, the gallery remains usable through
    its fallback behavior.
13. Event owners can change gallery visibility, download permission, and
    Live Gallery settings.

## 19. Deployment Target and Capacity Planning

### Initial VPS environment

The initial production/development deployment target is the user's
existing VPS:

-   Provider: Sumopod
-   Region: Singapore
-   Operating system: Ubuntu 24.04
-   CPU: 2 vCPU
-   RAM: 4 GB
-   Disk: 60 GB SSD
-   Monthly bandwidth allowance: approximately 1,536 GB (1.5 TB)
-   Current plan cost reference: approximately IDR 90,000/month

Treat these as the initial deployment constraints, not as proof of a
guaranteed user capacity. Confirm actual available disk, CPU
model/limits, network throughput, bandwidth accounting, and
virtualization limits from the provider and from runtime monitoring
before production launch.

### Expected product usage

Design the application for **500--1,000 total guests per event** as an
initial product target. This means total event attendees, not a
guarantee that 500--1,000 users will be active simultaneously.

Do not claim or assume that the initial VPS can support 500--1,000
concurrent users. Concurrent capacity must be established through
repeatable load and soak tests using realistic traffic patterns.

### Resource allocation principles

The VPS should primarily run: - Laravel application and API. -
PostgreSQL database. - Redis cache and queue broker. - Laravel queue
worker(s). - Laravel Reverb or equivalent realtime service, subject to
measured connection capacity. - Web server and TLS termination, unless
delegated to a managed edge service.

Keep the deployment lightweight. Build frontend assets during CI/build
time rather than consuming production resources unnecessarily. Use
process supervision, health checks, log rotation, database connection
limits, queue concurrency limits, and memory-aware worker settings.

Do not run unrestricted image processing or large ZIP exports
synchronously inside web requests. Process them through bounded
background jobs. Configure worker timeouts, memory limits, retry/backoff
policies, and failed-job handling.

### Storage and bandwidth architecture

**Do not store the event photo library on the VPS SSD.** Use an external
S3-compatible object storage service as the primary location for: -
Original uploaded photos. - Thumbnails and optimized display
derivatives. - Twibbon/frame-composited outputs. - ZIP exports or
temporary downloadable archives where appropriate.

The VPS disk should be reserved for the operating system, application
code, database files, Redis persistence if enabled, logs, temporary
upload chunks, and short-lived processing files. Enforce cleanup
policies for temporary files and monitor disk usage.

Use direct browser-to-object-storage uploads with short-lived signed
URLs where feasible. The application server must authorize each upload,
enforce the guest session's quota, validate upload completion, verify
object metadata, and commit the photo record and quota count safely. Do
not allow clients to write arbitrary object keys or bypass event/session
authorization.

Serve gallery thumbnails and photo assets through an appropriate
object-storage delivery endpoint or CDN. Avoid routing every image byte
through Laravel. Configure cache headers and signed access for private
assets. Public event galleries may use cacheable published assets, while
private event assets must remain protected.

The stated 1.5 TB monthly bandwidth allowance must be validated against
the provider's actual policy and whether inbound/outbound traffic is
counted. Do not assume CDN or object-storage traffic is included in the
VPS bandwidth quota.

### Scaling and separation strategy

Start with the single VPS only if monitoring and load tests show
sufficient headroom. Keep application components separable so the
deployment can evolve without major code changes.

Potential scale-out stages: 1. **Initial:** one VPS for Laravel,
PostgreSQL, Redis, queue worker, and Reverb; external object storage for
all photos. 2. **First separation:** move PostgreSQL to a
managed/separate database or move queue/image-processing workers to a
separate worker VPS when CPU, RAM, I/O, or connection pressure warrants
it. 3. **Realtime separation:** move Reverb to a dedicated
service/server or adopt a managed realtime provider if concurrent
WebSocket connections or message volume overload the application VPS. 4.
**Application scaling:** add a second application instance behind a load
balancer when measured request throughput or availability requirements
justify it. Ensure sessions, cache, queues, and uploaded assets are
shared through suitable external services. 5. **Larger scale:** use
managed database, multiple workers, object storage, CDN, centralized
logs/metrics, and automated deployment.

Do not add infrastructure prematurely. Make each separation decision
based on measurements and load-test results.

### Load-testing and release gates

Before accepting a large live event, test realistic scenarios in a
staging environment. Progressively test: - 50 concurrent active users. -
100 concurrent active users. - 300 concurrent active users. - 500
concurrent active users. - 1,000 concurrent active users only if the
product intends to support that concurrency and the infrastructure has
been provisioned for the test.

Test a realistic mix of: - Event landing-page visits. - Gallery browsing
and thumbnail delivery. - Guest session creation/resumption. - Photo
uploads to object storage. - Concurrent quota checks and upload
finalization. - Live Gallery WebSocket connections and broadcasts. -
Search/filter requests. - Owner moderation and ZIP export jobs.

Measure p50/p95/p99 response times, HTTP error rates, upload
success/failure, CPU, RAM, swap, disk I/O, database connections/slow
queries, Redis memory, queue depth and wait time, WebSocket connection
count, network throughput, and object-storage latency.

Define release thresholds before testing. At minimum: - No cross-event
data leakage. - No guest session can exceed its configured photo quota
under concurrent uploads. - No duplicate photo records or double quota
increments from retries. - No unbounded queue growth. - No sustained
memory exhaustion, swapping, or disk saturation. - Gallery browsing
remains responsive while uploads and image-processing jobs are active. -
Recovery behavior is verified after worker, WebSocket, or storage
interruptions.

The test results, not the VPS specification alone, determine the
supported concurrency claim. Document the tested environment, test
profile, bottlenecks, and maximum safe operating range.

### Operational monitoring

Provide a deployment runbook and monitoring for: - CPU and RAM
utilization. - Disk capacity and I/O. - Network and bandwidth
consumption. - PostgreSQL health, connections, and slow queries. - Redis
memory and queue depth. - Queue worker health and failed jobs. -
Reverb/WebSocket connections and errors. - Object-storage upload
failures and latency. - Application exceptions and HTTP error rates.

Configure alerts for low disk space, high memory/CPU, growing queue
backlog, repeated upload failures, database connection saturation, and
unusual bandwidth usage.

### Capacity acceptance criteria

-   The product supports an event with 500--1,000 total attendees as a
    design target, subject to measured traffic patterns.
-   Documentation clearly distinguishes total attendees from concurrent
    active users.
-   No marketing or technical documentation claims 500--1,000 concurrent
    users on the initial 2 vCPU / 4 GB VPS unless validated by load
    testing.
-   Photo originals and gallery derivatives are stored outside the VPS
    disk.
-   Photo upload traffic and gallery image delivery do not unnecessarily
    pass through the Laravel application server.
-   The application can move database, workers, realtime service, and
    application instances to separate infrastructure through documented
    configuration.
