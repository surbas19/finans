<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Genel toplama dahil olmayan hesap (ör. okul adına tutulan): kapalıyken hesap kendi sayfasında tam çalışır,
     * genel yatırım toplamına, performansa, zekâta ve Defter'e girmez.
     */
    public function up(): void
    {
        Schema::table('hesaplar', function (Blueprint $table) {
            $table->boolean('toplama_dahil')->default(true)->after('not');
        });
    }

    public function down(): void
    {
        Schema::table('hesaplar', function (Blueprint $table) {
            $table->dropColumn('toplama_dahil');
        });
    }
};
