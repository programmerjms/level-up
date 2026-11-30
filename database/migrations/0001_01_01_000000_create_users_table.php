<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Learners who reach the mentor over WhatsApp. Admin accounts are separate
     * (added with the admin dashboard), so there is no email or password here.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 32)->unique(); // E.164 digits as sent by WhatsApp, never shown publicly
            $table->string('name')->nullable();
            $table->string('language', 8)->default('en');
            $table->string('area')->nullable();

            // Where the user is in the conversation (onboarding step, lesson, etc.)
            $table->string('state', 64)->default('new');
            $table->json('state_context')->nullable();

            $table->timestamp('consent_at')->nullable();
            $table->string('consent_version', 16)->nullable();
            $table->timestamp('age_confirmed_at')->nullable();

            $table->unsignedSmallInteger('level')->default(1);
            $table->unsignedInteger('xp')->default(0);
            $table->unsignedSmallInteger('streak_days')->default(0);

            $table->string('portfolio_slug', 32)->nullable()->unique();

            // last_inbound_at drives the WhatsApp 24-hour customer service window.
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('sessions');
    }
};
