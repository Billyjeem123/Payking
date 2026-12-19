<?php

namespace App\Http\Middleware;

use App\Services\Bridge\BridgeSettings;
use Closure;
use Illuminate\Http\Request;

class LoadBridgeSettings
{
    public function handle(Request $request, Closure $next)
    {
        $original = config('bridge');
        try {
            app(BridgeSettings::class)->apply();
            return $next($request);
        } finally {
            config(['bridge' => $original]);
        }
    }
}
