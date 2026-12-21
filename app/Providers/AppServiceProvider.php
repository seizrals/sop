<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Kata sandi: minimal 8 karakter, wajib gabungan huruf besar, huruf kecil, dan angka.
        Password::defaults(fn () => Password::min(8)->mixedCase()->numbers());
    }
}
