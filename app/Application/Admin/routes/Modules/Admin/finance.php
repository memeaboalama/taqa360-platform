<?php

use App\Application\Admin\Controllers\Api\FinanceController;
use Illuminate\Support\Facades\Route;

Route::prefix('finance')->middleware('throttle:60,1')->controller(FinanceController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/agreements', 'createAgreement');
    Route::post('/agreements/{agreementId}/accept', 'acceptAgreement');
    Route::post('/agreements/{agreementId}/stages/{stageId}/payments', 'createPayment');
    Route::post('/payments/{paymentId}/verify', 'verifyPayment');
    Route::post('/stages/{stageId}/review', 'reviewStage');
    Route::post('/settlements', 'createSettlement');
    Route::post('/settlements/{settlementId}/{action}', 'updateSettlement')
        ->whereIn('action', ['approve', 'start', 'confirm', 'fail', 'cancel']);
});
