<?php

namespace App\Services\Portfoy;

use App\Enums\IslemTuru;
use App\Models\Islem;

/**
 * Bir hesaptaki bir varlığın durumu, işlemler tarih sırasıyla uygulanarak bulunur (ağırlıklı ortalama maliyet).
 *
 * Maliyeti bilinen ve bilinmeyen miktar ayrı tutulur: bilinmeyen sıfır maliyet sayılmaz. Satış iki kısımdan
 * oranla düşer; bilinmeyen kısmın kârı / zararı hesaplanamaz (gerceklesenEksik). Tutarlar TL, komisyon dahil.
 * Temettü ayrı tutulur (`temettu`); bedelsiz adedi artırır, maliyeti değiştirmez.
 */
final class Pozisyon
{
    public const EPS = 1e-9;

    public float $miktarBilinen = 0.0;

    public float $maliyetBilinen = 0.0;

    public float $miktarBilinmeyen = 0.0;

    public float $gerceklesen = 0.0;

    public bool $gerceklesenEksik = false;

    public bool $satisVar = false;

    /** Alınan net temettü toplamı (TL) */
    public float $temettu = 0.0;

    public function __construct(public readonly int $hesapId, public readonly int $varlikId) {}

    public function miktar(): float
    {
        return $this->miktarBilinen + $this->miktarBilinmeyen;
    }

    /**
     * @throws YetersizMiktar
     */
    public function uygula(Islem $islem): void
    {
        $miktar = (float) $islem->miktar;
        $komisyon = (float) $islem->komisyon;

        // Bireysel emeklilik: o tarihteki toplam tutar öncekinin yerine geçer. Birim fiyat maliyet / tutar oranıdır
        // (kâr yüzdesinden); boşsa maliyet bilinmiyor.
        if ($islem->tur === IslemTuru::Deger) {
            $bilinen = $islem->birim_fiyat !== null;
            $this->miktarBilinen = $bilinen ? $miktar : 0.0;
            $this->maliyetBilinen = $bilinen ? $miktar * (float) $islem->birim_fiyat : 0.0;
            $this->miktarBilinmeyen = $bilinen ? 0.0 : $miktar;

            return;
        }

        // Temettü ve bedelsiz yalnızca elde hisse varken olur. Temettü adedi / maliyeti değiştirmez; bedelsiz adedi
        // oranla artırır (maliyeti bilinen ve bilinmeyen kısım aynı oranla), toplam maliyet aynı kalır.
        if ($islem->tur->hisseOlayi()) {
            if ($this->miktar() <= self::EPS) {
                throw new YetersizMiktar($islem, 0.0);
            }
            if ($islem->tur === IslemTuru::Temettu) {
                $this->temettu += $miktar;
            } else {
                $carpan = 1 + $miktar / 100;
                $this->miktarBilinen *= $carpan;
                $this->miktarBilinmeyen *= $carpan;
            }

            return;
        }

        if ($islem->tur !== IslemTuru::Satis) {
            if ($islem->birim_fiyat !== null) {
                $this->miktarBilinen += $miktar;
                $this->maliyetBilinen += $miktar * (float) $islem->birim_fiyat + $komisyon;
            } else {
                $this->miktarBilinmeyen += $miktar;
            }

            return;
        }

        $eldeki = $this->miktar();
        if ($miktar > $eldeki + self::EPS) {
            throw new YetersizMiktar($islem, $eldeki);
        }
        // Altın / döviz gününe verilen miktar satış değildir: maliyetiyle birlikte çıkar, gerçekleşen K/Z değişmez
        $guneVerildi = $islem->bag_turu === 'gun';
        $this->satisVar = $this->satisVar || ! $guneVerildi;
        $oran = $eldeki > 0 ? min(1.0, $miktar / $eldeki) : 0.0;
        $satilanBilinen = $this->miktarBilinen * $oran;
        $satilanBilinmeyen = $this->miktarBilinmeyen * $oran;
        $dusenMaliyet = $this->maliyetBilinen * $oran;

        if ($guneVerildi) {
            // Karşılığında para gelmedi
        } elseif ($islem->birim_fiyat !== null && $miktar > 0) {
            $gelir = $miktar * (float) $islem->birim_fiyat - $komisyon;
            $this->gerceklesen += $gelir * ($satilanBilinen / $miktar) - $dusenMaliyet;
            if ($satilanBilinmeyen > self::EPS) {
                $this->gerceklesenEksik = true;
            }
        } else {
            $this->gerceklesenEksik = true;
        }

        $this->miktarBilinen = self::sifirla($this->miktarBilinen - $satilanBilinen);
        $this->miktarBilinmeyen = self::sifirla($this->miktarBilinmeyen - $satilanBilinmeyen);
        $this->maliyetBilinen = $this->miktarBilinen > 0 ? max(0.0, $this->maliyetBilinen - $dusenMaliyet) : 0.0;
    }

    public function ortalamaMaliyet(): ?float
    {
        return $this->miktarBilinen > self::EPS ? $this->maliyetBilinen / $this->miktarBilinen : null;
    }

    private static function sifirla(float $deger): float
    {
        return abs($deger) < self::EPS ? 0.0 : $deger;
    }
}
