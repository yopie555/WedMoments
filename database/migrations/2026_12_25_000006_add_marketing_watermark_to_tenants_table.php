<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('watermark_disk', 32)->nullable()->after('settings');
            $table->string('watermark_path', 512)->nullable()->after('watermark_disk');
            $table->string('watermark_mime', 64)->nullable()->after('watermark_path');
            $table->json('watermark_settings')->nullable()->after('watermark_mime');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'watermark_disk',
                'watermark_path',
                'watermark_mime',
                'watermark_settings',
            ]);
        });
    }
};
