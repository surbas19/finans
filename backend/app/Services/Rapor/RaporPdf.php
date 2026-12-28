<?php

namespace App\Services\Rapor;

use App\Support\Bicim;
use App\Support\Pdf\PdfBelgesi;
use App\Support\Pdf\YaziTipi;

/**
 * İşlem raporunun PDF hâli (A4 dikey): başlık ve toplamlar, sonra her modülün tablosu. Sütun genişliği içeriğe göre
 * bulunur; sığmayan metin kısaltılmaz, alt satıra kırılır. Sayfa bölününce tablo başlığı yinelenir ("devam").
 */
class RaporPdf
{
    public const DONEM_NOTU = 'İşlem tarihine göredir. Bütçe ekranı kart giderini ekstre ayına göre topladığından toplamlar farklı olabilir.';

    private const KENAR = 33.0;

    private const UST = 34.0;

    /** İçeriğin inebileceği en alt nokta (altında sayfa altlığı) */
    private const ALT = 800.0;

    private const YAZI = 9.0;

    /** Hücre satır aralığı ve satırın üst / alt boşluğu */
    private const ARALIK = 12.0;

    private const DOLGU = 2.2;

    /** Sütunlar arası boşluk */
    private const ARA = 8.0;

    private const MUREKKEP = '#0f172a';

    private const SOLUK = '#475569';

    private const CIZGI = '#d5dce5';

    private const YESIL = '#047857';

    private PdfBelgesi $pdf;

    private float $y = 0;

    private float $sag = 0;

    /**
     * @param  array<string, mixed>  $rapor  `IslemRaporu::olustur`
     */
    public function yaz(array $rapor): string
    {
        $yol = resource_path('yazi-tipleri');
        $this->pdf = new PdfBelgesi(['N' => new YaziTipi('PlusJakartaSans-Medium', "{$yol}/PlusJakartaSans-Medium.ttf"), 'B' => new YaziTipi('PlusJakartaSans-Bold', "{$yol}/PlusJakartaSans-Bold.ttf")]);
        $this->sag = $this->pdf->en - self::KENAR;

        $this->pdf->sayfaEkle();
        $this->kapak($rapor);
        foreach ($rapor['bolumler'] as $bolum) {
            $this->bolum($bolum, $rapor);
        }
        $this->altliklar($rapor);

        return $this->pdf->cikti('Bütün işlemler: '.$rapor['donem']);
    }

    /** TL tutar metni: en çok 1 ondalık */
    public static function tl(float $tutar): string
    {
        return Bicim::sayi(round($tutar, 1) ?: 0.0, 1);
    }

    /**
     * @param  array<string, mixed>  $r
     */
    private function kapak(array $r): void
    {
        [$x, $y] = [self::KENAR + 9, 39.0];
        foreach ([[0, 0.375, '#047857'], [0.395, 0.24, '#10b981'], [0.655, 0.14, '#6ee7b7'], [0.875, 0.105, '#f59e0b']] as [$bas, $aci, $renk]) {
            $this->pdf->yay($x, $y, 7, $bas, $aci, 3.2, $renk);
        }
        $this->pdf->metin('B', 11.5, $x + 16, $y + 4, 'Finans');
        $this->pdf->metin('N', 10, $x + 60, $y + 4, $r['hane'], self::SOLUK);
        $this->pdf->metin('N', 10, $this->sag, $y + 4, $r['donem'].' · '.$r['kayit'].' kayıt', self::SOLUK, true);

        $this->pdf->metin('B', 21, self::KENAR, 80, 'Bütün işlemler');
        $x = $this->sag;
        foreach ([['Tasarruf', $r['tasarruf'], self::MUREKKEP], ['Gider', $r['gider'], self::MUREKKEP], ['Gelir', $r['gelir'], self::YESIL]] as [$ad, $tutar, $renk]) {
            $metin = '₺'.self::tl($tutar);
            $this->pdf->metin('N', 9, $x, 66, $ad, self::SOLUK, true);
            $this->pdf->metin('B', 12.5, $x, 80, $metin, $renk, true);
            $x -= max(44, $this->pdf->genislik('B', $metin, 12.5)) + 16;
        }
        $this->y = 98;
        foreach ($this->kir('N', self::DONEM_NOTU, $this->sag - self::KENAR, 9) as $satir) {
            $this->pdf->metin('N', 9, self::KENAR, $this->y, $satir, self::SOLUK);
            $this->y += self::ARALIK;
        }
        if ($r['bolumler'] === []) {
            $this->pdf->metin('N', 11, self::KENAR, $this->y + 20, 'Bu dönemde kayıt yok.');
        }
    }

    /**
     * @param  array<string, mixed>  $b
     * @param  array<string, mixed>  $r
     */
    private function bolum(array $b, array $r): void
    {
        $en = $this->sutunEnleri($b);
        $satirlar = array_map(fn (array $s): array => $this->satiriKir($s, $b['sutunlar'], $en), $b['satirlar']);

        $aciklama = count($satirlar).' kayıt'.($b['aciklama'] ? ' · '.$b['aciklama'] : '');
        $yanSigar = $this->pdf->genislik('B', $b['baslik'], 12) + 20 + $this->pdf->genislik('N', $aciklama, 9) <= $this->sag - self::KENAR;
        $altSatirlar = $yanSigar ? [] : $this->kir('N', $aciklama, $this->sag - self::KENAR, 9);
        $basYuksekligi = 44 + count($altSatirlar) * self::ARALIK;
        $toplamBoyu = $b['toplam'] ? 18 : 0;

        // Başlık tek başına sayfa sonunda kalmasın: en az ilk iki satırıyla (kısa bölümde toplamıyla) birlikte
        $ilk = array_sum(array_column(array_slice($satirlar, 0, 2), 'boy')) + (count($satirlar) <= 2 ? $toplamBoyu : 0);
        if ($this->y + $basYuksekligi + $ilk > self::ALT) {
            $this->yeniSayfa($r);
        }
        $this->y += 24;
        $this->pdf->metin('B', 12, self::KENAR, $this->y, $b['baslik']);
        if ($yanSigar) {
            $this->pdf->metin('N', 9, $this->sag, $this->y, $aciklama, self::SOLUK, true);
        }
        foreach ($altSatirlar as $satir) {
            $this->y += self::ARALIK;
            $this->pdf->metin('N', 9, self::KENAR, $this->y, $satir, self::SOLUK);
        }
        $this->tabloBasligi($b['sutunlar'], $en);

        $son = count($satirlar) - 1;
        foreach ($satirlar as $i => $satir) {
            // Son satır toplamıyla aynı sayfada kalır
            if ($this->y + $satir['boy'] + ($i === $son ? $toplamBoyu : 0) > self::ALT) {
                $this->yeniSayfa($r);
                $this->y += 24;
                $this->pdf->metin('B', 12, self::KENAR, $this->y, $b['baslik']);
                $this->pdf->metin('N', 12, self::KENAR + $this->pdf->genislik('B', $b['baslik'], 12) + 4, $this->y, '(devam)', self::SOLUK);
                $this->tabloBasligi($b['sutunlar'], $en);
            }
            $this->satiriYaz($satir, $b['sutunlar'], $en);
            if ($i < $son || ! $b['toplam']) {
                $this->pdf->cizgi(self::KENAR, $this->y, $this->sag, $this->y, 0.6, self::CIZGI);
            }
        }
        if ($b['toplam']) {
            $this->pdf->cizgi(self::KENAR, $this->y, $this->sag, $this->y, 1, self::MUREKKEP);
            $this->y += 13;
            $this->pdf->metin('B', self::YAZI, self::KENAR, $this->y, $b['toplam']['etiket']);
            $this->pdf->metin('B', self::YAZI, $this->sag, $this->y, $b['toplam']['tutar'], self::MUREKKEP, true);
            $this->y += 3;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $sutunlar
     * @param  list<float>  $en
     */
    private function tabloBasligi(array $sutunlar, array $en): void
    {
        $this->y += 15;
        $this->hucreler($sutunlar, $en, fn (int $i, float $x) => $this->pdf->metin('B', self::YAZI, $x, $this->y, $sutunlar[$i]['ad'], self::SOLUK, $sutunlar[$i]['sag']));
        $this->y += 5;
        $this->pdf->cizgi(self::KENAR, $this->y, $this->sag, $this->y, 1, self::MUREKKEP);
    }

    /**
     * @param  array{h: list<list<string>>, adet: int, not: list<string>, boy: float, soluk: bool, cizili: bool}  $satir
     * @param  list<array<string, mixed>>  $sutunlar
     * @param  list<float>  $en
     */
    private function satiriYaz(array $satir, array $sutunlar, array $en): void
    {
        $taban = $this->y + self::DOLGU + 9;
        $this->hucreler($sutunlar, $en, function (int $i, float $x) use ($satir, $sutunlar, $taban): void {
            $s = $sutunlar[$i];
            $son = $i === count($sutunlar) - 1;
            $renk = $satir['soluk'] || $satir['cizili'] ? self::SOLUK : self::MUREKKEP;
            $y = $taban;
            foreach ($satir['h'][$i] as $metin) {
                $yazi = ($s['kalin'] || $son) && ! $satir['soluk'] ? 'B' : 'N';
                $this->pdf->metin($yazi, self::YAZI, $x, $y, $metin, $renk, $s['sag']);
                if ($satir['cizili'] && ($s['kalin'] || $son) && $metin !== '—') {
                    $g = $this->pdf->genislik($yazi, $metin, self::YAZI);
                    $this->pdf->cizgi($s['sag'] ? $x - $g : $x, $y - 3, $s['sag'] ? $x : $x + $g, $y - 3, 0.7, self::SOLUK);
                }
                $y += self::ARALIK;
            }
            if ($s['kalin']) {
                // Not, satırın altında kaydın adından sağ kenara kadar uzanır
                foreach ($satir['not'] as $n => $metin) {
                    $this->pdf->metin('N', self::YAZI, $x, $taban + ($satir['adet'] + $n) * self::ARALIK, $metin, self::SOLUK);
                }
            }
        });
        $this->y += $satir['boy'];
    }

    /**
     * Her sütun için yazının başlayacağı (sağa yaslıda biteceği) x ile çağırır.
     *
     * @param  list<array<string, mixed>>  $sutunlar
     * @param  list<float>  $en
     */
    private function hucreler(array $sutunlar, array $en, callable $ciz): void
    {
        $x = self::KENAR;
        foreach ($sutunlar as $i => $s) {
            $ciz($i, $s['sag'] ? $x + $en[$i] : $x);
            $x += $en[$i] + self::ARA;
        }
    }

    /**
     * Kısa sütunlar (tarih, tutar, no…) içeriği kadar yer alır ve hiç kırılmaz; kalan yer esnek sütunlara (açıklama,
     * kategori, hesap) içerik genişliklerine göre dağıtılır.
     *
     * @param  array<string, mixed>  $b
     * @return list<float>
     */
    private function sutunEnleri(array $b): array
    {
        $dogal = [];
        foreach ($b['sutunlar'] as $i => $s) {
            $dogal[$i] = $this->pdf->genislik('B', $s['ad'], self::YAZI);
            foreach ($b['satirlar'] as $satir) {
                $dogal[$i] = max($dogal[$i], $this->pdf->genislik('B', $satir['h'][$i], self::YAZI));
            }
            $dogal[$i] += 0.5;
        }
        $esnek = array_keys(array_filter($b['sutunlar'], fn (array $s): bool => $s['esnek']));
        $kalan = $this->sag - self::KENAR - self::ARA * (count($dogal) - 1) - array_sum(array_diff_key($dogal, array_flip($esnek)));
        $istenen = array_sum(array_intersect_key($dogal, array_flip($esnek)));

        if ($istenen <= $kalan) {
            foreach ($esnek as $i) {
                $dogal[$i] *= $kalan / $istenen;
            }

            return $dogal;
        }
        // Sığmıyor: payına sığan sütun içeriği kadar alır, yer yalnız uzun olanlardan kısılır (onlar alt satıra kırılır)
        asort($dogal);
        $sayi = count($esnek);
        foreach (array_keys($dogal) as $i) {
            if (in_array($i, $esnek, true)) {
                $dogal[$i] = min($dogal[$i], $kalan / $sayi--);
                $kalan -= $dogal[$i];
            }
        }
        ksort($dogal);

        return $dogal;
    }

    /**
     * @param  array<string, mixed>  $satir
     * @param  list<array<string, mixed>>  $sutunlar
     * @param  list<float>  $en
     * @return array{h: list<list<string>>, adet: int, not: list<string>, boy: float, soluk: bool, cizili: bool}
     */
    private function satiriKir(array $satir, array $sutunlar, array $en): array
    {
        $h = [];
        $not = [];
        foreach ($satir['h'] as $i => $metin) {
            $h[$i] = $sutunlar[$i]['esnek'] ? $this->kir('B', $metin, $en[$i], self::YAZI) : [$metin];
            if ($sutunlar[$i]['kalin'] && $satir['not']) {
                $sol = self::KENAR + array_sum(array_slice($en, 0, $i)) + $i * self::ARA;
                $not = $this->kir('N', $satir['not'], $this->sag - $sol, self::YAZI);
            }
        }
        $adet = max(array_map(count(...), $h));

        return ['h' => $h, 'adet' => $adet, 'not' => $not, 'boy' => ($adet + count($not)) * self::ARALIK + 2 * self::DOLGU, 'soluk' => $satir['soluk'], 'cizili' => $satir['cizili']];
    }

    /**
     * Metni verilen genişliğe böler; tek başına sığmayan kelime harflerden bölünür (hiçbir şey kaybolmaz).
     *
     * @return list<string>
     */
    private function kir(string $yazi, string $metin, float $en, float $boyut): array
    {
        $metin = trim((string) preg_replace('/\s+/u', ' ', $metin));
        if ($this->pdf->genislik($yazi, $metin, $boyut) <= $en) {
            return [$metin];
        }
        $satirlar = [];
        $satir = '';
        foreach (explode(' ', $metin) as $kelime) {
            $deneme = $satir === '' ? $kelime : "{$satir} {$kelime}";
            if ($this->pdf->genislik($yazi, $deneme, $boyut) <= $en) {
                $satir = $deneme;

                continue;
            }
            if ($satir !== '') {
                $satirlar[] = $satir;
                $satir = '';
            }
            foreach (mb_str_split($kelime) as $harf) {
                if ($satir !== '' && $this->pdf->genislik($yazi, $satir.$harf, $boyut) > $en) {
                    $satirlar[] = $satir;
                    $satir = '';
                }
                $satir .= $harf;
            }
        }

        return $satir === '' ? $satirlar : [...$satirlar, $satir];
    }

    /**
     * @param  array<string, mixed>  $r
     */
    private function yeniSayfa(array $r): void
    {
        $this->pdf->sayfaEkle();
        $this->pdf->metin('N', 9, self::KENAR, self::UST, 'Bütün işlemler', self::SOLUK);
        $this->pdf->metin('N', 9, $this->sag, self::UST, $r['donem'], self::SOLUK, true);
        $this->y = self::UST + 2;
    }

    /**
     * @param  array<string, mixed>  $r
     */
    private function altliklar(array $r): void
    {
        $adet = $this->pdf->sayfaSayisi();
        for ($i = 0; $i < $adet; $i++) {
            $this->pdf->sayfayaGec($i);
            $this->pdf->cizgi(self::KENAR, 808, $this->sag, 808, 0.6, self::CIZGI);
            $this->pdf->metin('N', 9, self::KENAR, 821, $r['donem'].' · '.now()->format('d.m.Y H:i').' itibarıyla', self::SOLUK);
            $this->pdf->metin('N', 9, $this->sag, 821, 'Sayfa '.($i + 1).' / '.$adet, self::SOLUK, true);
        }
    }
}
