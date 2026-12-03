<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lms_translations', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 64)->unique();
            $table->string('source_lang', 8)->default('id');
            $table->string('target_lang', 8)->default('en');
            $table->string('mode', 20)->default('formal');
            $table->string('context', 30)->default('content');
            $table->longText('source_text')->nullable();
            $table->longText('translated_text');
            $table->string('provider', 30)->nullable();
            $table->unsignedInteger('char_count')->default(0);
            $table->foreignId('requested_by')->nullable()->constrained('core_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['target_lang', 'mode'], 'idx_lms_translations_lang_mode');
            $table->index(['context', 'target_lang'], 'idx_lms_translations_ctx_lang');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lms_translations');
    }
};
