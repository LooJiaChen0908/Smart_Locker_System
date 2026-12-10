<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registered_by')->constrained('users')->restrictOnDelete();
            $table->string('tracking_number', 100)->unique();
            $table->string('pickup_reference', 32)->unique();
            $table->string('recipient_name');
            $table->string('recipient_email');
            $table->string('recipient_phone', 32)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcels');
    }
};
