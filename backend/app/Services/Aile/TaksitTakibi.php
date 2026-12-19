<?php

namespace App\Services\Aile;

use App\Enums\EkstreDurumu;
use App\Enums\KartIslemDurumu;
use App\Enums\KartIslemTuru;
use App\Models\Ekstre;
use App\Models\Kart;
use App\Models\KartIslemi;
use App\Support\Donem;
use App\Support\Kurus;
use Illuminate\Support\Collection;

/**
 * Bütçe → Taksitler: bir ayın (ekstrenin ayı = son ödeme ayı) taksitleri; geçen aylardan kalanlar (n ≥ 2) ve bu ay yeni
 * başlayanlar (1/N) ayrı, altında gelecek ay ödenecekler. Yalnız gösterim: Bütçe toplamlarına etkisi yoktur.
 *
 * Kart başına bir ayın taksitleri: kartın o ay onaylı ekstresi varsa onun taksit satırları (+ ekstreye girmemiş elle
 * taksit satırları); yoksa kartın o aydan önceki en son onaylı ekstresinin (ve ondan sonraki elle) taksit satırları
 * aradaki ay kadar ilerletilir (n + k ≤ N) ve "tahmini" işaretlenir.
 */
class TaksitTakibi
{
    public function __construct(private ButceRaporu $rapor) {}

    /**
     * @return array<string, mixed>
     */
    public function ay(int $haneId, string $donem): array
    {
        $kartlar = Kart::where('hane_id', $haneId)->get()->keyBy('id');
        $ekstreler = Ekstre::where('hane_id', $haneId)->where('durum', EkstreDurumu::Onaylandi->value)->get()
            ->filter(fn (Ekstre $e): bool => $e->ay() !== null);
        $ekstreSatirlari = KartIslemi::whereIn('ekstre_id', $ekstreler->modelKeys())->where('durum', KartIslemDurumu::Onayli->value)
            ->where('tur', KartIslemTuru::Harcama->value)->where('taksit_sayisi', '>', 1)->orderBy('islem_tarihi')->orderBy('id')->get()
            ->groupBy('ekstre_id');
        $elle = $this->rapor->ekstreyeGirmemisSatirlar($haneId)
            ->filter(fn (KartIslemi $i): bool => $this->taksitMi($i) && $i->rapor_donemi !== null)->values();

        $buAy = $this->ayinKalemleri($donem, $kartlar, $ekstreler, $ekstreSatirlari, $elle);
        $gelecekDonem = Donem::ekle($donem, 1);
        $gelecek = $this->ayinKalemleri($gelecekDonem, $kartlar, $ekstreler, $ekstreSatirlari, $elle);

        $devreden = $buAy->filter(fn (array $k): bool => $k['taksit_no'] !== 1)->values();
        $yeni = $buAy->filter(fn (array $k): bool => $k['taksit_no'] === 1)->values();

        return [
            'donem' => $donem,
            'etiket' => Donem::etiket($donem),
            'bu_ay' => [
                ...$this->bolum($buAy),
                'biten_adet' => $buAy->where('son', true)->count(),
                // Bu aydan sonra ödenecek taksitlerin toplamı (kalan borç)
                'kalan_borc' => Kurus::tl($buAy->sum('kalan_kurus')),
                'kalan_tahmini' => $buAy->contains('kalan_tahmini', true),
            ],
            'devreden' => $this->bolum($devreden),
            'yeni' => $this->bolum($yeni),
            'gelecek' => [
                'donem' => $gelecekDonem,
                'etiket' => Donem::etiket($gelecekDonem),
                ...$this->bolum($gelecek),
            ],
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $kalemler
     * @return array<string, mixed>
     */
    private function bolum(Collection $kalemler): array
    {
        return [
            'toplam' => Kurus::tl($kalemler->sum('aya_dusen_kurus')),
            'adet' => $kalemler->count(),
            'tahmini' => $kalemler->contains('tahmini', true),
            'kalemler' => $kalemler->sortByDesc('aya_dusen_kurus')->map(fn (array $k): array => [
                'islem_id' => $k['islem_id'],
                'kart_id' => $k['kart_id'],
                'kart_ad' => $k['kart_ad'],
                'aciklama' => $k['aciklama'],
                'taksit_no' => $k['taksit_no'],
                'taksit_sayisi' => $k['taksit_sayisi'],
                'aya_dusen' => Kurus::tl($k['aya_dusen_kurus']),
                'kalan_adet' => $k['kalan_adet'],
                'kalan_tutar' => $k['kalan_adet'] !== null ? Kurus::tl($k['kalan_kurus']) : null,
                'kalan_tahmini' => $k['kalan_tahmini'],
                'toplam_borc' => Kurus::tl($k['toplam_kurus']),
                'toplam_tahmini' => $k['toplam_tahmini'],
                'son' => $k['son'],
                'tahmini' => $k['tahmini'],
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, Kart>  $kartlar
     * @param  Collection<int, Ekstre>  $ekstreler
     * @param  Collection<int, Collection<int, KartIslemi>>  $ekstreSatirlari
     * @param  Collection<int, KartIslemi>  $elle
     * @return Collection<int, array<string, mixed>>
     */
    private function ayinKalemleri(string $donem, Collection $kartlar, Collection $ekstreler, Collection $ekstreSatirlari, Collection $elle): Collection
    {
        $kalemler = collect();
        foreach ($kartlar as $kart) {
            $kartEkstreleri = $ekstreler->where('kart_id', $kart->id);
            $buAyki = $kartEkstreleri->filter(fn (Ekstre $e): bool => $e->ay() === $donem);
            $kartElle = $elle->where('kart_id', $kart->id);

            if ($buAyki->isNotEmpty()) {
                // Gerçek: o ayın ekstre satırları + o ay rapor edilen elle satırlar
                $satirlar = $buAyki->flatMap(fn (Ekstre $e) => $ekstreSatirlari[$e->id] ?? collect())
                    ->concat($kartElle->where('rapor_donemi', $donem));
                foreach ($satirlar as $satir) {
                    $kalemler->push($this->kalem($satir, $kart, 0));
                }

                continue;
            }

            // Tahmini: o aydan önceki en son onaylı ekstre (ve ondan sonraki elle satırlar) ilerletilir
            $onceki = $kartEkstreleri->filter(fn (Ekstre $e): bool => $e->ay() < $donem)->sortBy(fn (Ekstre $e): string => $e->ay())->last();
            $kaynakAy = $onceki?->ay();
            $kaynaklar = collect();
            if ($onceki !== null) {
                $ayinEkstreleri = $kartEkstreleri->filter(fn (Ekstre $e): bool => $e->ay() === $kaynakAy);
                foreach ($ayinEkstreleri as $e) {
                    foreach ($ekstreSatirlari[$e->id] ?? [] as $satir) {
                        $kaynaklar->push([$satir, $kaynakAy]);
                    }
                }
            }
            foreach ($kartElle as $satir) {
                if ($satir->rapor_donemi < $donem && ($kaynakAy === null || $satir->rapor_donemi >= $kaynakAy)) {
                    $kaynaklar->push([$satir, $satir->rapor_donemi]);
                }
            }
            foreach ($kaynaklar as [$satir, $ay]) {
                $ilerleme = Donem::fark($ay, $donem);
                if ($satir->taksit_no !== null && $satir->taksit_no + $ilerleme <= $satir->taksit_sayisi) {
                    $kalemler->push($this->kalem($satir, $kart, $ilerleme));
                }
            }
        }

        return $kalemler;
    }

    /**
     * @return array<string, mixed>
     */
    private function kalem(KartIslemi $satir, Kart $kart, int $ilerleme): array
    {
        $sayi = (int) $satir->taksit_sayisi;
        $no = $satir->taksit_no !== null ? (int) $satir->taksit_no + $ilerleme : null;
        $ayaDusen = Kurus::kurus($satir->tutar);
        $kalanAdet = $no !== null ? $sayi - $no : null;
        // Ekstre "kalan" yazdıysa (yalnız gerçek satırda) o; yoksa aya düşen × kalan adet (yaklaşık)
        $kalanBiliniyor = $ilerleme === 0 && $satir->taksit_kalan !== null;

        return [
            'islem_id' => $satir->id,
            'kart_id' => $kart->id,
            'kart_ad' => $kart->ad,
            'aciklama' => $satir->aciklama,
            'taksit_no' => $no,
            'taksit_sayisi' => $sayi,
            'aya_dusen_kurus' => $ayaDusen,
            'kalan_adet' => $kalanAdet,
            'kalan_kurus' => $kalanBiliniyor ? Kurus::kurus($satir->taksit_kalan) : $ayaDusen * ($kalanAdet ?? 0),
            'kalan_tahmini' => ! $kalanBiliniyor && ($kalanAdet ?? 0) > 0,
            'toplam_kurus' => $satir->taksit_toplam !== null ? Kurus::kurus($satir->taksit_toplam) : $ayaDusen * $sayi,
            'toplam_tahmini' => $satir->taksit_toplam === null,
            'son' => $no !== null && $no === $sayi,
            'tahmini' => $ilerleme > 0,
        ];
    }

    private function taksitMi(KartIslemi $i): bool
    {
        return ($i->taksit_sayisi ?? 0) > 1 && $i->tur === KartIslemTuru::Harcama;
    }
}
