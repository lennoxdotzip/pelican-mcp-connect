<?php

namespace Lennoxdotzip\McpConnect\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Route;
use Lennoxdotzip\McpConnect\Access\Settings;
use Lennoxdotzip\McpConnect\Http\McpController;
use Lennoxdotzip\McpConnect\Http\OAuthController;

final class McpConnectRoutesProvider extends RouteServiceProvider
{
    public function boot(): void
    {
        // No middleware group: applications send a token and never a cookie, so there is no
        // session to start and nothing a forged request could use.
        $this->routes(function () {
            $path = Settings::PATH;

            Route::match(['GET', 'POST', 'DELETE'], $path, McpController::class)->name('mcp-connect.endpoint');

            Route::post("$path/register", [OAuthController::class, 'register'])->name('mcp-connect.register');
            Route::post("$path/token", [OAuthController::class, 'token'])->name('mcp-connect.token');
            Route::post("$path/revoke", [OAuthController::class, 'revoke'])->name('mcp-connect.revoke');

            // Clients look in different places. The ones without a path are for older clients.
            foreach (["/$path", ''] as $suffix) {
                Route::get(".well-known/oauth-protected-resource$suffix", [OAuthController::class, 'protectedResource']);
                Route::get(".well-known/oauth-authorization-server$suffix", [OAuthController::class, 'authorizationServer']);
                Route::get(".well-known/openid-configuration$suffix", [OAuthController::class, 'authorizationServer']);
            }

            Route::get("$path/.well-known/openid-configuration", [OAuthController::class, 'authorizationServer']);
        });
    }
}
