<?php

namespace App\Services\Portfoy;

use Illuminate\Validation\ValidationException;

/**
 * İşlem taşınamaz: eski hesaptaki bir satış, güne verme, aktarım ya da temettü bu kayda dayanıyor.
 */
final class KaynaktaDayanakVar extends ValidationException {}
