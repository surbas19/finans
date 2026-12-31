<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Hisse ve fonların birimi "pay" yerine "lot" yazılır (kullanıcı kararı); miktarlar değişmez. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('varliklar')->where('birim', 'pay')->update(['birim' => 'lot']);
    }

    public function down(): void
    {
        DB::table('varliklar')->where('birim', 'lot')->update(['birim' => 'pay']);
    }
};
