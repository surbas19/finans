<?php

namespace App\Services\Portfoy;

use App\Enums\IslemTuru;
use App\Enums\VarlikTuru;
use App\Models\DuzenliGider;
use App\Models\Hesap;
use App\Models\Islem;
use App\Models\PozisyonAyari;
use App\Models\Tasarruf;
use App\Models\TemettuPlani;
use App\Services\Aile\NakitKaynaklari;
use App\Support\Bicim;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Girilmiş işlemi olduğu gibi (tarih, miktar, fiyat, not, dahil durumu) hanedeki başka hesaba taşır; yeni kayıt yazılmaz,
 * işlemin hesabı değişir. `PozisyonAktarimi`ndan farkı: o, varlığı bugünkü ortalama maliyetle yeni satış / alış yazarak
 * aktarır; bu, yanlış hesaba girilen kaydı düzeltir. Bağlı kayıtlar birlikte gider:
 * - temettü: hisse satırı ve hesaba eklenen nakit (yatan plan da);
 * - bireysel emeklilik: tutar kayıtları birbirinin yerine geçtiğinden hesaptakilerin hepsi;
 * - aktarım: hedefteki alış(lar), yani aktarımın hedefi değişir (çıktığı hesap değişmez);
 * - nakit harcama ve güne verilen: Bütçe'deki gider / tasarruf kaydının hesabı da; tasarruf alışında da.
 * Eski ve yeni hesapta satış kuralı (elde olandan fazla satış yok) yeniden denetlenir. Eski hesaptaki bir çıkış ya da
 * temettü bu alışa dayanıyorsa kayıt aynen taşınamaz (`KaynaktaDayanakVar`); elde kalan miktar aktarılabilir (`kalan`).
 */
class IslemTasima
{
    public function __construct(private PortfoyHesabi $portfoy, private NakitKaynaklari $kaynaklar) {}

    /**
     * İşlemle birlikte taşınacak kayıtlar (kendisi dahil).
     *
     * @return Collection<int, Islem>
     *
     * @throws ValidationException
     */
    public function grup(Islem $islem): Collection
    {
        if ($islem->tur === IslemTuru::Deger) {
            return Islem::where('hesap_id', $islem->hesap_id)->where('varlik_id', $islem->varlik_id)->get();
        }
        if ($islem->aktarim_kodu === null) {
            return collect([$islem]);
        }
        $esler = Islem::where('aktarim_kodu', $islem->aktarim_kodu)->get();
        if ($islem->bag_turu === 'temettu') {
            return $esler;
        }
        if ($islem->tur === IslemTuru::Satis) {
            throw ValidationException::withMessages(['hedef_hesap_id' => 'Aktarımın çıktığı hesap değiştirilemez; aktarımı silip doğru hesaptan yeniden aktarın.']);
        }

        return $esler->filter(fn (Islem $i): bool => $i->tur !== IslemTuru::Satis)->values();
    }

    /**
     * @return int taşınan kayıt sayısı
     *
     * @throws ValidationException
     */
    public function tasi(Islem $islem, Hesap $hedef): int
    {
        $grup = $this->grup($islem);
        $kaynak = $islem->hesap;
        if ($kaynak->id === $hedef->id) {
            throw ValidationException::withMessages(['hedef_hesap_id' => 'İşlem zaten bu hesapta.']);
        }
        $cikis = $this->aktarimCikisi($islem);
        if ($cikis?->hesap_id === $hedef->id) {
            throw ValidationException::withMessages(['hedef_hesap_id' => 'Bu varlık zaten o hesaptan aktarıldı; geri almak için aktarımı silin.']);
        }

        $idler = $grup->pluck('id')->all();
        /** @var list<int> $yeniVarliklar Hedefte daha önce hiç kaydı olmayan varlıklar */
        $yeniVarliklar = [];
        foreach ($grup->groupBy('varlik_id') as $varlikId => $tasinan) {
            $hedefteki = Islem::where('hesap_id', $hedef->id)->where('varlik_id', $varlikId)->get();
            if ($hedefteki->isEmpty()) {
                $yeniVarliklar[] = (int) $varlikId;
            } elseif ($tasinan->first()->varlik->tur === VarlikTuru::Bes) {
                throw ValidationException::withMessages(['hedef_hesap_id' => "\"{$hedef->ad}\" hesabında zaten bireysel emeklilik var; tutarlar birbirinin yerine geçerdi."]);
            }
            $this->denetle($hedefteki->concat($tasinan), fn (YetersizMiktar $e): string => match (true) {
                ! in_array($e->islem->id, $idler, true) => "Bu işlem taşınırsa \"{$hedef->ad}\" hesabındaki ".self::kayit($e),
                $e->islem->tur->hisseOlayi() => "\"{$hedef->ad}\" hesabında o tarihte bu hisse yok; önce hissenin alışını taşıyın.",
                default => "\"{$hedef->ad}\" hesabında o tarihte yeterli miktar yok (elde olan: ".Bicim::sayi(max(0, $e->eldeki)).').',
            });
            $this->denetle(Islem::where('hesap_id', $kaynak->id)->where('varlik_id', $varlikId)->whereNotIn('id', $idler)->get(),
                fn (YetersizMiktar $e): string => "\"{$kaynak->ad}\" hesabındaki {$e->islem->tarih->format('d.m.Y')} tarihli ".self::kayitAdi($e->islem).' bu kayda dayanıyor; kayıt aynen taşınamaz.',
                KaynaktaDayanakVar::class);
        }

        DB::transaction(function () use ($grup, $idler, $kaynak, $hedef, $cikis, $yeniVarliklar): void {
            foreach ($grup as $i) {
                // Hedef hesap zaten genel toplam dışıysa kaynaktaki "Hariç" işareti kalkar
                $i->update(['hesap_id' => $hedef->id, 'dahil' => $i->dahil || ! $hedef->toplama_dahil]);
            }
            $this->bagliKayitlar($idler, $hedef);
            if ($cikis) {
                $this->aktarimNotu($cikis, $kaynak, $hedef);
            }
            // Kaynakta genel toplamdan çıkarılmış satır, hedefte ilk kez açılıyorsa orada da çıkarılmış sayılır (aktarımla aynı)
            PozisyonAyari::where('hesap_id', $kaynak->id)->whereIn('varlik_id', $hedef->toplama_dahil ? $yeniVarliklar : [])->where('dahil', false)->pluck('varlik_id')
                ->each(fn (int $v) => PozisyonAyari::firstOrCreate(['hesap_id' => $hedef->id, 'varlik_id' => $v], ['dahil' => false]));
        });

        return count($idler);
    }

    /**
     * Aynen taşınamayan alıştan bugün hâlâ hesapta duran miktar: `PozisyonAktarimi` ile aktarılabilir. Alış / elde olan
     * dışındaki kayıtta ve elde bir şey kalmadıysa null.
     */
    public function kalan(Islem $islem): ?float
    {
        if (! in_array($islem->tur, [IslemTuru::Alis, IslemTuru::Mevcut], true) || $islem->bag_turu === 'temettu') {
            return null;
        }
        $eldeki = $this->portfoy->gunSonu(
            Islem::where('hesap_id', $islem->hesap_id)->where('varlik_id', $islem->varlik_id)->get(), $islem->hesap_id, $islem->varlik_id, now(),
        )->miktar();
        $kalan = round(min($islem->miktar, $eldeki), 8);

        return $kalan > Pozisyon::EPS ? $kalan : null;
    }

    /** İşlem bir aktarımın hedef alışıysa kaynaktaki satış */
    private function aktarimCikisi(Islem $islem): ?Islem
    {
        return $islem->aktarim_kodu !== null && $islem->bag_turu !== 'temettu'
            ? Islem::where('aktarim_kodu', $islem->aktarim_kodu)->where('tur', IslemTuru::Satis)->with('hesap')->first()
            : null;
    }

    /**
     * Bütçe ve temettü planındaki hesap bilgisi işlemle birlikte değişir.
     *
     * @param  list<int>  $idler
     */
    private function bagliKayitlar(array $idler, Hesap $hedef): void
    {
        DuzenliGider::whereIn('islem_id', $idler)->get()->each(function (DuzenliGider $g) use ($hedef): void {
            $ev = $this->kaynaklar->evHesabi((int) $g->hane_id)?->id === $hedef->id;
            $g->update(['hesap_id' => $hedef->id, 'odeme_yeri' => $ev ? 'ev' : 'banka']);
        });
        Tasarruf::whereIn('islem_id', $idler)->update(['hesap_id' => $hedef->id]);
        TemettuPlani::whereIn('islem_id', $idler)->update(['hesap_id' => $hedef->id]);
    }

    /** "Aktarım: Evde → Banka" notundaki hedef adı yenilenir (kullanıcının eklediği not durur) */
    private function aktarimNotu(Islem $cikis, Hesap $eski, Hesap $hedef): void
    {
        $once = "Aktarım: {$cikis->hesap->ad} → {$eski->ad}";
        Islem::where('aktarim_kodu', $cikis->aktarim_kodu)->get()
            ->filter(fn (Islem $i): bool => str_starts_with((string) $i->not, $once))
            ->each(fn (Islem $i) => $i->update(['not' => mb_substr("Aktarım: {$cikis->hesap->ad} → {$hedef->ad}".mb_substr($i->not, mb_strlen($once)), 0, 255)]));
    }

    /**
     * @param  Collection<int, Islem>  $islemler
     * @param  callable(YetersizMiktar): string  $mesaj
     * @param  class-string<ValidationException>  $hata
     */
    private function denetle(Collection $islemler, callable $mesaj, string $hata = ValidationException::class): void
    {
        try {
            $this->portfoy->dogrula($islemler);
        } catch (YetersizMiktar $e) {
            throw $hata::withMessages(['hedef_hesap_id' => $mesaj($e)]);
        }
    }

    private static function kayitAdi(Islem $islem): string
    {
        return match (true) {
            $islem->bag_turu === 'gun' => 'güne verme',
            $islem->bag_turu === 'harcama' => 'nakit harcaması',
            $islem->aktarim_kodu !== null && $islem->tur === IslemTuru::Satis => 'aktarım',
            default => mb_strtolower($islem->tur->etiket()),
        };
    }

    private static function kayit(YetersizMiktar $e): string
    {
        $tarih = $e->islem->tarih->format('d.m.Y');

        return $e->islem->tur->hisseOlayi()
            ? $tarih.' tarihli '.mb_strtolower($e->islem->tur->etiket()).' kaydı elde hisse olmadan kalır.'
            : $tarih.' tarihli satış elde olandan fazla kalır.';
    }
}
