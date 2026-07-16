<?php

use Illuminate\Support\Facades\Route;
use Rushing\NotificationStatus\Http\Controllers\ReplayController;

Route::post('/replay', ReplayController::class)->name('notification-status.replay');
