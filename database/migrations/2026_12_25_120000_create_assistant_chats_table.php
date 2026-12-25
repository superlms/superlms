<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Super Admin's Ask AI chats (App\Models\AssistantChat): kept per login, so
 * a chat is still there on the next page, in a tab, and later in History.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assistant_chats')) {
            return;
        }

        Schema::create('assistant_chats', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('title', 120);
            $table->longText('messages');
            $table->boolean('is_open')->default(true);     // has a tab
            $table->timestamp('answering_at')->nullable(); // its last question is being answered since
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_chats');
    }
};
