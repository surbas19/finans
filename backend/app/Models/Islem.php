<?php

namespace App\Models;

use App\Enums\IslemTuru;
use App\Models\Concerns\Arsivlenir;
use App\Models\Concerns\DefterIzler;
use Database\Factories\IslemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alış / satış / elde olan. Birim fiyat TL'dir; boşsa maliyet (satışta satış fiyatı) bilinmiyor.
 * Temettüde `miktar` net TL, `komisyon` stopaj; bedelsizde `miktar` oran yüzdesi (IslemTuru).
 * Eşleşik kayıtlar `aktarim_kodu` taşır; `bag_turu` ne olduklarını söyler (`aktarim` | `temettu`);
 * eşleşiksiz bağlar: `harcama` (nakit harcaması), `gun` (altın / döviz gününe verildi).
 */
class Islem extends Model
{
    use Arsivlenir;
    use DefterIzler;

    protected string $arsivTuru = 'portfoy_islemi';

    /** Nakit harcamasının hesaba yazdığı satış gider kaydında zaten arşivlenir */
    public function arsivlenecekMi(): bool
    {
        return ! in_array($this->bag_turu, ['harcama', 'gun'], true);
    }

    public function arsivBaslik(): string
    {
        return $this->tur->etiket().' · '.($this->varlik?->kod ?? 'varlık').' · '.$this->miktar.' · '.$this->tarih?->format('d.m.Y');
    }

    public function arsivTutar(): ?string
    {
        return $this->birim_fiyat === null ? null : number_format($this->miktar * $this->birim_fiyat, 2, '.', '');
    }

    /** @use HasFactory<IslemFactory> */
    use HasFactory;

    protected $table = 'islemler';

    protected $fillable = ['user_id', 'hesap_id', 'varlik_id', 'tur', 'miktar', 'birim_fiyat', 'komisyon', 'tarih', 'not', 'aktarim_kodu', 'bag_turu', 'dahil'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tur' => IslemTuru::class,
            'miktar' => 'float',
            'birim_fiyat' => 'float',
            'komisyon' => 'float',
            'tarih' => 'date',
            'dahil' => 'boolean',
        ];
    }

    /**
     * Portföy hesabına giren işlemler: "Hariç" işaretlenmemiş olanlar. Genel toplama dahil olmayan hesapta işaret
     * geçersizdir (hesap zaten toplam dışıdır, kendi toplamında bütün işlemleri sayılır).
     *
     * @param  Builder<Islem>  $sorgu
     */
    public function scopeSayilan(Builder $sorgu): void
    {
        $sorgu->where(fn (Builder $q) => $q->where('islemler.dahil', true)
            ->orWhereIn('islemler.hesap_id', Hesap::where('toplama_dahil', false)->select('id')));
    }

    /**
     * @return BelongsTo<Hesap, $this>
     */
    public function hesap(): BelongsTo
    {
        return $this->belongsTo(Hesap::class);
    }

    /**
     * @return BelongsTo<Varlik, $this>
     */
    public function varlik(): BelongsTo
    {
        return $this->belongsTo(Varlik::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function ozet(): array
    {
        // Bireysel emeklilikte miktar toplam tutardır; birim fiyat maliyet / tutar oranı (kâr yüzdesinden)
        $deger = $this->tur === IslemTuru::Deger;
        // Temettüde miktar net TL (tutar), komisyon stopaj; bedelsizde miktar oran yüzdesi (tutar yok)
        $temettu = $this->tur === IslemTuru::Temettu;
        $bedelsiz = $this->tur === IslemTuru::Bedelsiz;

        return [
            'id' => $this->id,
            'hesap_id' => $this->hesap_id,
            'varlik_id' => $this->varlik_id,
            'tur' => $this->tur->value,
            'miktar' => $this->miktar,
            'birim_fiyat' => $this->birim_fiyat,
            'komisyon' => $this->komisyon,
            'tutar' => match (true) {
                $deger, $temettu => round($this->miktar, 2),
                $bedelsiz => null,
                default => $this->birim_fiyat !== null ? round($this->miktar * $this->birim_fiyat, 2) : null,
            },
            'stopaj' => $temettu ? round($this->komisyon, 2) : null,
            'brut' => $temettu ? round($this->miktar + $this->komisyon, 2) : null,
            'oran_yuzde' => $bedelsiz ? round($this->miktar, 4) : null,
            'kar_yuzde' => $deger && $this->birim_fiyat ? round((1 / $this->birim_fiyat - 1) * 100, 2) : null,
            'tarih' => $this->tarih->toDateString(),
            'not' => $this->not,
            'aktarim_kodu' => $this->aktarim_kodu,
            'bag_turu' => $this->bag_turu,
            // İşlem numarası (kalıcı, kimlikten), genel toplama dahil mi ve kaydın girildiği zaman (otomatik)
            'no' => 'İ-'.$this->id,
            'dahil' => $this->dahil ?? true,
            'islem_zamani' => $this->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed>|null Defter'in sonradan değişiklik kaydı için bilgi */
    public function defterBilgisi(): ?array
    {
        // Yalnız hisse / altın / döviz gibi fiyatlı varlıkların alım, satım ve temettüsü; nakit eşleşikleri ve aktarım çiftleri izlenmez
        $tur = $this->tur instanceof IslemTuru ? $this->tur : IslemTuru::tryFrom((string) $this->tur);
        if ($this->tarih === null || $this->hesap_id === null || ! in_array($tur, [IslemTuru::Alis, IslemTuru::Satis, IslemTuru::Temettu], true)
            || ! in_array($this->bag_turu, [null, 'temettu'], true)) {
            return null;
        }
        $varlik = Varlik::find($this->varlik_id);
        if ($varlik === null || $varlik->tur->sabitFiyatli()) {
            return null;
        }
        // Genel toplama dahil olmayan hesap Defter'de yoktur, değişikliği de yazılmaz
        $hane = User::whereKey(Hesap::whereKey($this->hesap_id)->toplamaDahil()->value('user_id'))->value('hane_id');
        if ($hane === null) {
            return null;
        }
        $tutar = $tur === IslemTuru::Temettu ? $this->miktar : round((float) $this->miktar * (float) $this->birim_fiyat, 2);
        $ad = match ($tur) {
            IslemTuru::Alis => 'alım',
            IslemTuru::Satis => 'satım',
            default => 'temettü',
        };

        return [
            'hane_id' => (int) $hane, 'donem' => $this->tarih->format('Y-m'), 'tur' => 'portfoy_islemi', 'kayit_id' => $this->getKey(),
            'baslik' => $varlik->kod.' '.$ad.($tur === IslemTuru::Temettu ? '' : ' '.rtrim(rtrim(number_format((float) $this->miktar, 4, '.', ''), '0'), '.').' '.$varlik->birim),
            'tarih' => $this->tarih->toDateString(), 'tutar' => $tutar, 'not' => null,
        ];
    }
}
