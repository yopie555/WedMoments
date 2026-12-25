<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('city', 120)->nullable()->index()->after('default_timezone');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('city', 120)->nullable()->index()->after('venue_name');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['city']);
            $table->dropColumn('city');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex(['city']);
            $table->dropColumn('city');
        });
    }
};
