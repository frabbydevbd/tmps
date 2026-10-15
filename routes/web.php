<?php

use App\Http\Controllers\v1\Authentication\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/login-process', [AuthController::class, 'loginProcess']);
Route::get('/', function () {
    return view('welcome');
});
