<?php

namespace App\Providers;

use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        Horizon::auth(function ($request) {
            return true;
        });
    }

    protected function gate(): void
    {
        \Illuminate\Support\Facades\Gate::define('viewHorizon', function ($user) {
            return true;
        });
    }
}
