<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('core_mobile_device_tokens')) {
            return;
        }

        Schema::create('core_mobile_device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('core_users')->cascadeOnDelete();
            $table->string('token', 512);
            $table->enum('platform', ['android', 'ios', 'web'])->default('android');
            $table->enum('app_type', ['mahasiswa', 'staff'])->default('mahasiswa');
            $table->string('device_name', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'token'], 'core_mobile_device_tokens_user_token_unique');
            $table->index(['user_id', 'is_active'], 'core_mobile_device_tokens_user_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_mobile_device_tokens');
    }
};
