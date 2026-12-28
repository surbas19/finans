<?php

namespace App\Services\Rapor;

/**
 * İşlem raporunun Markdown (düz metin) hâli: her bölüm bir tablo. Sütunlar hizalıdır; dosya düz metin olarak da okunur.
 */
class RaporMd
{
    /**
     * @param  array<string, mixed>  $rapor  `IslemRaporu::olustur`
     */
    public function yaz(array $rapor): string
    {
        $satirlar = [
            '# Bütün işlemler: '.$rapor['donem'],
            '',
            trim($rapor['hane'].', '.$rapor['kayit'].' kayıt, '.now()->format('d.m.Y H:i').' itibarıyla. Tutarlar TL.', ', '),
            '',
            '- Gelir: '.RaporPdf::tl($rapor['gelir']),
            '- Gider: '.RaporPdf::tl($rapor['gider']),
            '- Tasarruf: '.RaporPdf::tl($rapor['tasarruf']),
            '',
            '> '.RaporPdf::DONEM_NOTU,
        ];
        foreach ($rapor['bolumler'] as $b) {
            $satirlar = [...$satirlar, '', '## '.$b['baslik'], '', count($b['satirlar']).' kayıt'.($b['aciklama'] ? '. '.$b['aciklama'].'.' : ''), '', ...$this->tablo($b)];
        }

        return implode("\n", $satirlar)."\n";
    }

    /**
     * @param  array<string, mixed>  $b
     * @return list<string>
     */
    private function tablo(array $b): array
    {
        $sutunlar = $b['sutunlar'];
        $satirlar = array_map(fn (array $s): array => array_map(
            fn (string $h, int $i): string => $this->hucre($sutunlar[$i]['kalin'] && $s['not'] ? "{$h} ({$s['not']})" : $h, $sutunlar[$i]['kalin'] && $s['cizili']),
            $s['h'], array_keys($s['h']),
        ), $b['satirlar']);
        if ($b['toplam']) {
            $son = count($sutunlar) - 1;
            $satirlar[] = array_map(fn (int $i): string => match ($i) {
                0 => "**{$b['toplam']['etiket']}**",
                $son => "**{$b['toplam']['tutar']}**",
                default => '',
            }, array_keys($sutunlar));
        }

        $en = array_map(fn (array $s, int $i): int => max(3, mb_strlen($s['ad']), ...array_map(fn (array $r): int => mb_strlen($r[$i]), $satirlar)), $sutunlar, array_keys($sutunlar));
        $yaz = fn (array $hucreler): string => '| '.implode(' | ', array_map(
            fn (string $h, int $i): string => mb_str_pad($h, $en[$i], ' ', $sutunlar[$i]['sag'] ? STR_PAD_LEFT : STR_PAD_RIGHT), $hucreler, array_keys($hucreler),
        )).' |';

        return [
            $yaz(array_column($sutunlar, 'ad')),
            '|'.implode('|', array_map(fn (array $s, int $n): string => $s['sag'] ? str_repeat('-', $n + 1).':' : str_repeat('-', $n + 2), $sutunlar, $en)).'|',
            ...array_map($yaz, $satirlar),
        ];
    }

    /** Hücre tek satırdır; tabloyu bozacak `|` ve satır sonu temizlenir */
    private function hucre(string $metin, bool $cizili): string
    {
        $metin = str_replace(['\\', '|'], ['\\\\', '\\|'], trim((string) preg_replace('/\s+/u', ' ', $metin)));

        return $cizili && $metin !== '' ? "~~{$metin}~~" : $metin;
    }
}
