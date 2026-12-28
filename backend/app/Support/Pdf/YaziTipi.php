<?php

namespace App\Support\Pdf;

use RuntimeException;

/**
 * PDF'e gömülecek TrueType yazı tipi: karakter → glif eşlemesi ve genişlikler (Türkçe harfler ve ₺ dahil).
 * Yalnızca gereken tablolar okunur (head, hhea, hmtx, cmap biçim 4); metin PDF'te glif numarasıyla yazılır, kullanılan
 * glifler `ToUnicode` ile geri çevrilir (PDF'ten metin kopyalanabilsin, aranabilsin).
 */
final class YaziTipi
{
    /** Fontta olmayan karakterin (ör. emoji) yerine */
    private const YEDEK = 0x3F;

    private string $veri;

    /** @var array<string, int> tablo adı → konum */
    private array $tablolar = [];

    private int $birim;

    private int $yatayAdet;

    /** @var array<int, int> karakter kodu → glif */
    private array $glifler = [];

    /** @var array<int, int> glif → 1000 birimlik em'de genişlik */
    private array $genislikler = [];

    /** @var array<int, int> bu belgede kullanılan glif → karakter kodu */
    private array $kullanilan = [];

    /** @var array<string, float> metin → 1 pt boyda genişlik (tekrar eden hücreler) */
    private array $olculenler = [];

    public function __construct(public readonly string $ad, string $yol)
    {
        $veri = @file_get_contents($yol);
        if ($veri === false) {
            throw new RuntimeException("Yazı tipi okunamadı: {$ad}");
        }
        $this->veri = $veri;
        for ($i = 0, $adet = $this->u16(4); $i < $adet; $i++) {
            $this->tablolar[substr($veri, 12 + $i * 16, 4)] = $this->u32(12 + $i * 16 + 8);
        }
        $this->birim = $this->u16($this->tablolar['head'] + 18);
        $this->yatayAdet = $this->u16($this->tablolar['hhea'] + 34);
        $this->eslemeyiOku();
    }

    /** Metnin genişliği (pt) */
    public function genislik(string $metin, float $boyut): float
    {
        if (! isset($this->olculenler[$metin])) {
            $toplam = 0;
            foreach (mb_str_split($metin) as $harf) {
                $toplam += $this->glifGenisligi($this->glif(mb_ord($harf)));
            }
            $this->olculenler[$metin] = $toplam / 1000;
        }

        return $this->olculenler[$metin] * $boyut;
    }

    /** İçerik akışına yazılacak onaltılı glif dizisi; kullanılan glifler belgeye eklenmek üzere tutulur */
    public function kodla(string $metin): string
    {
        $dizi = '';
        foreach (mb_str_split($metin) as $harf) {
            $kod = mb_ord($harf);
            $glif = $this->glif($kod);
            $this->kullanilan[$glif] ??= isset($this->glifler[$kod]) ? $kod : self::YEDEK;
            $dizi .= sprintf('%04X', $glif);
        }

        return $dizi;
    }

    /** Dosyanın kendisi (gömülür) */
    public function dosya(): string
    {
        return $this->veri;
    }

    /** @return array{kutu: string, ust: int, alt: int} yazı tipi tanımı için ölçüler (1000 birim) */
    public function olculer(): array
    {
        $bas = $this->tablolar['head'];
        $kutu = array_map(fn (int $k): int => $this->olcek($this->i16($bas + $k)), [36, 38, 40, 42]);

        return [
            'kutu' => implode(' ', $kutu),
            'ust' => $this->olcek($this->i16($this->tablolar['hhea'] + 4)),
            'alt' => $this->olcek($this->i16($this->tablolar['hhea'] + 6)),
        ];
    }

    /** Kullanılan gliflerin genişlikleri: `gid [w] …` */
    public function genislikDizisi(): string
    {
        ksort($this->kullanilan);

        return implode(' ', array_map(fn (int $g): string => "{$g} [{$this->glifGenisligi($g)}]", array_keys($this->kullanilan)));
    }

    /** Glif → Unicode eşlemesi (ToUnicode akışı) */
    public function unicodeEslemesi(): string
    {
        ksort($this->kullanilan);
        $bloklar = '';
        foreach (array_chunk($this->kullanilan, 100, true) as $blok) {
            $bloklar .= count($blok)." beginbfchar\n";
            foreach ($blok as $glif => $kod) {
                $bloklar .= sprintf("<%04X> <%04X>\n", $glif, $kod);
            }
            $bloklar .= "endbfchar\n";
        }

        return "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CMapType 2 def\n/CMapName /F-UCS def\n"
            ."1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n{$bloklar}endcmap\nend\nend";
    }

    private function glif(int $kod): int
    {
        return $this->glifler[$kod] ?? $this->glifler[self::YEDEK];
    }

    private function glifGenisligi(int $glif): int
    {
        // hmtx: ilk `yatayAdet` glifin kendi genişliği var, sonrakiler sonuncununkini paylaşır
        return $this->genislikler[$glif] ??= $this->olcek($this->u16($this->tablolar['hmtx'] + 4 * min($glif, $this->yatayAdet - 1)));
    }

    private function olcek(int $deger): int
    {
        return (int) round($deger * 1000 / $this->birim);
    }

    /** cmap biçim 4 (Unicode, temel düzlem): Türkçe ve simgeler bu düzlemdedir */
    private function eslemeyiOku(): void
    {
        $cmap = $this->tablolar['cmap'];
        for ($i = 0, $adet = $this->u16($cmap + 2); $i < $adet; $i++) {
            $alt = $cmap + $this->u32($cmap + 4 + $i * 8 + 4);
            if ($this->u16($alt) !== 4) {
                continue;
            }
            $parca = intdiv($this->u16($alt + 6), 2);
            [$son, $ilk, $fark, $kayma] = [$alt + 14, $alt + 16 + $parca * 2, $alt + 16 + $parca * 4, $alt + 16 + $parca * 6];
            for ($p = 0; $p < $parca; $p++) {
                $bas = $this->u16($ilk + $p * 2);
                $bit = $this->u16($son + $p * 2);
                $delta = $this->u16($fark + $p * 2);
                $konum = $this->u16($kayma + $p * 2);
                for ($kod = $bas; $kod <= $bit && $kod < 0xFFFF; $kod++) {
                    $glif = $konum === 0 ? $kod : $this->u16($kayma + $p * 2 + $konum + ($kod - $bas) * 2);
                    $glif = $glif === 0 ? 0 : ($glif + $delta) & 0xFFFF;
                    if ($glif !== 0) {
                        $this->glifler[$kod] = $glif;
                    }
                }
            }

            return;
        }
        throw new RuntimeException("Yazı tipinde Unicode eşlemesi yok: {$this->ad}");
    }

    private function u16(int $konum): int
    {
        return (ord($this->veri[$konum]) << 8) | ord($this->veri[$konum + 1]);
    }

    private function i16(int $konum): int
    {
        $deger = $this->u16($konum);

        return $deger >= 0x8000 ? $deger - 0x10000 : $deger;
    }

    private function u32(int $konum): int
    {
        return ($this->u16($konum) << 16) | $this->u16($konum + 2);
    }
}
