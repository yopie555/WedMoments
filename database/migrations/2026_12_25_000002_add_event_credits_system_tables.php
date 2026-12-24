<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedInteger('event_credits')->default(0)->after('default_timezone');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('credit_consumed_at')->nullable()->after('status');
        });

        Schema::table('partner_invitations', function (Blueprint $table) {
            $table->unsignedInteger('initial_event_credits')->default(0)->after('plan_code');
        });

        Schema::create('event_credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('delta');
            $table->unsignedInteger('balance_after');
            $table->string('type', 32);
            $table->unsignedBigInteger('amount_idr')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_credit_transactions');

        Schema::table('partner_invitations', function (Blueprint $table) {
            $table->dropColumn('initial_event_credits');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('credit_consumed_at');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('event_credits');
        });
    }
};
