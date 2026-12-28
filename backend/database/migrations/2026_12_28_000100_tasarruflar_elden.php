<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Güne evdeki altından / dövizden verme: `elden` satırda para bütçeden çıkmaz (`tutar_tl` 0); miktar `hesap_id`
     * hesabından `islem_id` çıkışıyla (`islemler.bag_turu = gun`) düşer.
     */
    public function up(): void
    {
        Schema::table('tasarruflar', function (Blueprint $table) {
            $table->boolean('elden')->default(false)->after('gun_id');
        });
    }

    public function down(): void
    {
        Schema::table('tasarruflar', function (Blueprint $table) {
            $table->dropColumn('elden');
        });
    }
};
