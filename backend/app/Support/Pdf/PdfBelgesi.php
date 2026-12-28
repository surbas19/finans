<?php

namespace App\Support\Pdf;

/**
 * Küçük PDF yazıcı (paketsiz; barındırmada dış araç çalışmaz): sayfa, gömülü yazı tipiyle metin, çizgi, yay.
 * Ölçüler punto, köken sayfanın sol ÜST köşesi; renk "#rrggbb". Sayfa düzenini çağıran kurar (`RaporPdf`).
 */
final class PdfBelgesi
{
    /** @var list<string> sayfa başına içerik akışı */
    private array $sayfalar = [];

    private int $sayfa = -1;

    /**
     * @param  array<string, YaziTipi>  $yaziTipleri  kısa ad → yazı tipi
     */
    public function __construct(private array $yaziTipleri, public readonly float $en = 595.28, public readonly float $boy = 841.89) {}

    public function sayfaEkle(): void
    {
        $this->sayfalar[] = '';
        $this->sayfa = count($this->sayfalar) - 1;
    }

    /** Sonraki çizimler bu sayfaya (0'dan): sayfa sayısı belli olunca altlık yazmak için */
    public function sayfayaGec(int $sayfa): void
    {
        $this->sayfa = $sayfa;
    }

    public function sayfaSayisi(): int
    {
        return count($this->sayfalar);
    }

    public function genislik(string $yazi, string $metin, float $boyut): float
    {
        return $this->yaziTipleri[$yazi]->genislik($metin, $boyut);
    }

    /** `$y` yazının taban çizgisidir; `$sag` true ise metin `$x`'te biter */
    public function metin(string $yazi, float $boyut, float $x, float $y, string $metin, string $renk = '#0f172a', bool $sag = false): void
    {
        if ($metin === '') {
            return;
        }
        $x -= $sag ? $this->genislik($yazi, $metin, $boyut) : 0;
        $this->yaz(sprintf("BT /%s %.2F Tf %s rg %.2F %.2F Td <%s> Tj ET\n", $yazi, $boyut, $this->renk($renk), $x, $this->boy - $y, $this->yaziTipleri[$yazi]->kodla($metin)));
    }

    public function cizgi(float $x1, float $y1, float $x2, float $y2, float $kalinlik, string $renk): void
    {
        $this->yaz(sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $this->renk($renk), $kalinlik, $x1, $this->boy - $y1, $x2, $this->boy - $y2));
    }

    /** Çember yayı: `$bas` ve `$aci` tam turun oranı (0 = saat 12, saat yönünde); marka halkası için */
    public function yay(float $x, float $y, float $r, float $bas, float $aci, float $kalinlik, string $renk): void
    {
        $adim = max(1, (int) ceil($aci * 24));
        $yol = '';
        for ($i = 0; $i <= $adim; $i++) {
            $t = 2 * M_PI * ($bas + $aci * $i / $adim);
            $yol .= sprintf('%.2F %.2F %s ', $x + $r * sin($t), $this->boy - $y + $r * cos($t), $i ? 'l' : 'm');
        }
        $this->yaz(sprintf("%s RG %.2F w %sS\n", $this->renk($renk), $kalinlik, $yol));
    }

    public function cikti(string $baslik): string
    {
        $nesneler = [1 => '<< /Type /Catalog /Pages 2 0 R /Lang (tr-TR) /ViewerPreferences << /DisplayDocTitle true >> >>', 2 => ''];
        $yazilar = '';
        foreach ($this->yaziTipleri as $kisa => $yazi) {
            $yazilar .= "/{$kisa} ".$this->yaziNesneleri($nesneler, $yazi).' 0 R ';
        }
        $kaynak = "<< /Font << {$yazilar}>> >>";

        $cocuklar = [];
        foreach ($this->sayfalar as $icerik) {
            $akis = $this->akis($nesneler, $icerik);
            $nesneler[] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R >>', $this->en, $this->boy, $kaynak, $akis);
            $cocuklar[] = array_key_last($nesneler).' 0 R';
        }
        $nesneler[2] = '<< /Type /Pages /Kids ['.implode(' ', $cocuklar).'] /Count '.count($cocuklar).' >>';
        $nesneler[] = '<< /Title <'.bin2hex("\xFE\xFF".mb_convert_encoding($baslik, 'UTF-16BE', 'UTF-8')).'> /Producer (Finans) >>';
        $bilgi = array_key_last($nesneler);

        $pdf = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        $konumlar = '';
        foreach ($nesneler as $no => $govde) {
            $konumlar .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "{$no} 0 obj\n{$govde}\nendobj\n";
        }
        $xref = strlen($pdf);
        $adet = count($nesneler) + 1;

        return $pdf."xref\n0 {$adet}\n0000000000 65535 f \n{$konumlar}trailer\n<< /Size {$adet} /Root 1 0 R /Info {$bilgi} 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /**
     * Yazı tipi nesneleri: dosya, tanım, CIDFont, ToUnicode, Type0. Type0 nesnesinin numarası döner.
     *
     * @param  array<int, string>  $nesneler
     */
    private function yaziNesneleri(array &$nesneler, YaziTipi $yazi): int
    {
        $olcu = $yazi->olculer();
        $dosya = $this->akis($nesneler, $yazi->dosya(), ' /Length1 '.strlen($yazi->dosya()));
        $nesneler[] = "<< /Type /FontDescriptor /FontName /{$yazi->ad} /Flags 32 /FontBBox [{$olcu['kutu']}] /ItalicAngle 0 /Ascent {$olcu['ust']} /Descent {$olcu['alt']} /CapHeight 700 /StemV 90 /FontFile2 {$dosya} 0 R >>";
        $tanim = array_key_last($nesneler);
        $nesneler[] = "<< /Type /Font /Subtype /CIDFontType2 /BaseFont /{$yazi->ad} /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor {$tanim} 0 R /CIDToGIDMap /Identity /DW 600 /W [{$yazi->genislikDizisi()}] >>";
        $cid = array_key_last($nesneler);
        $esleme = $this->akis($nesneler, $yazi->unicodeEslemesi());
        $nesneler[] = "<< /Type /Font /Subtype /Type0 /BaseFont /{$yazi->ad} /Encoding /Identity-H /DescendantFonts [{$cid} 0 R] /ToUnicode {$esleme} 0 R >>";

        return array_key_last($nesneler);
    }

    /**
     * @param  array<int, string>  $nesneler
     */
    private function akis(array &$nesneler, string $icerik, string $ek = ''): int
    {
        $sikisik = gzcompress($icerik);
        $nesneler[] = '<< /Filter /FlateDecode /Length '.strlen($sikisik)."{$ek} >>\nstream\n{$sikisik}\nendstream";

        return array_key_last($nesneler);
    }

    private function yaz(string $komut): void
    {
        $this->sayfalar[$this->sayfa] .= $komut;
    }

    private function renk(string $renk): string
    {
        [$k, $y, $m] = sscanf($renk, '#%02x%02x%02x');

        return sprintf('%.3F %.3F %.3F', $k / 255, $y / 255, $m / 255);
    }
}
