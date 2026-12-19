<?php

use App\Http\Controllers\GrepTrainProgressController;
use App\Http\Middleware\SyncToken;
use Illuminate\Support\Facades\Route;

// grep_train progress sync (paid plan). CORS: Laravel's default allows api/* from any origin.
Route::middleware(SyncToken::class)->group(function () {
    Route::get('/grep-train/progress', [GrepTrainProgressController::class, 'show']);
    Route::put('/grep-train/progress', [GrepTrainProgressController::class, 'update']);
});
