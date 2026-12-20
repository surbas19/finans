<?php

namespace App\Services\Aile;

use App\Models\Tasarruf;
use App\Support\Kurus;

/**
 * Tasarrufun bugünkü değeri (Bütçe → Tasarruf: ay başlığı, kalem ve yıl kutusu). Kalem hesabı kaleme dokununca açılan
 * özetle aynıdır (`TasarrufOzeti` → `IslemOzeti::karsilastir`).
 *
 * - Karşılaştırılan kalem (altın, döviz, hisse…): ayrılan = o gün tutarı, bugün = miktar × güncel TL fiyatı.
 * - Sabit fiyatlı (nakit, BES) ya da varlığı olmayan kalem: bugün = tutar, fark yok ("sabit").
 * - Birim fiyatı ya da güncel fiyatı bilinmeyen kalem sıfır sayılmaz: toplamlara girmez, `eksik` sayılır.
 * Toplamlar kuruşla yapılır; yalnız gösterimdir, Bütçe toplamlarını değiştirmez.
 */
class TasarrufDegeri
{
    public function __construct(private TasarrufOzeti $ozet) {}

    /**
     * @return array{ayrilan: int|null, bugun: int|null, durum: string}
     */
    public function kalem(Tasarruf $tasarruf): array
    {
        $k = $this->ozet->hesapla($tasarruf);
        if (! $k['karsilastirilir']) {
            $tutar = Kurus::kurus($tasarruf->tutar_tl);

            return ['ayrilan' => $tutar, 'bugun' => $tutar, 'durum' => 'sabit'];
        }
        if ($k['o_gun'] === null || $k['bugun'] === null) {
            return ['ayrilan' => null, 'bugun' => null, 'durum' => 'bilinmiyor'];
        }
        $ayrilan = self::kurus($k['o_gun']);
        $bugun = self::kurus($k['bugun']);

        return ['ayrilan' => $ayrilan, 'bugun' => $bugun, 'durum' => self::durum($bugun - $ayrilan)];
    }

    /**
     * Kalemin ön yüze giden değeri (TL).
     *
     * @param  array{ayrilan: int|null, bugun: int|null, durum: string}  $d
     * @return array{bugun: float|int|null, fark: float|int|null, fark_yuzde: float|null, durum: string}
     */
    public static function kalemCiktisi(array $d): array
    {
        $fark = $d['durum'] === 'sabit' || $d['bugun'] === null ? null : $d['bugun'] - $d['ayrilan'];

        return [
            'bugun' => $d['bugun'] === null ? null : Kurus::tl($d['bugun']),
            'fark' => $fark === null ? null : Kurus::tl($fark),
            'fark_yuzde' => $fark !== null && $d['ayrilan'] > 0 ? round($fark / $d['ayrilan'] * 100, 1) : null,
            'durum' => $d['durum'],
        ];
    }

    /**
     * Kalemlerin toplamı (ay ya da yıl); kalem yoksa null.
     *
     * @param  list<array{ayrilan: int|null, bugun: int|null, durum: string}>  $kalemler
     * @return array{ayrilan: float|int|null, bugun: float|int|null, fark: float|int|null, fark_yuzde: float|null, eksik: int, durum: string}|null
     */
    public static function toplam(array $kalemler): ?array
    {
        if ($kalemler === []) {
            return null;
        }
        $bilinen = array_values(array_filter($kalemler, fn (array $d): bool => $d['bugun'] !== null));
        $eksik = count($kalemler) - count($bilinen);
        if ($bilinen === []) {
            return ['ayrilan' => null, 'bugun' => null, 'fark' => null, 'fark_yuzde' => null, 'eksik' => $eksik, 'durum' => 'bilinmiyor'];
        }
        $ayrilan = array_sum(array_column($bilinen, 'ayrilan'));
        $bugun = array_sum(array_column($bilinen, 'bugun'));
        $fark = $bugun - $ayrilan;
        $hepsiSabit = count(array_filter($bilinen, fn (array $d): bool => $d['durum'] !== 'sabit')) === 0;

        return [
            'ayrilan' => Kurus::tl($ayrilan),
            'bugun' => Kurus::tl($bugun),
            'fark' => $hepsiSabit ? null : Kurus::tl($fark),
            'fark_yuzde' => ! $hepsiSabit && $ayrilan > 0 ? round($fark / $ayrilan * 100, 1) : null,
            'eksik' => $eksik,
            'durum' => $hepsiSabit ? 'sabit' : self::durum($fark),
        ];
    }

    private static function durum(int $fark): string
    {
        return $fark > 0 ? 'kar' : ($fark < 0 ? 'zarar' : 'notr');
    }

    private static function kurus(float|int $tl): int
    {
        return Kurus::kurus(number_format((float) $tl, 2, '.', ''));
    }
}
