<?php

namespace App\Providers;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        $slowQueryMs = (int) config('database.slow_query_ms', 0);

        if ($slowQueryMs > 0) {
            DB::listen(function (QueryExecuted $query) use ($slowQueryMs): void {
                if ($query->time >= $slowQueryMs) {
                    Log::warning('db: consulta lenta', [
                        'ms' => round($query->time, 1),
                        'connection' => $query->connectionName,
                        'sql' => $query->sql,
                    ]);
                }
            });
        }
    }
}
