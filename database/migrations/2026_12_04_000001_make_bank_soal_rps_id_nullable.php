<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siakad_bank_soal', function (Blueprint $table) {
            $table->foreignId('rps_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('siakad_bank_soal', function (Blueprint $table) {
            $table->foreignId('rps_id')->nullable(false)->change();
        });
    }
};
