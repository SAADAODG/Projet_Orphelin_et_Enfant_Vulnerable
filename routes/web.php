<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PageLegaleController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PlainteController;
use App\Support\ChiffresPublics;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes - Pupilles de la Nation (DAPPN)
|--------------------------------------------------------------------------
*/

// --- Routes Publiques ---
Route::get('/', function () {
    return view('public.home', ['chiffres' => ChiffresPublics::actuels()]);
})->name('public.home');

Route::get('/plainte', [PlainteController::class, 'create'])->name('public.plainte');
Route::post('/plainte', [PlainteController::class, 'store'])->name('public.plainte.store');
Route::get('/plainte/merci', [PlainteController::class, 'merci'])->name('public.plainte.merci');

Route::get('/a-propos', function () {
    return view('public.about');
})->name('public.about');

// Questions fréquentes : section FAQ de la page d'accueil (config/accueil.php) ; l'ancienne page y renvoie
Route::get('/questions-frequentes', fn () => redirect()->to(route('public.home') . '#faq', 301))->name('public.faq');
// Pages légales : contenu tiré de docs/public/
Route::get('/confidentialite', [PageLegaleController::class, 'confidentialite'])->name('public.confidentialite');
Route::get('/cgu', [PageLegaleController::class, 'cgu'])->name('public.cgu');
Route::get('/mentions-legales', [PageLegaleController::class, 'mentionsLegales'])->name('public.mentions-legales');

// --- Routes Authentification ---
Route::middleware('guest')->group(function () {
    Route::get('/login', function () {
        return view('login');
    })->name('login');

    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->name('password.email');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');

// --- Routes Administration (Espace Agent & DAPPN) ---
Route::middleware('auth')->prefix('admin')->group(base_path('routes/admin.php'));
