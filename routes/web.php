<?php
use Illuminate\Support\Facades\Route;

Route::view('/', 'app'); // single-page UI; all data comes from /api with a Sanctum token
