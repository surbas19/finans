<?php

namespace App\Services\Portfoy;

use App\Enums\IslemTuru;
use App\Models\Islem;
use Illuminate\Support\Collection;

/**
 * Yatmış temettünün pay sayısı ve pay başına tutarı (tek yer). İkisi de kayda yazılmaz: pay sayısı temettü anında hesaptaki
 * hisse adedi (o ana kadarki işlemler sırayla uygulanır), pay başına = brüt / pay (stopaj girilmediyse net / pay).
 * Adet bulunamazsa null kalır, uydurulmaz.
 */
class TemettuPaylari
{
    /**
     * @param  Collection<int, Islem>  $islemler  temettü olmayanlar yok sayılır
     * @return array<int, array{lot: float|null, hisse_basi: float|null}> işlem kimliğine göre
     */
    public function bul(Collection $islemler): array
    {
        $temettuler = $islemler->filter(fn (Islem $i): bool => $i->tur === IslemTuru::Temettu)->keyBy('id');
        if ($temettuler->isEmpty()) {
            return [];
        }
        $sonuc = $temettuler->map(fn (): array => ['lot' => null, 'hisse_basi' => null])->all();
        $gruplar = Islem::whereIn('hesap_id', $temettuler->pluck('hesap_id')->unique())
            ->whereIn('varlik_id', $temettuler->pluck('varlik_id')->unique())
            ->get()->groupBy(fn (Islem $i): string => $i->hesap_id.'-'.$i->varlik_id);

        foreach ($gruplar as $grup) {
            $pozisyon = new Pozisyon($grup->first()->hesap_id, $grup->first()->varlik_id);
            foreach (PortfoyHesabi::sirala($grup) as $islem) {
                try {
                    $pozisyon->uygula($islem);
                } catch (YetersizMiktar) {
                    // Bozuk eski kayıt atlanır (portföy hesabıyla aynı)
                    continue;
                }
                if ($temettuler->has($islem->id)) {
                    $lot = round($pozisyon->miktar(), 8);
                    $sonuc[$islem->id] = ['lot' => $lot, 'hisse_basi' => round(((float) $islem->miktar + (float) $islem->komisyon) / $lot, 6)];
                }
            }
        }

        return $sonuc;
    }
}
