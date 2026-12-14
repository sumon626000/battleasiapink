<?php

namespace App\Providers;

use App\Mail\Transport\PhpMailTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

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
        // Custom `phpmail` mailer: uses PHP mail() (no proc_open, no SMTP auth needed).
        Mail::extend('phpmail', fn (array $config = []) => new PhpMailTransport());
        \App\Support\M03\RateLimits::register(); // M03/M05: per-player rate limiters
        \App\Support\M11\SupportLinks::register(); // M11: market orders as M18 ticket/dispute links + refund source
    }
}
