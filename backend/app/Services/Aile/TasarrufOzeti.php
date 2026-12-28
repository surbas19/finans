<?php

namespace App\Services\Aile;

use App\Models\Tasarruf;
use App\Services\Portfoy\IslemOzeti;

/**
 * Tasarruf kaleminin "o gün → bugün" özeti (Bütçe Özet ve Tasarruf sekmesinde dokununca açılan kart).
 *
 * Hesaba eklenen alımda karşılaştırma bağlı portföy alışından (`IslemOzeti`: miktar × birim + komisyon), başkasına
 * verilen alımda (işlemsiz) tasarrufun kendi tutarı ve miktarından yapılır; bugün = miktar × güncel TL fiyatı.
 */
class TasarrufOzeti
{
    public function __construct(private IslemOzeti $islemOzeti) {}

    /**
     * @return array<string, mixed>
     */
    public function hesapla(Tasarruf $tasarruf): array
    {
        $tasarruf->loadMissing(['hesap', 'islem.varlik.fiyat', 'islem.hesap', 'varlik.fiyat', 'gun']);
        $islem = $tasarruf->islem;
        // Evdekinden verilende bütçeden ayrılan para yoktur: işlem özeti güne verilen çıkışı karşılaştırmaz
        $karsilastirma = $islem !== null
            ? collect($this->islemOzeti->hesapla($islem))->except(['islem', 'gerceklesen'])->all()
            : $this->islemOzeti->karsilastir(
                $tasarruf->varlik,
                $tasarruf->miktar !== null ? (float) $tasarruf->miktar : null,
                (float) $tasarruf->tutar_tl,
            );

        return [
            'tasarruf' => $tasarruf->ozet(),
            ...$karsilastirma,
        ];
    }
}
