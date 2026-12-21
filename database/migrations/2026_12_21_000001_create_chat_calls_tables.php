<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Voice / video calls in Messages (App\Models\Chat\Call). A call belongs to
     * a two-person conversation; chat_call_signals holds what the two browsers
     * tell each other to connect, only while the call is on.
     */
    public function up(): void
    {
        if (!Schema::hasTable('chat_calls')) {
            Schema::create('chat_calls', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('conversation_id')->index();
                $table->unsignedBigInteger('caller_id');
                $table->unsignedBigInteger('callee_id');
                $table->string('kind', 10);                      // audio | video
                $table->string('status', 12)->default('ringing'); // ringing | active | ended | declined | missed | cancelled | busy
                $table->timestamp('rang_at')->nullable();         // the other person's panel has shown it
                $table->timestamp('answered_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamp('caller_seen_at')->nullable();
                $table->timestamp('callee_seen_at')->nullable();
                $table->timestamps();
                $table->index(['callee_id', 'status']);
                $table->index(['caller_id', 'status']);
            });
        }

        if (!Schema::hasTable('chat_call_signals')) {
            Schema::create('chat_call_signals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('call_id');
                $table->unsignedBigInteger('sender_id');
                $table->string('type', 20);
                $table->mediumText('payload')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['call_id', 'id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_call_signals');
        Schema::dropIfExists('chat_calls');
    }
};
