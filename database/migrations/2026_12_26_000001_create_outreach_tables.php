<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 20);
            $table->string('country', 2);
            $table->string('city')->nullable();
            $table->string('channel', 20)->index();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('handle')->nullable();
            $table->string('website', 500)->nullable();
            $table->text('problem');
            $table->string('evidence_url', 500);
            $table->json('checks')->nullable();
            $table->boolean('confirmed')->default(false);
            $table->string('subject')->nullable();
            $table->text('message');
            $table->string('status', 20)->default('new')->index();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
            $table->index('created_at');
        });

        // One row per way of reaching a lead. The unique key is what makes
        // "nobody is contacted twice" hold even if two runs overlap.
        Schema::create('lead_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('key')->unique();
        });

        // Deliberately not tied to a lead: an opt-out outlives the lead row.
        Schema::create('suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('outreach_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('paused')->default(false);
            $table->unsignedSmallInteger('dm_daily_cap')->default(10);
            $table->unsignedSmallInteger('email_daily_cap')->default(5);
            $table->boolean('auto_send')->default(false);
            $table->json('targets')->nullable();
            $table->json('places')->nullable();
            $table->string('sender_name')->nullable();
            $table->string('portfolio_url')->nullable();
            $table->string('reply_email')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('postal_address')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('stale_alerted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_keys');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('suppressions');
        Schema::dropIfExists('outreach_settings');
    }
};
