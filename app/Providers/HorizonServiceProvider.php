<?php

namespace App\Providers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        Horizon::auth(function ($request) {
            if (app()->environment('local')) {
                return true;
            }

            $admin = Auth::guard('admin')->user();

            return $admin !== null && (!isset($admin->is_active) || (bool) $admin->is_active);
        });
    }

    /**
     * Register the Horizon gate.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', function ($user = null) {
            if (app()->environment('local')) {
                return true;
            }

            $admin = Auth::guard('admin')->user();

            return $admin !== null && (!isset($admin->is_active) || (bool) $admin->is_active);
        });
    }
}
