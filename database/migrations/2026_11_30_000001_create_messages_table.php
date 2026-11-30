<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3); // in | out
            $table->string('type', 16); // text | image | audio | template | unsupported
            $table->text('body')->nullable();
            $table->string('media_id')->nullable(); // provider media reference, resolved to a file later
            $table->string('media_url')->nullable();
            $table->string('template_name')->nullable();
            $table->json('template_params')->nullable();

            // WhatsApp's own message id: used to ignore repeated webhook deliveries
            // and to match delivery/read receipts to outbound messages.
            $table->string('provider_message_id')->nullable()->unique();
            $table->string('status', 16); // received | queued | sent | delivered | read | failed | blocked
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
