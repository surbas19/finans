<?php

namespace App\Services\Portfoy;

use App\Enums\IslemTuru;
use App\Models\Islem;
use App\Models\Varlik;
use Illuminate\Support\Collection;

/**
 * Tek bir alım / satım işleminin "o gün → bugün" özeti (işlem listesinde dokununca açılan kart).
 *
 * - Alış / elde olan: o gün = miktar × birim + komisyon (maliyet), bugün = miktar × güncel TL fiyatı, fark = bugün − o gün.
 * - Satış: o gün = miktar × birim − komisyon (eline geçen), bugün = satılan miktarın bugünkü değeri; fark > 0 ise satıştan
 *   sonra fiyat yükselmiştir. Gerçekleşen K/Z, aynı hesap + varlığın dahil işlemleri `Pozisyon` ile bu satışa kadar
 *   oynatılarak bulunur (portföy hesabıyla aynı ağırlıklı ortalama maliyet).
 * - Birim fiyatı ya da güncel fiyatı bilinmeyen, sabit fiyatlı (nakit, BES), temettü, bedelsiz ve güne verilen kayıtta fark yoktur (null);
 *   bilinmeyen sıfır sayılmaz.
 */
class IslemOzeti
{
    /** USD/TRY kuru: aynı istekte bir kez okunur (tasarruf listesi gibi çok kalemli hesaplarda) */
    private float|false|null $usd = false;

    public function __construct(private PortfoyHesabi $portfoy, private TemettuPaylari $paylar) {}

    /**
     * @return array<string, mixed>
     */
    public function hesapla(Islem $islem): array
    {
        $islem->loadMissing('varlik.fiyat', 'hesap');
        $varlik = $islem->varlik;
        $satis = $islem->tur === IslemTuru::Satis;
        $karsilastirilir = in_array($islem->tur, [IslemTuru::Alis, IslemTuru::Mevcut, IslemTuru::Satis], true) && $islem->bag_turu !== 'gun';
        $miktar = (float) $islem->miktar;
        $komisyon = (float) $islem->komisyon;
        $oGun = $islem->birim_fiyat !== null
            ? $miktar * (float) $islem->birim_fiyat + ($satis ? -$komisyon : $komisyon)
            : null;
        $karsilastirma = $this->karsilastir($karsilastirilir ? $varlik : null, $miktar, $oGun);

        return [
            'islem' => [
                ...$islem->ozet(),
                ...$this->paylar->bul(new Collection([$islem]))[$islem->id] ?? [],
                'varlik' => $varlik->ozet(),
                'hesap_ad' => $islem->hesap->ad,
            ],
            ...$karsilastirma,
            'gerceklesen' => $satis && $karsilastirma['karsilastirilir'] ? $this->gerceklesen($islem) : null,
        ];
    }

    /**
     * O gün → bugün karşılaştırması: o günkü tutar (alışta maliyet, satışta eline geçen) ile aynı miktarın bugünkü
     * TL değeri. Varlık yoksa ya da sabit fiyatlıysa (nakit, BES) karşılaştırılmaz; bilinmeyen değer null kalır.
     * Tasarruf özeti de bunu kullanır (`TasarrufOzeti`).
     *
     * @return array{karsilastirilir: bool, guncel_fiyat: float|null, fiyat_zamani: string|null, o_gun: float|null, bugun: float|null, fark: float|null, fark_yuzde: float|null}
     */
    public function karsilastir(?Varlik $varlik, ?float $miktar, ?float $oGun): array
    {
        $varlik?->loadMissing('fiyat');
        $karsilastirilir = $varlik !== null && $miktar !== null && ! $varlik->tur->sabitFiyatli();
        $guncel = $karsilastirilir ? PortfoyHesabi::tlFiyat($varlik, $this->usd === false ? $this->usd = $this->portfoy->usdKuru() : $this->usd) : null;
        $oGun = $karsilastirilir ? $oGun : null;
        $bugun = $guncel !== null ? $miktar * $guncel : null;
        $fark = $oGun !== null && $bugun !== null ? $bugun - $oGun : null;

        return [
            'karsilastirilir' => $karsilastirilir,
            'guncel_fiyat' => self::yuvarla($guncel, 4),
            'fiyat_zamani' => $karsilastirilir ? $varlik->fiyat?->zaman?->toIso8601String() : null,
            'o_gun' => self::yuvarla($oGun, 2),
            'bugun' => self::yuvarla($bugun, 2),
            'fark' => self::yuvarla($fark, 2),
            'fark_yuzde' => $fark !== null && $oGun > 0 ? round($fark / $oGun * 100, 2) : null,
        ];
    }

    /**
     * Satışın gerçekleşen K/Z'si: satıştan önceki ortalama maliyet ve bu satışın getirdiği artış.
     *
     * @return array{tutar: float|null, yuzde: float|null, ortalama_maliyet: float|null, eksik: bool}
     */
    private function gerceklesen(Islem $satis): array
    {
        $islemler = Islem::where('hesap_id', $satis->hesap_id)->where('varlik_id', $satis->varlik_id)
            ->where(fn ($q) => $q->where('dahil', true)->orWhere('id', $satis->id))
            ->get();
        $pozisyon = new Pozisyon($satis->hesap_id, $satis->varlik_id);
        foreach (PortfoyHesabi::sirala($islemler) as $islem) {
            if ($islem->id === $satis->id) {
                $ortalama = $pozisyon->ortalamaMaliyet();
                $oncekiGerceklesen = $pozisyon->gerceklesen;
                $oncekiEksik = $pozisyon->gerceklesenEksik;
                $dusenMaliyet = $pozisyon->miktar() > Pozisyon::EPS
                    ? $pozisyon->maliyetBilinen * min(1.0, (float) $satis->miktar / $pozisyon->miktar())
                    : 0.0;
                try {
                    $pozisyon->uygula($islem);
                } catch (YetersizMiktar) {
                    return ['tutar' => null, 'yuzde' => null, 'ortalama_maliyet' => null, 'eksik' => true];
                }
                // Bu satışta maliyeti bilinmeyen kısım varsa tutar yalnız bilinen kısımdandır
                $eksik = $pozisyon->gerceklesenEksik && ! $oncekiEksik;
                $tutar = $satis->birim_fiyat !== null ? $pozisyon->gerceklesen - $oncekiGerceklesen : null;

                return [
                    'tutar' => self::yuvarla($tutar, 2),
                    'yuzde' => $tutar !== null && $dusenMaliyet > 0 ? round($tutar / $dusenMaliyet * 100, 2) : null,
                    'ortalama_maliyet' => self::yuvarla($ortalama, 4),
                    'eksik' => $eksik || $tutar === null,
                ];
            }
            try {
                $pozisyon->uygula($islem);
            } catch (YetersizMiktar) {
                // Kayıtlar girişte doğrulanır; bozuk satır atlanır (portföy hesabıyla aynı)
            }
        }

        return ['tutar' => null, 'yuzde' => null, 'ortalama_maliyet' => null, 'eksik' => true];
    }

    private static function yuvarla(?float $deger, int $hane): ?float
    {
        return $deger === null ? null : round($deger, $hane);
    }
}
