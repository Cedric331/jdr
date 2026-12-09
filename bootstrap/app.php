<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Les webhooks Stripe arrivent sans jeton CSRF, et c'est normal :
        // leur authenticite est verifiee par la signature du webhook
        // (middleware de Cashier), pas par la session.
        $middleware->validateCsrfTokens(except: ['stripe/*']);

        // Derriere nginx, toutes les requetes semblent venir du conteneur du
        // serveur web. Sans cette confiance, les limitations par adresse IP
        // rangent toute la table dans le meme seau : un joueur qui se trompe
        // trois fois de mot de passe bloque les autres. Vide en
        // developpement, ou il n'y a pas de proxy a croire.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : explode(',', $proxies));
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
