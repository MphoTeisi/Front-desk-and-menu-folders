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
        Schema::create('frontdesk_phone_call_logs', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone',20);
            $table->date('date');
            $table->text('description')->nullable();
            $table->date('next_follow_up_date')->nullable();
            $table->string('call_duration', 50)->nullable();
            $table->text('note')->nullable();
            $table->enum('call_type', ['Incoming', 'Outgoing'])->default('Incoming');
            $table->timestamps();

            // Indexes for better performance
            $table->index('phone');
            $table->index('date');
            $table->index('call_type');
            $table->index('next_follow_up_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('frontdesk_phone_call_logs');
    }
};