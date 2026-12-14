<?php

use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    App\Providers\M19SystemServiceProvider::class, // Module 19: scheduler heartbeats
];
