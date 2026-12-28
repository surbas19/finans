<?php

namespace App\Services\Aile;

use App\Enums\IslemTuru;
use App\Models\Hesap;
use App\Models\Islem;
use App\Models\TasarrufGunu;
use App\Models\User;
use App\Models\Varlik;
use App\Services\Portfoy\PortfoyHesabi;
use App\Services\Portfoy\YetersizMiktar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Altın / döviz gününe evdeki (hesaptaki) altından verme: miktar hesaptan çıkar, karşılığında para gelmez. Çıkış SATIŞ
 * satırıdır ama `bag_turu = gun` taşır: satış sayılmaz (gerçekleşen K/Z değişmez, `Pozisyon`), birim fiyat o günkü
 * değerdir (yalnız bilgi; bilinmiyorsa boş). Portföy ekranından düzenlenmez, silinmez; bağlı tasarruf satırı yönetir.
 */
class GuneVerme
{
    public function __construct(private PortfoyHesabi $portfoy) {}

    /**
     * @throws ValidationException
     */
    public function yaz(User $user, Hesap $hesap, Varlik $varlik, ?TasarrufGunu $gun, float $miktar, string $tarih, ?string $kime): Islem
    {
        $fiyat = $this->portfoy->gunFiyati($varlik, Carbon::parse($tarih));
        $cikis = new Islem([
            'user_id' => $user->id, 'hesap_id' => $hesap->id, 'varlik_id' => $varlik->id, 'tur' => IslemTuru::Satis,
            'miktar' => $miktar, 'birim_fiyat' => $fiyat !== null ? round($fiyat, 8) : null, 'komisyon' => 0, 'tarih' => $tarih,
            'not' => Str::limit(($gun?->ad ?? 'Altın / döviz günü').(filled($kime) ? ' · '.trim((string) $kime) : ''), 255, ''), 'bag_turu' => 'gun',
        ]);
        try {
            $this->portfoy->dogrula(Islem::where('hesap_id', $hesap->id)->where('varlik_id', $varlik->id)->get()->push($cikis));
        } catch (YetersizMiktar $e) {
            throw ValidationException::withMessages(['miktar' => $e->islem === $cikis
                ? $hesap->ad.' hesabında o tarihte yeterli '.$varlik->ad.' yok (elde olan: '.self::sayi($e->eldeki).').'
                : 'Bu çıkış '.$e->islem->tarih->format('d.m.Y').' tarihli bir satışı elde olandan fazla bırakır.']);
        }
        $cikis->save();

        return $cikis;
    }

    private static function sayi(float $miktar): string
    {
        return rtrim(rtrim(number_format($miktar, 8, ',', '.'), '0'), ',');
    }
}
