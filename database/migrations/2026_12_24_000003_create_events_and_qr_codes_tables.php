<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('slug', 140)->unique();
            $table->string('subtitle', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('venue_name', 160)->nullable();
            $table->date('event_date')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->string('status', 32)->default('draft')->index();
            $table->json('branding')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'event_date']);
        });

        Schema::create('event_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 32)->default('event_staff');
            $table->json('permissions')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'user_id']);
        });

        Schema::create('event_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained('events')->cascadeOnDelete();
            $table->unsignedInteger('photo_limit_per_session')->default(10);
            $table->unsignedInteger('session_expiry_minutes')->default(1440);
            $table->string('gallery_visibility', 40)->default('public');
            $table->boolean('guest_download_enabled')->default(true);
            $table->boolean('live_gallery_enabled')->default(true);
            $table->boolean('show_guest_name')->default(true);
            $table->boolean('show_capture_time')->default(true);
            $table->string('moderation_mode', 32)->default('auto_publish');
            $table->boolean('require_frame')->default(false);
            $table->boolean('require_consent')->default(true);
            $table->text('consent_text')->nullable();
            $table->string('access_pin_hash')->nullable();
            $table->unsignedInteger('retention_days')->nullable();
            $table->timestamps();
        });

        Schema::create('qr_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->string('label', 100)->default('Primary Event QR');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('scan_count')->default(0);
            $table->timestamp('last_scanned_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_codes');
        Schema::dropIfExists('event_settings');
        Schema::dropIfExists('event_members');
        Schema::dropIfExists('events');
    }
};
