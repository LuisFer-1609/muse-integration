<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('messenger_processed_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('message_id')->unique();
            $table->string('sender_id')->index();
            $table->string('recipient_id')->nullable();
            $table->string('status', 40)->default('processing')->index();
            $table->uuid('report_id')->nullable()->index();
            $table->timestamp('event_timestamp')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messenger_processed_messages');
    }
};
