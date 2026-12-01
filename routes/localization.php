<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tipi\Localization\Config\SwitchRouteConfig;
use Tipi\Localization\Http\Controllers\SwitchLocaleController;
use Tipi\Localization\Support\LocaleCode;

$switch = app(SwitchRouteConfig::class);

if ($switch->enabled) {
    Route::middleware($switch->middleware)
        ->get($switch->uri, SwitchLocaleController::class)
        ->where('locale', LocaleCode::PATTERN)
        ->name($switch->name);
}
