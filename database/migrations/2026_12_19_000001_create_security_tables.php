<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_logs', function (Blueprint $t) {
            $t->id();
            $t->string('event', 48)->index();
            $t->string('severity', 12)->index();
            $t->ipAddress('ip')->nullable()->index();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->unsignedBigInteger('parcel_id')->nullable();
            $t->unsignedBigInteger('locker_id')->nullable();
            $t->string('reason', 64)->nullable();
            $t->timestamp('created_at')->index();
        });
        Schema::create('security_blocks', function (Blueprint $t) {
            $t->id();
            $t->ipAddress('ip');
            $t->string('scope', 12);
            $t->timestamp('expires_at')->index();
            $t->unique(['ip', 'scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_blocks');
        Schema::dropIfExists('security_logs');
    }
};
