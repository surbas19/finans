<?php

namespace App\Http\Controllers\Api\V1\Aile;

use App\Http\Controllers\Controller;
use App\Services\Aile\ParaTakvimi;
use App\Support\Donem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ana sayfadaki "Ay saati": ayın para olayları, gecikenler ve önümüzdeki 10 gün (yalnız okuma).
 */
class ParaTakvimiController extends Controller
{
    public function __invoke(Request $request, ParaTakvimi $takvim): JsonResponse
    {
        $veri = $request->validate(['ay' => ['nullable', 'regex:'.Donem::DESEN]], ['ay.regex' => 'Ay YYYY-AA biçiminde olmalı.']);

        return response()->json($takvim->ay($request->user(), $veri['ay'] ?? Donem::buAy()));
    }
}
