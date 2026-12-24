<?php

use App\Http\Controllers\OneBillController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Called by other services, not by people. Each controller checks who is calling.
Route::get('/webhooks/whatsapp',  [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive']);

Route::post('/1bill/{institution}/bill-inquiry', [OneBillController::class, 'inquiry']);
Route::post('/1bill/{institution}/bill-payment', [OneBillController::class, 'payment']);
