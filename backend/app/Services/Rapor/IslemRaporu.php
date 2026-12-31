<?php

namespace App\Services\Rapor;

use App\Enums\EkstreDurumu;
use App\Enums\FaturaDurumu;
use App\Enums\IslemTuru;
use App\Enums\KartIslemDurumu;
use App\Enums\KartIslemTuru;
use App\Enums\VarlikTuru;
use App\Models\Borc;
use App\Models\BorcOdemesi;
use App\Models\DuzenliGider;
use App\Models\Ekstre;
use App\Models\EvNakdiHareketi;
use App\Models\Fatura;
use App\Models\Gelir;
use App\Models\GelirTuru;
use App\Models\HaneUyesi;
use App\Models\HarcamaKategorisi;
use App\Models\Hesap;
use App\Models\Islem;
use App\Models\KartIslemi;
use App\Models\SilinenKaydi;
use App\Models\Tasarruf;
use App\Models\User;
use App\Models\ZekatOdemesi;
use App\Services\Aile\ButceRaporu;
use App\Services\Portfoy\TemettuPaylari;
use App\Support\Bicim;
use App\Support\Donem;
use App\Support\Kurus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Bütün modüllerin işlem dökümü (Raporlar sayfası): her modül kendi tablosunda, satır atlanmadan. `RaporPdf` ve `RaporMd`
 * yalnızca bunu biçimler. Dönem İŞLEM TARİHİNE göredir (Bütçe ekranı kartı ekstre ayına göre toplar; ikisi farklı çıkabilir,
 * raporda yazar). Yalnız okur; Bütçe ve Portföy toplamlarına dokunmaz.
 *
 * Bölüm: `sutunlar` [ad, sag?, esnek? (uzun metin, satır kırılır), kalin? (kaydın adı; not bunun altına yazılır)],
 * `satirlar` [h: hücreler, not?, soluk? (toplama girmez), cizili? (silinmiş)], `toplam` [etiket, tutar (metin), kurus] | null.
 */
class IslemRaporu
{
    private ?string $bas = null;

    private ?string $bit = null;

    /** @var array<int, string> kullanıcı → ad */
    private array $kullanicilar = [];

    /** @var array<int, string> hane üyesi → ad */
    private array $uyeler = [];

    /** @var array<int, string> */
    private array $kategoriler = [];

    /** @var array<int, string> */
    private array $hesaplar = [];

    /** @var list<int> Genel toplama dahil olmayan hesaplar: işlemleri raporda durur, yanında yazar */
    private array $disHesaplar = [];

    public function __construct(private ButceRaporu $butce, private TemettuPaylari $paylar) {}

    /**
     * @param  ?string  $bas  ilk ay (YYYY-AA); ikisi de boşsa bütün kayıtlar
     * @return array{donem: string, dosya: string, bas: ?string, bit: ?string, hane: string, kayit: int, gelir: float, gider: float, tasarruf: float, bolumler: list<array<string, mixed>>}
     */
    public function olustur(User $user, ?string $bas = null, ?string $bit = null): array
    {
        [$this->bas, $this->bit] = [$bas, $bit];
        $this->kullanicilar = User::whereIn('id', $user->haneKullaniciIdleri())->pluck('ad', 'id')->all();
        $this->uyeler = HaneUyesi::hanenin($user)->pluck('ad', 'id')->all();
        $this->kategoriler = HarcamaKategorisi::hanenin($user)->pluck('ad', 'id')->all();
        $hesaplar = Hesap::erisilebilir($user)->get(['id', 'ad', 'toplama_dahil']);
        $this->hesaplar = $hesaplar->pluck('ad', 'id')->all();
        $this->disHesaplar = $hesaplar->where('toplama_dahil', false)->pluck('id')->all();

        $giderler = $this->aralik(DuzenliGider::hanenin($user), 'tarih')->get();
        $kart = $this->kartHareketleri($user);
        $fatura = $this->faturalar($user);
        $gelir = $this->gelirler($user);
        $tasarruf = $this->tasarruflar($user);
        $portfoy = $this->portfoyIslemleri($user);

        $bolumler = array_values(array_filter([
            $gelir,
            $kart,
            $this->ekstreler($user),
            $fatura,
            $this->giderBolumu('duzenli', 'Düzenli giderler', $giderler->whereNotNull('gider_kaynagi_id')),
            $this->giderBolumu('nakit', 'Nakit harcamalar', $giderler->whereNull('gider_kaynagi_id')),
            $this->evNakdi($user),
            $tasarruf,
            ...$portfoy,
            $this->borclar($user),
            $this->zekat($user),
            $this->silinenler($user),
        ], fn (array $b): bool => $b['satirlar'] !== []));

        return [
            'donem' => $this->donemEtiketi(),
            'dosya' => 'finans-raporu-'.($bas === null ? 'tumu-'.today()->toDateString() : ($this->tamYil() ? substr($bas, 0, 4) : ($bas === $bit ? $bas : "{$bas}_{$bit}"))),
            'bas' => $bas,
            'bit' => $bit,
            'hane' => (string) ($user->hane?->ad ?? ''),
            'kayit' => array_sum(array_map(fn (array $b): int => count($b['satirlar']), $bolumler)),
            'gelir' => Kurus::tl($gelir['kurus']),
            'gider' => Kurus::tl($kart['kurus'] + $fatura['kurus'] + $giderler->sum(fn (DuzenliGider $g): int => Kurus::kurus($g->tutar))),
            'tasarruf' => Kurus::tl($tasarruf['kurus']),
            'bolumler' => $bolumler,
        ];
    }

    /** @return array<string, mixed> */
    private function gelirler(User $user): array
    {
        $liste = $this->aralik(Gelir::hanenin($user), 'tarih')->get();
        $turler = GelirTuru::hanenin($user)->pluck('ad', 'id')->all();

        return $this->bolum('gelirler', 'Gelirler', [['Tarih'], ['Gelir', 'kalin' => true], ['Açıklama', 'esnek' => true], ['Kişi'], ['Tutar', 'sag' => true]],
            $liste->map(fn (Gelir $g): array => $this->satir(
                [$this->gun($g->tarih), $turler[$g->gelir_turu_id] ?? 'Gelir', $g->aciklama ?: '—', $this->uyeler[$g->uye_id] ?? '—', $this->tl($g->tl_tutar)],
                $this->birlestir($g->para_birimi !== 'TRY' ? Bicim::sayi((float) $g->tutar).' '.$g->para_birimi.($g->kur !== null ? ', kur '.Bicim::sayi((float) $g->kur, 4) : '') : null, $g->not),
            )),
            $this->topla($liste, 'tl_tutar'));
    }

    /**
     * Onaylı kart satırları (ekstreden ya da elle). Gideri etkilemeyen satır (borç ödemesi, transfer, nakit avans, bonus)
     * listede durur, toplama girmez.
     *
     * @return array<string, mixed>
     */
    private function kartHareketleri(User $user): array
    {
        // Tarihi okunamamış satır, bağlı olduğu rapor ayında listelenir (atlanmaz)
        $donemde = fn (Builder $q): Builder => $this->bas === null ? $q : $q->where(fn (Builder $a) => $a
            ->whereBetween('islem_tarihi', $this->gunler())
            ->orWhere(fn (Builder $b) => $b->whereNull('islem_tarihi')->whereBetween('rapor_donemi', [$this->bas, $this->bit])));
        $liste = $donemde(KartIslemi::hanenin($user)->where('durum', KartIslemDurumu::Onayli->value))
            ->with(['kart:id,ad,sahip_uye_id', 'iadeEdilen:id,kategori_id'])->orderBy('islem_tarihi')->orderBy('id')->get();
        $bekleyen = $donemde(KartIslemi::hanenin($user)->where('durum', KartIslemDurumu::Taslak->value))->count();

        $toplam = 0;
        $satirlar = $liste->map(function (KartIslemi $i) use (&$toplam): array {
            $etki = $this->butce->giderEtkisi($i);
            $toplam += $etki;
            $etkisiz = $i->tur->giderYonu() === 0;
            $kategori = $this->kategoriler[$i->kategori_id ?? $i->iadeEdilen?->kategori_id] ?? null;

            return $this->satir([
                $this->gun($i->islem_tarihi),
                $i->aciklama,
                // Harcama dışındaki tür (iade, faiz, borç ödemesi…) her zaman yazılır
                $this->birlestir($i->tur === KartIslemTuru::Harcama ? null : $i->tur->etiket(), $etkisiz ? null : ($kategori ?? ($i->tur === KartIslemTuru::Harcama ? 'Kategorisiz' : null))) ?? '—',
                $i->kart?->ad ?? '—',
                $i->taksit_sayisi > 1 ? $i->taksit_no.'/'.$i->taksit_sayisi : '—',
                $this->uyeler[$i->kart?->sahip_uye_id] ?? '—',
                $this->kurus($etkisiz ? Kurus::kurus($i->tutar) : $etki),
            ], null, soluk: $etkisiz);
        });

        return $this->bolum('kart', 'Kart hareketleri',
            [['Tarih'], ['Açıklama', 'kalin' => true], ['Kategori', 'esnek' => true], ['Kart', 'esnek' => true], ['Taksit'], ['Kart sahibi'], ['Tutar', 'sag' => true]],
            $satirlar, $toplam, 'Gider toplamı',
            implode('. ', array_filter([
                $satirlar->contains('soluk', true) ? 'Borç ödemesi, transfer, nakit avans ve bonus toplama girmez' : null,
                $bekleyen > 0 ? "İncelemeyi bekleyen {$bekleyen} satır listede yok" : null,
            ])) ?: null);
    }

    /** @return array<string, mixed> */
    private function ekstreler(User $user): array
    {
        $liste = Ekstre::hanenin($user)->with('kart:id,ad')
            ->when($this->bas !== null, fn (Builder $q) => $q->where(fn (Builder $a) => $a->whereBetween('son_odeme_tarihi', $this->gunler())
                ->orWhere(fn (Builder $b) => $b->whereNull('son_odeme_tarihi')->whereBetween('kesim_tarihi', $this->gunler()))))
            ->get()->sortBy(fn (Ekstre $e): string => $e->ayTarihi()?->toDateString() ?? '')->values();
        $onayli = fn (Ekstre $e): bool => $e->durum === EkstreDurumu::Onaylandi;

        return $this->bolum('ekstreler', 'Kart ekstreleri',
            [['Son ödeme'], ['Kart', 'kalin' => true], ['Kesim'], ['Durum'], ['Asgari', 'sag' => true], ['Dönem borcu', 'sag' => true]],
            $liste->map(fn (Ekstre $e): array => $this->satir([
                $this->gun($e->son_odeme_tarihi),
                $e->kart?->ad ?? '—',
                $this->gun($e->kesim_tarihi),
                $onayli($e) ? ($e->odendi ? 'Ödendi' : 'Ödenmedi') : 'İnceleme bekliyor',
                $this->tl($e->asgari_odeme),
                $this->tl($e->donem_borcu),
            ], null, soluk: ! $onayli($e))),
            $this->topla($liste->filter($onayli), 'donem_borcu'), 'Toplam', 'Son ödeme tarihine göre; satırları kart hareketlerindedir');
    }

    /**
     * Tarih: ödendiyse ödeme günü, değilse son ödeme, o da yoksa hizmet ayı. `kurus` yalnız kartsız ödenenlerdir (gidere giren);
     * kartla ödenen fatura kart hareketlerinde sayılır.
     *
     * @return array<string, mixed>
     */
    private function faturalar(User $user): array
    {
        $tarihi = fn (Fatura $f): ?string => ($f->odeme_tarihi ?? $f->son_odeme_tarihi)?->toDateString() ?? ($f->hizmet_donemi ? $f->hizmet_donemi.'-01' : null);
        $liste = Fatura::hanenin($user)->with(['saglayici.tur:id,ad', 'kartIslemi.kart:id,ad'])->get()
            ->filter(fn (Fatura $f): bool => $this->bas === null || ($tarihi($f) !== null && $tarihi($f) >= $this->gunler()[0] && $tarihi($f) <= $this->gunler()[1]))
            ->sortBy([fn (Fatura $a, Fatura $b): int => [$tarihi($a), $a->id] <=> [$tarihi($b), $b->id]])->values();
        $odenen = $liste->filter(fn (Fatura $f): bool => $f->durum === FaturaDurumu::Odendi);
        $kartli = $odenen->whereNotNull('kart_islemi_id')->count();

        return [
            ...$this->bolum('faturalar', 'Faturalar',
                [['Ödendi'], ['Fatura', 'kalin' => true], ['Dönem'], ['Son ödeme'], ['Ödeme', 'esnek' => true], ['Tutar', 'sag' => true]],
                $liste->map(function (Fatura $f): array {
                    $odendi = $f->durum === FaturaDurumu::Odendi;

                    return $this->satir([
                        $odendi ? $this->gun($f->odeme_tarihi) : '—',
                        $this->birlestir($f->saglayici?->ad, $f->saglayici?->tur?->ad) ?? 'Fatura',
                        $f->hizmet_donemi ? Donem::etiket($f->hizmet_donemi) : '—',
                        $this->gun($f->son_odeme_tarihi),
                        ! $odendi ? 'Bekliyor' : ($f->kart_islemi_id !== null ? ($f->kartIslemi?->kart?->ad ?? 'Kart') : 'Kartsız'),
                        $this->tl($f->tutar),
                    ], $f->not, soluk: ! $odendi);
                }),
                $this->topla($odenen, 'tutar'), 'Ödenen toplam',
                $kartli > 0 ? "Kartla ödenen {$kartli} fatura kart hareketlerinde sayılır" : null),
            'kurus' => $this->topla($odenen->whereNull('kart_islemi_id'), 'tutar'),
        ];
    }

    /**
     * @param  Collection<int, DuzenliGider>  $liste
     * @return array<string, mixed>
     */
    private function giderBolumu(string $id, string $baslik, Collection $liste): array
    {
        return $this->bolum($id, $baslik,
            [['Tarih'], [$id === 'nakit' ? 'Harcama' : 'Gider', 'kalin' => true], ['Kategori', 'esnek' => true], ['Ödeme yeri', 'esnek' => true], ['Kaydeden'], ['Tutar', 'sag' => true]],
            $liste->map(fn (DuzenliGider $g): array => $this->satir([
                $this->gun($g->tarih),
                $g->aciklama ?: ($id === 'nakit' ? 'Nakit harcama' : 'Gider'),
                $this->kategoriler[$g->kategori_id] ?? 'Kategorisiz',
                match ($g->odeme_yeri) {
                    'ev' => 'Ev nakdi',
                    'banka' => $this->hesaplar[$g->hesap_id] ?? 'Banka',
                    default => '—',
                },
                $this->kullanicilar[$g->olusturan_id] ?? '—',
                $this->tl($g->tutar),
            ], $g->not)),
            $this->topla($liste, 'tutar'));
    }

    /** @return array<string, mixed> */
    private function evNakdi(User $user): array
    {
        return $this->bolum('ev-nakdi', 'Ev nakdi hareketleri', [['Tarih'], ['Hareket', 'kalin' => true], ['Kaydeden'], ['Tutar', 'sag' => true]],
            $this->aralik(EvNakdiHareketi::hanenin($user), 'tarih')->get()->map(function (EvNakdiHareketi $h): array {
                $ekleme = $h->tur === EvNakdiHareketi::EKLEME;

                return $this->satir([
                    $this->gun($h->tarih),
                    $ekleme ? 'Para eklendi' : 'Para çıkarıldı',
                    $this->kullanicilar[$h->olusturan_id] ?? '—',
                    ($ekleme ? '+' : '-').$this->tl($h->tutar),
                ], $h->not);
            }), null, '', 'Evden yapılan harcamalar Nakit harcamalar bölümündedir');
    }

    /** @return array<string, mixed> */
    private function tasarruflar(User $user): array
    {
        $liste = $this->aralik(Tasarruf::hanenin($user), 'tarih')->with(['islem.varlik', 'varlik', 'gun'])->get();

        return $this->bolum('tasarruf', 'Tasarruf',
            [['No'], ['Tarih'], ['Tasarruf', 'kalin' => true], ['Nasıl', 'esnek' => true], ['Hesap', 'esnek' => true], ['Miktar', 'sag' => true], ['Tutar', 'sag' => true]],
            $liste->map(function (Tasarruf $t): array {
                $o = $t->ozet();

                return $this->satir([
                    $o['no'],
                    $this->gun($t->tarih),
                    $o['varlik_ad'] ?? 'Tasarruf',
                    $this->birlestir($o['gun_ad'], match (true) {
                        $o['elden'] => 'evdekinden verildi',
                        $o['hesaba_eklendi'] => 'alındı',
                        default => 'alınıp verildi',
                    }),
                    $this->hesaplar[$o['hesap_id']] ?? '—',
                    $this->miktar($o['miktar'], $o['varlik_birim']),
                    // Evdekinden verilen altında bütçeden para çıkmaz
                    $o['elden'] ? '—' : $this->tl($t->tutar_tl),
                ], $o['not']);
            }),
            $this->topla($liste, 'tutar_tl'));
    }

    /**
     * Portföy işlemleri ve temettüler. Bağlı kayıtlar (aktarım çifti, tasarruf alışı, bankadan ödenen harcama, temettünün
     * yattığı nakit, güne verilen altın) atlanmaz, adlarıyla ayrılır. Genel toplam yazılmaz: alış, satış ve aktarım toplanmaz.
     *
     * @return list<array<string, mixed>>
     */
    private function portfoyIslemleri(User $user): array
    {
        $liste = $this->aralik(Islem::whereIn('hesap_id', array_keys($this->hesaplar)), 'tarih')->with('varlik')->get();
        $tasarruf = Tasarruf::hanenin($user)->whereNotNull('islem_id')->pluck('id', 'islem_id')->all();
        [$temettu, $diger] = $liste->partition(fn (Islem $i): bool => $i->tur === IslemTuru::Temettu);
        $paylar = $this->paylar->bul($temettu);
        $not = fn (Islem $i): ?string => $this->birlestir($i->not, ($i->dahil ?? true) && ! in_array($i->hesap_id, $this->disHesaplar, true) ? null : 'genel toplama dahil değil');

        return [
            $this->bolum('portfoy', 'Portföy işlemleri',
                [['No'], ['Tarih'], ['İşlem', 'kalin' => true], ['Varlık', 'esnek' => true], ['Hesap', 'esnek' => true], ['Miktar', 'sag' => true], ['Birim fiyat', 'sag' => true], ['Komisyon', 'sag' => true], ['Tutar', 'sag' => true]],
                $diger->map(function (Islem $i) use ($tasarruf, $not): array {
                    $tutarli = $i->varlik?->tur?->sabitFiyatli() ?? false; // nakit ve BES'te miktar TL tutarıdır
                    $bedelsiz = $i->tur === IslemTuru::Bedelsiz;

                    return $this->satir([
                        'İ-'.$i->id,
                        $this->gun($i->tarih),
                        $this->islemAdi($i, isset($tasarruf[$i->id])),
                        $this->varlikAdi($i),
                        $this->hesaplar[$i->hesap_id] ?? '—',
                        $tutarli ? '—' : ($bedelsiz ? '%'.Bicim::sayi($i->miktar, 4) : $this->miktar($i->miktar, $i->varlik?->birim)),
                        $tutarli || $i->birim_fiyat === null ? '—' : Bicim::sayi($i->birim_fiyat, 4),
                        $i->komisyon > 0 ? $this->sayi($i->komisyon) : '—',
                        $bedelsiz || (! $tutarli && $i->birim_fiyat === null) ? '—' : $this->sayi($tutarli ? $i->miktar : $i->miktar * $i->birim_fiyat),
                    ], $not($i));
                }), null, '', 'Tutar komisyonsuzdur (miktar × birim fiyat)'),
            $this->bolum('temettu', 'Temettüler',
                [['No'], ['Tarih'], ['Hisse', 'kalin' => true], ['Hesap', 'esnek' => true], ['Lot', 'sag' => true], ['Lot başına', 'sag' => true], ['Stopaj', 'sag' => true], ['Net', 'sag' => true]],
                $temettu->map(fn (Islem $i): array => $this->satir([
                    'İ-'.$i->id,
                    $this->gun($i->tarih),
                    $this->varlikAdi($i),
                    $this->hesaplar[$i->hesap_id] ?? '—',
                    ($paylar[$i->id]['lot'] ?? null) !== null ? Bicim::sayi($paylar[$i->id]['lot']) : '—',
                    ($paylar[$i->id]['hisse_basi'] ?? null) !== null ? Bicim::sayi($paylar[$i->id]['hisse_basi'], 4) : '—',
                    $i->komisyon > 0 ? $this->sayi($i->komisyon) : '—',
                    $this->sayi($i->miktar),
                ], $not($i))),
                $temettu->sum(fn (Islem $i): int => (int) round($i->miktar * 100)), 'Net toplam'),
        ];
    }

    private function islemAdi(Islem $i, bool $tasarruf): string
    {
        $giris = $i->tur !== IslemTuru::Satis;
        $nakit = $i->varlik?->tur === VarlikTuru::Nakit;

        return match (true) {
            $i->bag_turu === 'temettu' => 'Temettü yattı',
            $i->bag_turu === 'harcama' => 'Harcama ödendi',
            $i->bag_turu === 'gun' => 'Güne verildi',
            $i->aktarim_kodu !== null => $giris ? 'Aktarım, giriş' : 'Aktarım, çıkış',
            $tasarruf => 'Alış (tasarruf)',
            $nakit && $i->tur === IslemTuru::Alis => 'Nakit girişi',
            $nakit && $i->tur === IslemTuru::Satis => 'Nakit çıkışı',
            default => $i->tur->etiket(),
        };
    }

    /** Hisse ve fonda kod, öbürlerinde ad (Gram altın, ABD doları) */
    private function varlikAdi(Islem $i): string
    {
        $v = $i->varlik;

        return $v === null ? '—' : (in_array($v->tur, [VarlikTuru::Hisse, VarlikTuru::Fon, VarlikTuru::Kripto], true) ? $v->kod : $v->ad);
    }

    /**
     * Açılan borç / alacaklar ve kısmi ödemeleri; "Kalan" o hareketten sonraki borçtur.
     *
     * @return array<string, mixed>
     */
    private function borclar(User $user): array
    {
        $hareketler = Borc::hanenin($user)->with('odemeler')->get()->flatMap(function (Borc $b): array {
            $borc = $b->yon === Borc::BORC;
            $kalan = Kurus::kurus($b->tutar);
            $liste = [['tarih' => $b->tarih, 'sira' => [$b->id, 0], 'h' => $borc ? 'Borç alındı' : 'Alacak verildi', 'kisi' => $b->kisi, 'kalan' => $kalan, 'tutar' => $b->tutar,
                'not' => $this->birlestir($b->vade ? 'vade '.$b->vade->format('d.m.Y') : null, $b->not)]];
            foreach ($b->odemeler->sortBy([['tarih', 'asc'], ['id', 'asc']]) as $o) {
                /** @var BorcOdemesi $o */
                $kalan -= Kurus::kurus($o->tutar);
                $liste[] = ['tarih' => $o->tarih, 'sira' => [$b->id, $o->id], 'h' => $borc ? 'Borç ödemesi' : 'Tahsilat', 'kisi' => $b->kisi, 'kalan' => $kalan, 'tutar' => $o->tutar, 'not' => $o->not];
            }

            return $liste;
        })->filter(fn (array $h): bool => $this->bas === null || $h['tarih']->betweenIncluded(...array_map(Carbon::parse(...), $this->gunler())))
            ->sortBy([fn (array $a, array $b): int => [$a['tarih']->toDateString(), $a['sira']] <=> [$b['tarih']->toDateString(), $b['sira']]]);

        return $this->bolum('borclar', 'Borç ve alacak',
            [['Tarih'], ['Kişi', 'kalin' => true], ['Hareket'], ['Kalan', 'sag' => true], ['Tutar', 'sag' => true]],
            $hareketler->map(fn (array $h): array => $this->satir([$this->gun($h['tarih']), $h['kisi'], $h['h'], $this->kurus($h['kalan']), $this->tl($h['tutar'])], $h['not'])),
            null, '', 'Gelir ve gidere katılmaz');
    }

    /** @return array<string, mixed> */
    private function zekat(User $user): array
    {
        $liste = $this->aralik(ZekatOdemesi::hanenin($user), 'tarih')->get();

        return $this->bolum('zekat', 'Zekât ödemeleri', [['Tarih'], ['Kime', 'kalin' => true], ['Kişi'], ['Tutar', 'sag' => true]],
            $liste->map(fn (ZekatOdemesi $o): array => $this->satir([$this->gun($o->tarih), $o->alici ?: 'Zekât', $this->uyeler[$o->uye_id] ?? '—', $this->tl($o->tutar)], $o->not)),
            $this->topla($liste, 'tutar'), 'Toplam', 'Gelir ve gidere katılmaz');
    }

    /** @return array<string, mixed> */
    private function silinenler(User $user): array
    {
        $liste = SilinenKaydi::gorunur($user)
            ->when($this->bas !== null, fn (Builder $q) => $q->whereBetween('silindi_at', [Donem::ilkGun($this->bas), Donem::sonGun($this->bit)->endOfDay()]))
            ->orderBy('silindi_at')->orderBy('id')->get();

        return $this->bolum('silinenler', 'Silinenler',
            [['Silindi'], ['Kayıt', 'kalin' => true], ['Tür', 'esnek' => true], ['Yapan', 'esnek' => true], ['Silen', 'esnek' => true], ['Tutar', 'sag' => true]],
            $liste->map(fn (SilinenKaydi $k): array => $this->satir([
                $this->gun($k->silindi_at),
                $k->baslik,
                SilinenKaydi::TURLER[$k->tur] ?? $k->tur,
                $k->olusturan_ad ?? '—',
                $k->silen_ad ?? '—',
                $this->tl($k->tutar),
            ], $k->neden, cizili: true)),
            null, '', 'Silindiği güne göre; toplamlara girmez');
    }

    /**
     * @param  list<array<int|string, mixed>>  $sutunlar
     * @param  Collection<int, array<string, mixed>>  $satirlar
     * @return array<string, mixed>
     */
    private function bolum(string $id, string $baslik, array $sutunlar, Collection $satirlar, ?int $kurus = null, string $etiket = 'Toplam', ?string $aciklama = null): array
    {
        return [
            'id' => $id,
            'baslik' => $baslik,
            'aciklama' => $aciklama,
            'sutunlar' => array_map(fn (array $s): array => ['ad' => $s[0], 'sag' => $s['sag'] ?? false, 'kalin' => $s['kalin'] ?? false, 'esnek' => ($s['esnek'] ?? false) || ($s['kalin'] ?? false)], $sutunlar),
            'satirlar' => $satirlar->values()->all(),
            'toplam' => $kurus === null ? null : ['etiket' => $etiket, 'tutar' => $this->kurus($kurus), 'kurus' => $kurus],
            'kurus' => $kurus ?? 0,
        ];
    }

    /**
     * @param  list<string>  $hucreler
     * @return array{h: list<string>, not: ?string, soluk: bool, cizili: bool}
     */
    private function satir(array $hucreler, ?string $not = null, bool $soluk = false, bool $cizili = false): array
    {
        return ['h' => $hucreler, 'not' => trim((string) $not) ?: null, 'soluk' => $soluk, 'cizili' => $cizili];
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $sorgu
     * @return Builder<T>
     */
    private function aralik(Builder $sorgu, string $kolon): Builder
    {
        return $sorgu->when($this->bas !== null, fn (Builder $q) => $q->whereBetween($kolon, $this->gunler()))->orderBy($kolon)->orderBy('id');
    }

    /** @return array{0: string, 1: string} dönemin ilk ve son günü */
    private function gunler(): array
    {
        return [Donem::ilkGun($this->bas)->toDateString(), Donem::sonGun($this->bit)->toDateString()];
    }

    private function tamYil(): bool
    {
        return $this->bas !== null && str_ends_with($this->bas, '-01') && $this->bit === substr($this->bas, 0, 4).'-12';
    }

    private function donemEtiketi(): string
    {
        return match (true) {
            $this->bas === null => 'Bütün kayıtlar',
            $this->tamYil() => substr($this->bas, 0, 4).' yılı',
            $this->bas === $this->bit => Donem::etiket($this->bas),
            default => Donem::etiket($this->bas).' – '.Donem::etiket($this->bit),
        };
    }

    private function gun(?CarbonInterface $tarih): string
    {
        return $tarih?->format('d.m.Y') ?? '—';
    }

    /**
     * @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $liste
     */
    private function topla(Collection $liste, string $kolon): int
    {
        return $liste->sum(fn ($kayit): int => Kurus::kurus($kayit->getAttribute($kolon)));
    }

    private function tl(string|float|null $tutar): string
    {
        return $tutar === null ? '—' : $this->kurus(Kurus::kurus($tutar));
    }

    private function kurus(int $kurus): string
    {
        return $this->sayi($kurus / 100);
    }

    /** TL tutar: uygulama kuralı, en çok 1 ondalık (gereksiz sıfır yok) */
    private function sayi(float $tl): string
    {
        return Bicim::sayi(round($tl, 1) ?: 0.0, 1);
    }

    private function miktar(?float $miktar, ?string $birim): string
    {
        return $miktar === null ? '—' : trim(Bicim::sayi($miktar).' '.($birim ?? ''));
    }

    private function birlestir(?string ...$parcalar): ?string
    {
        return implode(', ', array_filter($parcalar, fn (?string $p): bool => $p !== null && trim($p) !== '')) ?: null;
    }
}
