<?php

namespace App\Services\Aile;

use App\Enums\EkstreDurumu;
use App\Enums\FaturaDurumu;
use App\Models\Borc;
use App\Models\DuzenliGider;
use App\Models\Ekstre;
use App\Models\Fatura;
use App\Models\Gelir;
use App\Models\Islem;
use App\Models\Tasarruf;
use App\Models\TasarrufGunu;
use App\Models\TemettuPlani;
use App\Models\User;
use App\Models\Varlik;
use App\Services\Portfoy\PortfoyHesabi;
use App\Services\Portfoy\TemettuPlanlari;
use App\Support\Donem;
use App\Support\Kurus;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Para takvimi (ana sayfadaki "Ay saati"): günü belli para olayları, tek listede. Kaynaklar: onaylı ekstrenin son
 * ödemesi, faturanın son ödemesi, beklenen ve alınan gelir, beklenen ve ödenen düzenli gider, altın / döviz günü,
 * borç / alacak vadesi, temettü planı. Yalnız okur ve yalnız gösterir: hiçbir toplama girmez (Bütçe toplamları
 * `ButceRaporu`'ndadır).
 *
 * Olay: `yon` cikar | girer; `durum` bekliyor | gecikti | tamam | gecti. "gecti" = son ödemesi geçmiş, ödendi
 * işaretlenmemiş ama kartın daha yeni ekstresi gelmiş borç (yeni ekstreye devretti; gecikmiş sayılmaz). Tutarı
 * bilinmeyen olay sıfır sayılmaz (`tutar` null, toplamda `tutarsiz` ile bildirilir).
 */
class ParaTakvimi
{
    /** "Önümüzdeki 10 gün" */
    public const YAKLASAN_GUN = 10;

    /** Gecikenlerde geriye doğru sınır yok: son ödemesi / vadesi olan ve hâlâ açık kayıtlar */
    private const EN_ESKI = '2000-01-01';

    public function __construct(
        private GelirTakvimi $gelirTakvimi,
        private GiderTakvimi $giderTakvimi,
        private GunTakvimi $gunTakvimi,
        private TemettuPlanlari $temettuPlanlari,
        private PortfoyHesabi $portfoy,
        private DovizKuru $dovizKuru,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function ay(User $user, string $donem): array
    {
        $bugun = Carbon::today();
        $son = $bugun->copy()->addDays(self::YAKLASAN_GUN);
        $dun = $bugun->copy()->subDay();

        $yaklasan = $this->sirala($this->olaylar($user, $bugun, $son, true));
        // Düzenli gelir / gider ve altın günü yalnız bu ayınki; ödemesi olan kayıtlar ne kadar eski olursa olsun
        $gecikenler = $this->sirala($this->kayitlar($user, Carbon::parse(self::EN_ESKI), $dun, true)
            ->concat($this->beklenenler($user, $bugun->copy()->startOfMonth(), $dun, true))
            ->where('durum', 'gecikti'));

        return [
            'donem' => $donem,
            'bugun' => $bugun->toDateString(),
            'olaylar' => $this->sirala($this->olaylar($user, Donem::ilkGun($donem), Donem::sonGun($donem), false)),
            'gecikenler' => $gecikenler,
            'yaklasan' => [
                'gun' => self::YAKLASAN_GUN,
                'olaylar' => $yaklasan,
                'cikacak' => $this->toplam($yaklasan, 'cikar'),
                'girecek' => $this->toplam($yaklasan, 'girer'),
                'tutarsiz' => $yaklasan->whereNull('tutar')->count(),
            ],
        ];
    }

    /**
     * İki tarih arasındaki (uçlar dahil) bütün olaylar; `$acik` ise yalnız bitmemiş olanlar.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function olaylar(User $user, CarbonInterface $bas, CarbonInterface $bit, bool $acik): Collection
    {
        return $this->kayitlar($user, $bas, $bit, $acik)->concat($this->beklenenler($user, $bas, $bit, $acik));
    }

    /**
     * Tarihi kaydın üstünde olanlar: ekstre, fatura, borç / alacak, temettü planı.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function kayitlar(User $user, CarbonInterface $bas, CarbonInterface $bit, bool $acik): Collection
    {
        $haneId = (int) $user->hane_id;
        $aralik = [$bas->toDateString(), $bit->toDateString()];

        return $this->ekstreler($haneId, $aralik, $acik)
            ->concat($this->faturalar($haneId, $aralik, $acik))
            ->concat($this->borclar($haneId, $aralik, $acik))
            ->concat($this->temettuler($user, $aralik, $acik));
    }

    /**
     * Günü şablondan hesaplananlar: gelir, düzenli gider, altın / döviz günü (aralığın her ayı için).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function beklenenler(User $user, CarbonInterface $bas, CarbonInterface $bit, bool $acik): Collection
    {
        if ($bit->lt($bas)) {
            return collect();
        }
        $haneId = (int) $user->hane_id;
        $olaylar = collect();
        for ($ay = Donem::tarihten($bas), $sonAy = Donem::tarihten($bit); $ay <= $sonAy; $ay = Donem::ekle($ay, 1)) {
            $olaylar = $olaylar->concat($this->beklenenGelirler($haneId, $ay))
                ->concat($this->beklenenGiderler($haneId, $ay))
                ->concat($this->gunler($haneId, $ay, $acik));
        }
        $olaylar = $olaylar->whereBetween('tarih', [$bas->toDateString(), $bit->toDateString()]);

        return $acik ? $olaylar : $olaylar->concat($this->girilenler($haneId, $bas, $bit));
    }

    /**
     * @param  array{0: string, 1: string}  $aralik
     * @return Collection<int, array<string, mixed>>
     */
    private function ekstreler(int $haneId, array $aralik, bool $acik): Collection
    {
        $ekstreler = Ekstre::where('hane_id', $haneId)->where('durum', EkstreDurumu::Onaylandi->value)
            ->whereBetween('son_odeme_tarihi', $aralik)->when($acik, fn ($q) => $q->where('odendi', false))
            ->where(fn ($q) => $q->whereNull('donem_borcu')->orWhere('donem_borcu', '>', 0))
            ->with('kart')->get();
        // Kartın en yeni onaylı ekstresi: eskisinin ödenmemiş borcu ona devretmiştir
        $enYeni = Ekstre::where('hane_id', $haneId)->where('durum', EkstreDurumu::Onaylandi->value)
            ->whereIn('kart_id', $ekstreler->pluck('kart_id')->unique())->whereNotNull('son_odeme_tarihi')
            ->groupBy('kart_id')->selectRaw('kart_id, max(son_odeme_tarihi) as son')->pluck('son', 'kart_id');

        return $ekstreler->map(function (Ekstre $e) use ($enYeni): array {
            $devretti = ! $e->odendi && $e->son_odeme_tarihi->toDateString() < substr((string) $enYeni[$e->kart_id], 0, 10);
            $ad = $e->kart->ad;

            return $this->olay('ekstre', $e->id, 'cikar', $e->son_odeme_tarihi, [
                'ad' => preg_match('/kart/iu', $ad) ? "{$ad} borcu" : "{$ad} kart borcu",
                'tutar' => $e->donem_borcu !== null ? Kurus::tl(Kurus::kurus($e->donem_borcu)) : null,
                'kayit' => [
                    'id' => $e->id,
                    'kart_id' => $e->kart_id,
                    'asgari_odeme' => $e->asgari_odeme !== null ? Kurus::tl(Kurus::kurus($e->asgari_odeme)) : null,
                ],
            ], $e->odendi, $devretti);
        });
    }

    /**
     * @param  array{0: string, 1: string}  $aralik
     * @return Collection<int, array<string, mixed>>
     */
    private function faturalar(int $haneId, array $aralik, bool $acik): Collection
    {
        return Fatura::where('hane_id', $haneId)->whereBetween('son_odeme_tarihi', $aralik)
            ->when($acik, fn ($q) => $q->where('durum', FaturaDurumu::Bekliyor->value))->with('saglayici')->get()
            ->map(fn (Fatura $f): array => $this->olay('fatura', $f->id, 'cikar', $f->son_odeme_tarihi, [
                'ad' => "{$f->saglayici->ad} faturası",
                'tutar' => Kurus::tl(Kurus::kurus($f->tutar)),
                'kayit' => [...$f->ozet(), 'saglayici_ad' => $f->saglayici->ad],
            ], $f->durum === FaturaDurumu::Odendi));
    }

    /**
     * Vadesi olan borç (çıkacak) ve alacak (girecek): kalan tutar; kapananda tamamı.
     *
     * @param  array{0: string, 1: string}  $aralik
     * @return Collection<int, array<string, mixed>>
     */
    private function borclar(int $haneId, array $aralik, bool $acik): Collection
    {
        return Borc::where('hane_id', $haneId)->whereBetween('vade', $aralik)->with('odemeler')->get()
            ->map(function (Borc $b): array {
                $kalan = $b->kalanKurus();
                $alacak = $b->yon === Borc::ALACAK;

                return $this->olay($alacak ? 'alacak' : 'borc', $b->id, $alacak ? 'girer' : 'cikar', $b->vade, [
                    'ad' => ($alacak ? 'Alacak: ' : 'Borç: ').$b->kisi,
                    'tutar' => Kurus::tl($kalan > 0 ? $kalan : Kurus::kurus($b->tutar)),
                    'kayit' => $b->ozet(),
                ], $kalan === 0);
            })->when($acik, fn (Collection $c) => $c->where('durum', '!=', 'tamam'));
    }

    /**
     * Temettü planları (kullanıcının görebildiği hesaplar). Bekleyende yatacak net; hesapta hisse kalmadıysa beklenmez.
     *
     * @param  array{0: string, 1: string}  $aralik
     * @return Collection<int, array<string, mixed>>
     */
    private function temettuler(User $user, array $aralik, bool $acik): Collection
    {
        // Genel toplama dahil olmayan hesabın (ör. okul adına) temettüsü hanenin parası değildir, takvime girmez
        $planlar = TemettuPlani::erisilebilir($user)->whereHas('hesap', fn ($q) => $q->toplamaDahil())
            ->with(['hesap', 'varlik.fiyat'])->whereBetween('tarih', $aralik)
            ->when($acik, fn ($q) => $q->where('durum', TemettuPlani::BEKLIYOR))->get();
        $yatan = Islem::whereIn('id', $planlar->pluck('islem_id')->filter())->pluck('miktar', 'id');

        return $planlar->map(function (TemettuPlani $p) use ($yatan): ?array {
            $ozet = $this->temettuPlanlari->ozet($p);
            $yatti = $p->durum === TemettuPlani::YATTI;
            if (! $yatti && ($ozet['lot'] ?? 0) <= 0) {
                return null;
            }
            $net = $yatti ? $yatan->get($p->islem_id) : $ozet['net'];

            return $this->olay('temettu', $p->id, 'girer', $p->tarih, [
                'ad' => "{$p->varlik->kod} temettüsü",
                'tutar' => $net !== null ? round((float) $net, 2) : null,
                'kayit' => $ozet,
            ], $yatti);
        })->filter()->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function beklenenGelirler(int $haneId, string $donem): Collection
    {
        return $this->gelirTakvimi->beklenenler($haneId, $donem)->whereNotNull('tarih')
            ->map(function (array $b) use ($donem): array {
                $tutar = $b['kaynak']['beklenen_tutar'];
                $birim = $b['kaynak']['para_birimi'];
                $dovizli = $birim !== 'TRY' && $tutar !== null;
                // Döviz geliri bugünkü kurla yaklaşık; kur yoksa TL gibi gösterilmez, tutar bilinmiyor kalır
                $kur = $dovizli ? $this->dovizKuru->kur($birim, Carbon::today()->toDateString()) : null;

                return [
                    ...$this->olay('gelir', $b['kaynak']['id'].'-'.$donem, 'girer', Carbon::parse($b['tarih']), [
                        'ad' => $b['kaynak']['ad'],
                        'tutar' => match (true) {
                            ! $dovizli => $tutar,
                            $kur !== null => Kurus::tl(DovizKuru::tlKurus(Kurus::kurus($tutar), $kur)),
                            default => null,
                        },
                        'kayit' => $b,
                    ], false),
                    'tahmini' => $kur !== null,
                ];
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function beklenenGiderler(int $haneId, string $donem): Collection
    {
        return $this->giderTakvimi->beklenenler($haneId, $donem)->whereNotNull('tarih')
            ->map(fn (array $b): array => $this->olay('gider', $b['kaynak']['id'].'-'.$donem, 'cikar', Carbon::parse($b['tarih']), [
                'ad' => $b['kaynak']['ad'],
                'tutar' => $b['kaynak']['beklenen_tutar'],
                'kayit' => $b,
            ], false));
    }

    /**
     * Altın / döviz günleri: bekleyende tutar = miktar × güncel fiyat (yaklaşık), yapılanda kaydın tutarı. Sıranın
     * bizde olduğu ay alım beklenmez.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function gunler(int $haneId, string $donem, bool $acik): Collection
    {
        $gunler = $this->gunTakvimi->ayinGunleri($haneId, $donem)->where('durum', '!=', 'sira_bizde')
            ->when($acik, fn (Collection $c) => $c->where('durum', 'bekliyor'));
        if ($gunler->isEmpty()) {
            return collect();
        }
        $tutarlar = Tasarruf::whereIn('id', $gunler->pluck('tasarruf_id')->filter())->pluck('tutar_tl', 'id');
        $varliklar = Varlik::with('fiyat')->whereIn('id', TasarrufGunu::whereIn('id', $gunler->pluck('gun.id'))->pluck('varlik_id'))->get()->keyBy('id');
        $usd = $this->portfoy->usdKuru();

        return $gunler->map(function (array $g) use ($donem, $tutarlar, $varliklar, $usd): array {
            $yapildi = $g['durum'] === 'yapildi';
            $varlik = $varliklar->get($g['gun']['varlik_id']);
            $fiyat = ! $yapildi && $varlik ? PortfoyHesabi::tlFiyat($varlik, $usd) : null;

            return [
                ...$this->olay('gun', $g['gun']['id'].'-'.$donem, 'cikar', Carbon::parse($g['tarih']), [
                    'ad' => $g['gun']['ad'],
                    'tutar' => match (true) {
                        // Evdekinden verildi: para çıkmadı
                        $g['elden'] => null,
                        $yapildi => round((float) $tutarlar->get($g['tasarruf_id']), 2),
                        $fiyat !== null => round((float) $g['gun']['miktar'] * $fiyat, 2),
                        default => null,
                    },
                    'kayit' => $g,
                ], $yapildi),
                'tahmini' => ! $yapildi && $fiyat !== null,
            ];
        });
    }

    /**
     * Gerçekleşenler: alınan gelirler ve ödenen düzenli giderler (kaynağa bağlı olanlar; nakit harcamalar olay değildir).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function girilenler(int $haneId, CarbonInterface $bas, CarbonInterface $bit): Collection
    {
        $aralik = [$bas->toDateString(), $bit->toDateString()];

        return Gelir::where('hane_id', $haneId)->whereBetween('tarih', $aralik)->with('kaynak')->get()
            ->map(fn (Gelir $g): array => $this->olay('gelir', "k{$g->id}", 'girer', $g->tarih, [
                'ad' => $g->aciklama ?: ($g->kaynak?->ad ?? 'Gelir'),
                'tutar' => Kurus::tl(Kurus::kurus($g->tl_tutar)),
                'kayit' => null,
            ], true))
            ->concat(DuzenliGider::where('hane_id', $haneId)->whereNotNull('gider_kaynagi_id')->whereBetween('tarih', $aralik)->get()
                ->map(fn (DuzenliGider $g): array => $this->olay('gider', "k{$g->id}", 'cikar', $g->tarih, [
                    'ad' => $g->aciklama ?: 'Düzenli gider',
                    'tutar' => Kurus::tl(Kurus::kurus($g->tutar)),
                    'kayit' => null,
                ], true)));
    }

    /**
     * @param  array{ad: string, tutar: float|null, kayit: array<string, mixed>|null}  $alanlar
     * @return array<string, mixed>
     */
    private function olay(string $tur, int|string $id, string $yon, CarbonInterface $tarih, array $alanlar, bool $tamam, bool $devretti = false): array
    {
        $gecmis = $tarih->toDateString() < Carbon::today()->toDateString();

        return [
            'anahtar' => "{$tur}-{$id}",
            'tur' => $tur,
            'yon' => $yon,
            'tarih' => $tarih->toDateString(),
            'gun_farki' => (int) Carbon::today()->diffInDays($tarih->copy()->startOfDay(), false),
            'durum' => match (true) {
                $tamam => 'tamam',
                $gecmis && $devretti => 'gecti',
                $gecmis => 'gecikti',
                default => 'bekliyor',
            },
            'tahmini' => false,
            ...$alanlar,
        ];
    }

    /**
     * Tarihe göre; aynı günde önce çıkacaklar, sonra tutarı büyük olan.
     *
     * @param  Collection<int, array<string, mixed>>  $olaylar
     * @return Collection<int, array<string, mixed>>
     */
    private function sirala(Collection $olaylar): Collection
    {
        return $olaylar->sort(fn (array $a, array $b): int => [$a['tarih'], $a['yon'], -($a['tutar'] ?? 0), $a['anahtar']]
            <=> [$b['tarih'], $b['yon'], -($b['tutar'] ?? 0), $b['anahtar']])->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $olaylar
     */
    private function toplam(Collection $olaylar, string $yon): float
    {
        return Kurus::tl($olaylar->where('yon', $yon)->reduce(
            fn (int $t, array $o): int => $t + ($o['tutar'] === null ? 0 : (int) round($o['tutar'] * 100)), 0));
    }
}
