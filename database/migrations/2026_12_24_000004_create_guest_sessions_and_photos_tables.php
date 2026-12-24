<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('guest_name', 120);
            $table->string('guest_name_normalized', 120);
            $table->string('session_token_hash', 64)->unique();
            $table->string('device_hint_hash', 64)->nullable();
            $table->unsignedInteger('photo_limit')->default(10);
            $table->unsignedInteger('photo_count')->default(0);
            $table->string('status', 32)->default('active');
            $table->timestamp('consent_accepted_at')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['event_id', 'status']);
            $table->index(['event_id', 'guest_name_normalized']);
        });

        Schema::create('storage_objects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('object_key', 512)->unique();
            $table->string('mime_type', 128);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('checksum_sha256', 64)->nullable();
            $table->string('visibility', 32)->default('private');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'disk']);
        });

        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('guest_session_id')->constrained('guest_sessions')->cascadeOnDelete();
            $table->string('guest_name', 120);
            $table->string('guest_name_normalized', 120);
            $table->unsignedBigInteger('template_id')->nullable()->index();
            $table->foreignId('storage_object_id')->nullable()->constrained('storage_objects')->nullOnDelete();
            $table->foreignId('framed_object_id')->nullable()->constrained('storage_objects')->nullOnDelete();
            $table->foreignId('thumbnail_object_id')->nullable()->constrained('storage_objects')->nullOnDelete();
            $table->timestamp('captured_at');
            $table->timestamp('uploaded_at');
            $table->string('timezone', 64);
            $table->string('event_hour_bucket', 16);
            $table->string('time_source', 24)->default('upload');
            $table->string('status', 32)->default('pending');
            $table->string('caption', 280)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['event_id', 'captured_at']);
            $table->index(['event_id', 'guest_name']);
            $table->index(['event_id', 'guest_name_normalized']);
            $table->index(['guest_session_id', 'uploaded_at']);
            $table->index(['event_id', 'status']);
            $table->index(['event_id', 'event_hour_bucket']);
        });

        Schema::create('photo_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('guest_session_id')->constrained('guest_sessions')->cascadeOnDelete();
            $table->string('idempotency_key', 128);
            $table->string('status', 32)->default('pending');
            $table->string('error_code', 64)->nullable();
            $table->string('error_message', 255)->nullable();
            $table->string('original_filename', 255)->nullable();
            $table->string('mime_type', 128)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->foreignId('photo_id')->nullable()->constrained('photos')->nullOnDelete();
            $table->timestamps();

            $table->unique(['guest_session_id', 'idempotency_key']);
            $table->index(['event_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_uploads');
        Schema::dropIfExists('photos');
        Schema::dropIfExists('storage_objects');
        Schema::dropIfExists('guest_sessions');
    }
};
