<?php

namespace App\Http\Controllers\Api\V1\Aile;

use App\Http\Controllers\Controller;
use App\Services\Rapor\IslemRaporu;
use App\Services\Rapor\RaporMd;
use App\Services\Rapor\RaporPdf;
use App\Support\Donem;
use App\Support\Kurus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Raporlar: hanenin bütün işlemlerinin dökümü. Yalnız okuma; dosya istek anında üretilir, sunucuda saklanmaz ve içeriği
 * loglanmaz. `bas` / `bit` (YYYY-AA) birlikte verilir; ikisi de yoksa bütün kayıtlar.
 */
class RaporController extends Controller
{
    /** Dönemin toplamları ve raporda hangi bölümden kaç kayıt olduğu (satırlar yalnız dosyadadır) */
    public function ozet(Request $request, IslemRaporu $rapor): JsonResponse
    {
        $r = $rapor->olustur($request->user(), ...$this->aralik($request));

        return response()->json([
            ...$r,
            'bolumler' => array_map(fn (array $b): array => [
                'id' => $b['id'],
                'baslik' => $b['baslik'],
                'aciklama' => $b['aciklama'],
                'kayit' => count($b['satirlar']),
                'toplam' => $b['toplam'] ? Kurus::tl($b['toplam']['kurus']) : null,
            ], $r['bolumler']),
        ]);
    }

    public function dosya(Request $request, IslemRaporu $rapor, RaporPdf $pdf, RaporMd $md): Response
    {
        $bicim = $request->validate(['bicim' => ['required', Rule::in(['pdf', 'md'])]], [], ['bicim' => 'biçim'])['bicim'];
        $r = $rapor->olustur($request->user(), ...$this->aralik($request));

        return response($bicim === 'pdf' ? $pdf->yaz($r) : $md->yaz($r), 200, [
            'Content-Type' => $bicim === 'pdf' ? 'application/pdf' : 'text/markdown; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$r['dosya']}.{$bicim}\"",
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{bas: ?string, bit: ?string}
     */
    private function aralik(Request $request): array
    {
        $veri = $request->validate([
            'bas' => ['nullable', 'required_with:bit', 'regex:'.Donem::DESEN],
            'bit' => ['nullable', 'required_with:bas', 'regex:'.Donem::DESEN, 'after_or_equal:bas'],
        ], ['bit.after_or_equal' => 'Bitiş ayı başlangıçtan önce olamaz.'], ['bas' => 'başlangıç ayı', 'bit' => 'bitiş ayı']);

        return ['bas' => $veri['bas'] ?? null, 'bit' => $veri['bit'] ?? null];
    }
}
