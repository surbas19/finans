<?php

namespace App\Http\Controllers\Api\V1\Aile;

use App\Http\Controllers\Controller;
use App\Services\Aile\TaksitTakibi;
use App\Support\Donem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bütçe → Taksitler: ayın taksitleri (geçen aylardan kalan / bu ay yeni) ve gelecek ay ödenecekler. Yalnız okuma.
 */
class TaksitController extends Controller
{
    public function __invoke(Request $request, TaksitTakibi $takip): JsonResponse
    {
        $veri = $request->validate(['ay' => ['nullable', 'date_format:Y-m']]);

        return response()->json($takip->ay((int) $request->user()->hane_id, $veri['ay'] ?? Donem::buAy()));
    }
}
