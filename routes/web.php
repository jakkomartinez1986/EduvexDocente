<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard.index')->name('dashboard');
    Route::livewire('calendario', 'pages::calendar.index')->name('calendar.index');
});

require __DIR__.'/settings.php';
// Identity & Security routes are loaded from routes/web/ subdirectories
$webDir = __DIR__.'/web';
foreach (glob($webDir.'/*/*.php') as $routeFile) {
    require $routeFile;
}

Route::middleware('throttle:20,1')->group(function (): void {
    Route::livewire('intake/student/{token}', 'pages::public.intake.student')->name('public.intake.student');
    Route::livewire('intake/representative/{token}', 'pages::public.intake.representative')->name('public.intake.representative');
    Route::livewire('intake/teacher/{token}', 'pages::public.intake.teacher')->name('public.intake.teacher');
});
