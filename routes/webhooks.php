<?php

use App\Http\Controllers\GhnWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/ghn/{key}', GhnWebhookController::class);
