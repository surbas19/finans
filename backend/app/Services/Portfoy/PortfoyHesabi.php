<?php

namespace App\Services\Portfoy;

use App\Enums\VarlikTuru;
use App\Models\FiyatGecmisi;
use App\Models\Hesap;
use App\Models\Islem;
use App\Models\PozisyonAyari;
use App\Models\User;
use App\Models\Varlik;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Portföy hesabının TEK yeri: miktar, ağırlıklı ortalama maliyet, gerçekleşen / gerçekleşmemiş kâr-zarar,
 * TL değerleme (USD fiyatlılar USD/TRY alışıyla). Maliyeti bilinmeyen kalem sıfır maliyet sayılmaz.
 * Nakit ve bireysel emeklilikte birim 1 TL'dir; BES'in "güncel tutar" kaydı pozisyonu baştan kurar (Pozisyon).
 * Hisse temettüsü satırda `temettu` (net), bedelsiz adedi artırır (maliyet aynı); ikisi de Pozisyon'da işlenir.
 */
class PortfoyHesabi
{
    /**
     * Kullanıcının görebildiği hesaplar (kendisi + hanesi), istenirse tek hesap.
     *
     * @return Builder<Hesap>
     */
    private function hesaplar(User $user, ?int $hesapId): Builder
    {
        return Hesap::erisilebilir($user)->with('user:id,ad,profil_resmi')->when($hesapId, fn ($q) => $q->whereKey($hesapId))->orderBy('sira')->orderBy('id');
    }

    /**
     * Genel toplama ve zekâta dahil OLMAYAN yatırım satırları ("hesap_id-varlik_id" anahtarlı). Hesabın tamamı genel
     * toplam dışıysa satır ayarı geçersizdir: hesabın kendi toplamında bütün satırları sayılır.
     *
     * @param  iterable<int>  $hesapIdleri
     * @return array<string, true>
     */
    private function haricCiftler(iterable $hesapIdleri): array
    {
        $haric = [];
        PozisyonAyari::whereIn('hesap_id', collect($hesapIdleri)->all())->where('dahil', false)
            ->whereIn('hesap_id', Hesap::toplamaDahil()->select('id'))->get(['hesap_id', 'varlik_id'])
            ->each(function (PozisyonAyari $a) use (&$haric): void {
                $haric[$a->hesap_id.'-'.$a->varlik_id] = true;
            });

        return $haric;
    }

    /**
     * Bütün hesaplar (genel toplam) ya da tek hesap. Satırdaki `dahil`, burada verilen toplama girip girmediğidir. Genel
     * toplama dahil olmayan hesabın (`hesaplar.toplama_dahil` = false) satırları genel toplama girmez (`hesap_dahil` =
     * false), ama hesabın kendi toplamı ve tek hesap görünümü tam hesaplanır.
     *
     * @return array<string, mixed>
     */
    public function hesapla(User $user, ?int $hesapId = null): array
    {
        $hesaplar = $this->hesaplar($user, $hesapId)->get();
        /** @var array<int, true> $toplamDisi Genel toplama dahil olmayan hesaplar */
        $toplamDisi = $hesaplar->where('toplama_dahil', false)->mapWithKeys(fn (Hesap $h): array => [$h->id => true])->all();
        // Tek hesap görünümünde toplam hesabın kendisidir: ayrım yapılmaz
        $disHesap = $hesapId === null ? $toplamDisi : [];
        // Hesaptaki bütün işlemler: hanede eşin girdiği işlem de sayılır
        $islemler = self::sirala(
            Islem::whereIn('hesap_id', $hesaplar->modelKeys())->sayilan()
                ->with('varlik.fiyat')
                ->get()
        );
        $usd = $this->usdKuru();
        $haric = $this->haricCiftler($hesaplar->modelKeys());

        /** @var array<string, Pozisyon> $pozisyonlar */
        $pozisyonlar = [];
        /** @var array<int, Varlik> $varliklar */
        $varliklar = [];
        foreach ($islemler as $islem) {
            $anahtar = $islem->hesap_id.'-'.$islem->varlik_id;
            $pozisyonlar[$anahtar] ??= new Pozisyon($islem->hesap_id, $islem->varlik_id);
            $varliklar[$islem->varlik_id] = $islem->varlik;
            try {
                $pozisyonlar[$anahtar]->uygula($islem);
            } catch (YetersizMiktar) {
                // Kayıtlar girişte doğrulanır; buraya düşen bozuk satış hesaba katılmaz.
            }
        }

        $satirlar = collect($pozisyonlar)->map(fn (Pozisyon $p, string $anahtar): array => [
            ...$this->degerle($p, $varliklar[$p->varlikId], $usd),
            'dahil' => ! isset($haric[$anahtar]) && ! isset($disHesap[$p->hesapId]),
            'hesap_dahil' => ! isset($toplamDisi[$p->hesapId]),
        ])->values();
        $acik = $satirlar->filter(fn (array $s): bool => $s['miktar'] > Pozisyon::EPS)->values();
        // Genel toplam, hesap toplamı, dağılım ve varlık toplamı yalnızca dahil olan satırlardan; hariç satır listede kalır
        $dahilSatirlar = $satirlar->where('dahil', true)->values();
        $acikDahil = $acik->where('dahil', true)->values();
        // Hesabın kendi toplamı: satır düzeyinde hariç tutulanlar düşer; genel toplam dışı hesap bütün satırlarıyla sayılır
        $kendi = fn (Collection $liste, Hesap $h): Collection => $liste->where('hesap_id', $h->id)
            ->reject(fn (array $s): bool => isset($haric[$s['hesap_id'].'-'.$s['varlik']['id']]));

        return [
            'usd_kuru' => $usd,
            'toplam' => self::topla($dahilSatirlar),
            'hesaplar' => $hesaplar->map(fn (Hesap $h): array => [
                ...$h->ozet(),
                ...self::topla($kendi($satirlar, $h)),
                'varlik_sayisi' => $kendi($acik, $h)->count(),
                'dagilim' => $this->dagilim($kendi($acik, $h)),
            ])->values(),
            'dagilim' => $this->dagilim($acikDahil),
            'varliklar' => $this->varlikBazinda(array_filter(array_diff_key($pozisyonlar, $haric), fn (Pozisyon $p): bool => ! isset($disHesap[$p->hesapId])), $varliklar, $usd),
            'pozisyonlar' => $acik->sortBy([
                fn (array $a, array $b): int => (int) $b['dahil'] <=> (int) $a['dahil'],
                fn (array $a, array $b): int => ($b['deger'] ?? -1) <=> ($a['deger'] ?? -1),
            ])->values(),
        ];
    }

    /**
     * Günlük değer / maliyet / kâr-zarar serisi; işlemler ve fiyat_gecmisi kapanışlarıyla geriye dönük hesaplanır.
     *
     * Kapanışı olmayan gün (hafta sonu, tatil) önceki kapanışı kullanır. Hiç kapanış yoksa o güne kadarki son işlem
     * fiyatı (TL) kullanılır; o da yoksa pozisyon değere katılmaz. İkisinde de nokta `eksik` işaretlenir.
     * Bugünün noktası güncel fiyatlarla hesaplanır (özetteki toplamla aynı). Maliyet ve K/Z yalnızca maliyeti
     * bilinen kısımdandır (kz gerçekleşmemiş; gerceklesen o güne kadarki satışların birikimli K/Z'si + alınan temettü).
     * 400 günden uzun aralık haftalık (pazar + son gün) örneklenir.
     *
     * @return list<array{tarih: string, deger: float, maliyet: float, kz: float, gerceklesen: float, eksik: bool}>
     */
    public function gecmis(User $user, ?int $hesapId, CarbonInterface $baslangic, CarbonInterface $bitis): array
    {
        // Genel toplama dahil olmayan hesap yalnız kendi serisinde (hesap seçiliyken) sayılır
        $hesapIdleri = $this->hesaplar($user, $hesapId)->when($hesapId === null, fn (Builder $q) => $q->toplamaDahil())->pluck('id');
        $haric = $this->haricCiftler($hesapIdleri);
        // Genel toplama dahil olmayan satırların işlemleri seriye alınmaz (grafik toplamla tutarlı)
        $islemler = self::sirala(
            Islem::whereIn('hesap_id', $hesapIdleri)->sayilan()->with('varlik.fiyat')->get()
                ->reject(fn (Islem $i): bool => isset($haric[$i->hesap_id.'-'.$i->varlik_id]))
        );
        if ($islemler->isEmpty()) {
            return [];
        }

        $bas = max($baslangic->toDateString(), $islemler->first()->tarih->toDateString());
        $son = $bitis->toDateString();
        if ($bas > $son) {
            return [];
        }

        /** @var array<int, Varlik> $varliklar */
        $varliklar = $islemler->pluck('varlik', 'varlik_id')->all();
        $usdVarlik = collect($varliklar)->contains(fn (Varlik $v): bool => $v->para_birimi === 'USD')
            ? Varlik::where('tur', VarlikTuru::Doviz->value)->where('kod', 'USD')->with('fiyat')->first()
            : null;
        $idler = array_keys($varliklar);
        if ($usdVarlik) {
            $idler[] = $usdVarlik->id;
        }

        [$sonKapanis, $gunluk] = $this->kapanislar($idler, $bas, $son);
        $bugun = now()->toDateString();
        $guncelUsd = $usdVarlik?->fiyat?->fiyat;
        $haftalik = Carbon::parse($bas)->diffInDays(Carbon::parse($son)) > 400;

        /** @var array<string, Pozisyon> $pozisyonlar */
        $pozisyonlar = [];
        /** @var array<int, float> $islemFiyati */
        $islemFiyati = [];
        $noktalar = [];
        $i = 0;
        $sayi = $islemler->count();

        for ($gun = Carbon::parse($bas); $gun->toDateString() <= $son; $gun->addDay()) {
            $tarih = $gun->toDateString();
            while ($i < $sayi && $islemler[$i]->tarih->toDateString() <= $tarih) {
                $islem = $islemler[$i++];
                $anahtar = $islem->hesap_id.'-'.$islem->varlik_id;
                $pozisyonlar[$anahtar] ??= new Pozisyon($islem->hesap_id, $islem->varlik_id);
                try {
                    $pozisyonlar[$anahtar]->uygula($islem);
                } catch (YetersizMiktar) {
                    // hesapla() ile aynı: bozuk satış hesaba katılmaz.
                }
                if ($islem->birim_fiyat !== null) {
                    $islemFiyati[$islem->varlik_id] = (float) $islem->birim_fiyat;
                }
            }
            foreach ($gunluk[$tarih] ?? [] as $varlikId => $kapanis) {
                $sonKapanis[$varlikId] = $kapanis;
            }
            if ($haftalik && ! $gun->isSunday() && $tarih !== $son) {
                continue;
            }

            $bugunMu = $tarih === $bugun;
            $usd = ($bugunMu ? $guncelUsd : null)
                ?? ($usdVarlik ? ($sonKapanis[$usdVarlik->id] ?? null) : null)
                ?? $guncelUsd;
            $deger = $maliyet = $kz = $gerceklesen = 0.0;
            $eksik = false;
            foreach ($pozisyonlar as $p) {
                // Temettü günü hisse fiyatı düşer, nakit eklenir: temettü de gerçekleşen getiriye sayılır
                $gerceklesen += $p->gerceklesen + $p->temettu;
                $miktar = $p->miktar();
                if ($miktar <= Pozisyon::EPS) {
                    continue;
                }
                $varlik = $varliklar[$p->varlikId];
                $fiyat = ($bugunMu ? self::tlFiyat($varlik, $usd) : null)
                    ?? self::kapanisTl($varlik, $sonKapanis[$varlik->id] ?? null, $usd);
                if ($fiyat === null) {
                    $eksik = true;
                    $fiyat = $islemFiyati[$varlik->id] ?? null;
                    if ($fiyat === null) {
                        continue;
                    }
                }
                $deger += $miktar * $fiyat;
                if ($p->miktarBilinen > Pozisyon::EPS) {
                    $maliyet += $p->maliyetBilinen;
                    $kz += $p->miktarBilinen * $fiyat - $p->maliyetBilinen;
                }
            }

            $noktalar[] = [
                'tarih' => $tarih,
                'deger' => round($deger, 2),
                'maliyet' => round($maliyet, 2),
                'kz' => round($kz, 2),
                'gerceklesen' => round($gerceklesen, 2),
                'eksik' => $eksik,
            ];
        }

        return $noktalar;
    }

    /**
     * Aralıktan önceki son kapanış (ileri taşımak için) ve aralıktaki kapanışlar.
     *
     * @param  list<int>  $idler
     * @return array{0: array<int, float>, 1: array<string, array<int, float>>}
     */
    private function kapanislar(array $idler, string $bas, string $son): array
    {
        $onceki = FiyatGecmisi::query()
            ->joinSub(
                FiyatGecmisi::selectRaw('varlik_id as vid, max(tarih) as son_tarih')
                    ->whereIn('varlik_id', $idler)->where('tarih', '<', $bas)->groupBy('varlik_id'),
                'onceki',
                fn ($j) => $j->on('fiyat_gecmisi.varlik_id', '=', 'onceki.vid')->on('fiyat_gecmisi.tarih', '=', 'onceki.son_tarih'),
            )
            ->pluck('fiyat_gecmisi.kapanis', 'fiyat_gecmisi.varlik_id')
            ->map(fn ($k): float => (float) $k)->all();

        $gunluk = [];
        FiyatGecmisi::whereIn('varlik_id', $idler)->whereBetween('tarih', [$bas, $son])
            ->get(['varlik_id', 'tarih', 'kapanis'])
            ->each(function (FiyatGecmisi $s) use (&$gunluk): void {
                $gunluk[$s->tarih->toDateString()][$s->varlik_id] = (float) $s->kapanis;
            });

        return [$onceki, $gunluk];
    }

    /**
     * Varlığın o günkü TL fiyatı: bugün güncel fiyat, geçmiş günde o güne kadarki son kapanış; bilinmiyorsa null.
     */
    public function gunFiyati(Varlik $varlik, CarbonInterface $tarih): ?float
    {
        if ($tarih->isToday()) {
            return self::tlFiyat($varlik->loadMissing('fiyat'), $this->usdKuru());
        }
        $kapanis = function (?int $varlikId) use ($tarih): ?float {
            $deger = $varlikId === null ? null : FiyatGecmisi::where('varlik_id', $varlikId)->where('tarih', '<=', $tarih->toDateString())
                ->orderByDesc('tarih')->value('kapanis');

            return $deger === null ? null : (float) $deger;
        };
        $usd = $varlik->para_birimi === 'USD'
            ? $kapanis(Varlik::where('tur', VarlikTuru::Doviz->value)->where('kod', 'USD')->value('id'))
            : null;

        return self::kapanisTl($varlik, $kapanis($varlik->id), $usd);
    }

    private static function kapanisTl(Varlik $varlik, ?float $kapanis, ?float $usd): ?float
    {
        if ($varlik->tur->sabitFiyatli()) {
            return 1.0;
        }
        if ($kapanis === null) {
            return null;
        }

        return match ($varlik->para_birimi) {
            'TRY' => $kapanis,
            'USD' => $usd ? $kapanis * $usd : null,
            default => null,
        };
    }

    /**
     * Bir hesap + varlığın işlemleri tarih sırasıyla uygulanabiliyor mu (satış eldekinden fazla değil mi).
     *
     * @param  Collection<int, Islem>  $islemler
     *
     * @throws YetersizMiktar
     */
    public function dogrula(Collection $islemler): void
    {
        $pozisyon = new Pozisyon(0, 0);
        foreach (self::sirala($islemler) as $islem) {
            $pozisyon->uygula($islem);
        }
    }

    /**
     * Bir hesap + varlığın verilen günün sonundaki durumu (o güne kadarki bütün işlemler).
     *
     * @param  Collection<int, Islem>  $islemler
     */
    public function gunSonu(Collection $islemler, int $hesapId, int $varlikId, CarbonInterface $tarih): Pozisyon
    {
        $pozisyon = new Pozisyon($hesapId, $varlikId);
        foreach (self::sirala($islemler) as $islem) {
            if ($islem->tarih->toDateString() > $tarih->toDateString()) {
                break;
            }
            try {
                $pozisyon->uygula($islem);
            } catch (YetersizMiktar) {
                // kayıtlar girişte doğrulanır
            }
        }

        return $pozisyon;
    }

    /**
     * Tarih, aynı günde kayıt sırası (yeni kayıt — id'siz — günün sonunda).
     *
     * @param  Collection<int, Islem>  $islemler
     * @return Collection<int, Islem>
     */
    public static function sirala(Collection $islemler): Collection
    {
        return $islemler->sortBy([
            fn (Islem $a, Islem $b): int => $a->tarih->toDateString() <=> $b->tarih->toDateString(),
            fn (Islem $a, Islem $b): int => ($a->id ?? PHP_INT_MAX) <=> ($b->id ?? PHP_INT_MAX),
        ])->values();
    }

    public function usdKuru(): ?float
    {
        $usd = Varlik::where('tur', VarlikTuru::Doviz->value)->where('kod', 'USD')->with('fiyat')->first();

        return $usd?->fiyat?->fiyat;
    }

    /**
     * Varlığın TL fiyatı (USD fiyatlıysa kurla çevrilir); fiyat ya da kur yoksa null.
     */
    public static function tlFiyat(Varlik $varlik, ?float $usd): ?float
    {
        if ($varlik->tur->sabitFiyatli()) {
            return 1.0; // nakit, bireysel emeklilik: miktar = TL tutarı
        }
        $fiyat = $varlik->fiyat?->fiyat;
        if ($fiyat === null) {
            return null;
        }

        return match ($varlik->para_birimi) {
            'TRY' => $fiyat,
            'USD' => $usd ? $fiyat * $usd : null,
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function degerle(Pozisyon $p, Varlik $varlik, ?float $usd): array
    {
        $fiyatTl = self::tlFiyat($varlik, $usd);
        $kur = $varlik->para_birimi === 'USD' ? $usd : 1.0;
        $miktar = $p->miktar();
        $deger = $fiyatTl !== null ? $miktar * $fiyatTl : null;
        $kz = $fiyatTl !== null && $p->miktarBilinen > Pozisyon::EPS ? $p->miktarBilinen * $fiyatTl - $p->maliyetBilinen : null;
        $dunku = $varlik->fiyat?->dunkuFiyat();
        $gunluk = $dunku !== null && $kur ? $miktar * ($varlik->fiyat->fiyat - $dunku) * $kur : null;

        return [
            'hesap_id' => $p->hesapId ?: null,
            'varlik' => $varlik->ozet(),
            'miktar' => round($miktar, 8),
            'maliyeti_bilinmeyen_miktar' => round($p->miktarBilinmeyen, 8),
            'ortalama_maliyet' => self::yuvarla($p->ortalamaMaliyet(), 4),
            'maliyet' => $kz !== null ? round($p->maliyetBilinen, 2) : null,
            'fiyat_tl' => self::yuvarla($fiyatTl, 4),
            'deger' => self::yuvarla($deger, 2),
            'kz' => self::yuvarla($kz, 2),
            'kz_yuzde' => $kz !== null && $p->maliyetBilinen > 0 ? round($kz / $p->maliyetBilinen * 100, 2) : null,
            'gunluk_degisim' => self::yuvarla($gunluk, 2),
            'gerceklesen_kz' => $p->satisVar ? round($p->gerceklesen, 2) : null,
            'gerceklesen_kz_eksik' => $p->gerceklesenEksik,
            'temettu' => $p->temettu > 0 ? round($p->temettu, 2) : null,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $satirlar
     * @return array<string, mixed>
     */
    private static function topla(Collection $satirlar): array
    {
        $acik = $satirlar->filter(fn (array $s): bool => $s['miktar'] > Pozisyon::EPS);
        $maliyet = (float) $acik->whereNotNull('kz')->sum('maliyet');
        $kz = (float) $acik->whereNotNull('kz')->sum('kz');
        // Günlük yüzde: değişim / dünkü değer. Dünkü fiyatı bilinen satırlar ve sabit fiyatlılar (nakit, BES: değişim 0,
        // dünkü değer = bugünkü) sayılır; dünkü fiyatı bilinmeyen satır paydaya da girmez (uydurulmaz)
        $gunlukluler = $acik->filter(fn (array $s): bool => $s['deger'] !== null
            && ($s['gunluk_degisim'] !== null || ($s['varlik']['kaynak'] ?? null) === 'sabit'));
        $gunluk = (float) $gunlukluler->sum(fn (array $s): float => $s['gunluk_degisim'] ?? 0);
        $dunku = (float) $gunlukluler->sum(fn (array $s): float => $s['deger'] - ($s['gunluk_degisim'] ?? 0));

        return [
            'deger' => round((float) $acik->sum(fn (array $s): float => $s['deger'] ?? 0), 2),
            'maliyet' => round($maliyet, 2),
            'kz' => round($kz, 2),
            'kz_yuzde' => $maliyet > 0 ? round($kz / $maliyet * 100, 2) : null,
            'gunluk_degisim' => round((float) $acik->sum(fn (array $s): float => $s['gunluk_degisim'] ?? 0), 2),
            'gunluk_yuzde' => $dunku > 0 ? round($gunluk / $dunku * 100, 2) : null,
            'gerceklesen_kz' => round((float) $satirlar->sum(fn (array $s): float => $s['gerceklesen_kz'] ?? 0), 2),
            // Satılmış (kapalı) hisselerin temettüsü de sayılır
            'temettu' => round((float) $satirlar->sum(fn (array $s): float => $s['temettu'] ?? 0), 2),
            'fiyatsiz' => $acik->whereNull('deger')->count(),
            'maliyeti_eksik' => $acik->contains(fn (array $s): bool => $s['maliyeti_bilinmeyen_miktar'] > 0),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $acik
     * @return list<array{tur: string, etiket: string, deger: float}>
     */
    private function dagilim(Collection $acik): array
    {
        return $acik->groupBy(fn (array $s): string => $s['varlik']['tur'])
            ->map(fn (Collection $grup, string $tur): array => [
                'tur' => $tur,
                'etiket' => VarlikTuru::from($tur)->etiket(),
                'deger' => round((float) $grup->sum(fn (array $s): float => $s['deger'] ?? 0), 2),
            ])
            ->filter(fn (array $d): bool => $d['deger'] > 0)
            ->sortByDesc('deger')->values()->all();
    }

    /**
     * Aynı varlık bütün hesaplarda toplanır (ör. toplam gram altın).
     *
     * @param  array<string, Pozisyon>  $pozisyonlar
     * @param  array<int, Varlik>  $varliklar
     * @return list<array<string, mixed>>
     */
    private function varlikBazinda(array $pozisyonlar, array $varliklar, ?float $usd): array
    {
        $toplam = [];
        foreach ($pozisyonlar as $p) {
            $t = $toplam[$p->varlikId] ??= new Pozisyon(0, $p->varlikId);
            $t->miktarBilinen += $p->miktarBilinen;
            $t->maliyetBilinen += $p->maliyetBilinen;
            $t->miktarBilinmeyen += $p->miktarBilinmeyen;
            $t->gerceklesen += $p->gerceklesen;
            $t->gerceklesenEksik = $t->gerceklesenEksik || $p->gerceklesenEksik;
            $t->satisVar = $t->satisVar || $p->satisVar;
            $t->temettu += $p->temettu;
        }

        return collect($toplam)
            ->map(fn (Pozisyon $p): array => [
                ...$this->degerle($p, $varliklar[$p->varlikId], $usd),
                'dahil' => true,
                'hesap_sayisi' => collect($pozisyonlar)->filter(fn (Pozisyon $x): bool => $x->varlikId === $p->varlikId && $x->miktar() > Pozisyon::EPS)->count(),
            ])
            ->filter(fn (array $s): bool => $s['miktar'] > Pozisyon::EPS)
            ->sortByDesc(fn (array $s): float => $s['deger'] ?? -1)
            ->values()->all();
    }

    private static function yuvarla(?float $deger, int $hane): ?float
    {
        return $deger === null ? null : round($deger, $hane);
    }
}
