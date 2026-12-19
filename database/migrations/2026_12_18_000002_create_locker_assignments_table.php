<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locker_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('locker_id')->constrained('lockers')->restrictOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 24)->default('active')->index();
            $table->unsignedBigInteger('active_locker_id')->nullable()->unique();
            $table->unsignedBigInteger('active_parcel_id')->nullable()->unique();
            $table->timestamp('assigned_at');
            $table->timestamp('released_at')->nullable();
            $table->string('release_reason', 32)->nullable();
            $table->timestamps();

            $table->index(['locker_id', 'status']);
            $table->index(['parcel_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locker_assignments');
    }
};
