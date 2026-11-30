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
        Schema::create('meta_tracking_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_id')->unique();
            $table->string('event_name')->index();
            $table->string('action_source', 50)->default('website');
            $table->unsignedBigInteger('event_time');
            $table->text('event_source_url')->nullable();
            $table->json('user_data_keys')->nullable();
            $table->json('custom_data')->nullable();
            $table->nullableMorphs('trackable');
            $table->string('status', 30)->default('pending')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedSmallInteger('events_received')->nullable();
            $table->string('fbtrace_id')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('meta_tracking_events');
    }
};
