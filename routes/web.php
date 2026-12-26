<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/inscription/candidat', [AuthController::class, 'showCandidateRegistration'])->name('register.candidate');
    Route::post('/inscription/candidat', [AuthController::class, 'registerCandidate'])->middleware('throttle:5,1')->name('register.candidate.store');
    Route::get('/inscription/recruteur', [AuthController::class, 'showRecruiterRegistration'])->name('register.recruiter');
    Route::post('/inscription/recruteur', [AuthController::class, 'registerRecruiter'])->middleware('throttle:5,1')->name('register.recruiter.store');
    Route::get('/connexion', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/connexion', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.store');
});

Route::post('/deconnexion', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::get('/candidat/tableau-de-bord', [AuthController::class, 'candidateDashboard'])->middleware('auth')->name('candidate.dashboard');
Route::get('/recruteur/tableau-de-bord', [AuthController::class, 'recruiterDashboard'])->middleware('auth')->name('recruiter.dashboard');
