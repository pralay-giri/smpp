<?php

use App\Http\Controllers\SmppController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/dlr', [SmppController::class, 'dlrCallback']);

Route::middleware('auth')->group(function () {
    Route::get('/connectors', [SmppController::class, 'listConnectors']);
    Route::get('/connectors/{cid}', [SmppController::class, 'showConnector']);
    Route::post('/connectors', [SmppController::class, 'addConnector']);
    Route::put('/connectors/{cid}', [SmppController::class, 'updateConnector']);
    Route::delete('/connectors/{cid}', [SmppController::class, 'removeConnector']);
    Route::post('/connectors/{cid}/start', [SmppController::class, 'startConnector']);
    Route::post('/connectors/{cid}/stop', [SmppController::class, 'stopConnector']);

    Route::post('/test/tcp', [SmppController::class, 'testTcp']);
    Route::post('/test/bind', [SmppController::class, 'testBind']);

    Route::post('/sms/send', [SmppController::class, 'sendSms']);
    Route::get('/sms/history', [SmppController::class, 'smsHistory']);
    Route::get('/sms/{id}/payloads', [SmppController::class, 'smsPayloads']);
    Route::get('/dlrs', [SmppController::class, 'dlrs']);

    Route::get('/logs', [SmppController::class, 'logs']);
    Route::get('/pdu-logs', [SmppController::class, 'pduLogs']);
});
