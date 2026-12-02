<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/inicio';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Login de SíNotifico: pocos intentos por cuenta y un tope por IP.
        RateLimiter::for('sinotifico-login', function (Request $request) {
            $correo = strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(config('sinotifico.login_intentos_por_cuenta'))
                    ->by('sinotifico-login:'.$correo.'|'.$request->ip()),
                Limit::perMinute(config('sinotifico.login_intentos_por_ip'))
                    ->by('sinotifico-login-ip:'.$request->ip()),
            ];
        });

        // Consulta de un poder por folio (/validar_folio_abogado, pública).
        // El folio es un consecutivo: sin tope se recorren todos y se ven
        // nombres y representantes. Quien teclea un folio hace pocas consultas
        // (las vistas esperan 400 ms entre teclas). El personal con sesión se
        // cuenta por usuario y con más margen.
        RateLimiter::for('folio-poder', function (Request $request) {
            if ($request->user()) {
                return Limit::perMinute(120)->by('folio-poder-usuario:'.$request->user()->id);
            }

            return [
                Limit::perMinute(30)->by('folio-poder-min:'.$request->ip()),
                Limit::perHour(300)->by('folio-poder-hora:'.$request->ip()),
            ];
        });
    }
}
