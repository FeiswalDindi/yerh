<?php

use App\Http\Controllers\CmsController;
use App\Http\Controllers\CmsMediaController;
use App\Http\Controllers\EditorialContentController;
use App\Http\Controllers\InstitutionCohortController;
use App\Http\Controllers\MarketplaceSectorController;
use App\Http\Controllers\VentureProductController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/status', fn () => response()->json(['status' => 'ok']));

Route::prefix('v1/cms')->group(function () {
    Route::get('/public', [CmsController::class, 'publicPayload'])->middleware('throttle:public-read');
    Route::get('/media/{uuid}/preview', [CmsMediaController::class, 'preview'])->whereUuid('uuid')->middleware('throttle:public-read');
    Route::get('/media/{uuid}', [CmsMediaController::class, 'show'])->whereUuid('uuid')->middleware('throttle:public-media');
});

Route::get('/v1/marketplace-sectors', [MarketplaceSectorController::class, 'index'])
    ->middleware('throttle:public-read');

Route::get('/v1/marketplace-sectors/{id}/image', [MarketplaceSectorController::class, 'image'])
    ->whereNumber('id')
    ->middleware('throttle:public-media');

Route::get('/v1/marketplace/{slug}/image', [VentureProductController::class, 'publicImage'])
    ->middleware('throttle:public-media');

Route::get('/v1/incubation/cohorts', [InstitutionCohortController::class, 'publicIndex'])
    ->middleware('throttle:public-read');
Route::get('/v1/incubation/cohorts/{id}', [InstitutionCohortController::class, 'publicShow'])
    ->whereNumber('id')
    ->middleware('throttle:public-read');

Route::get('/v1/editorial', [EditorialContentController::class, 'publicIndex'])
    ->middleware('throttle:public-read');
