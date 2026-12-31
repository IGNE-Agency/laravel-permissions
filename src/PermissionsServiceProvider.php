<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\ResolvesRolePermissions;
use Igne\Permissions\Http\Middleware\EnsureSpaceAccess;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionServiceProvider as SpatiePermissionServiceProvider;

final class PermissionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(self::configFile(), 'permissions');

        $this->app->singleton(SubjectDiscovery::class);
        $this->app->bind(PermissionRegistry::class, PermissionRegistry::fromConfig(...));

        // An extender runs when the Gate is built, before any afterResolving callback, so these hooks
        // come before every before callback that grants, Spatie's or the app's own: the access rule can
        // only deny by answering first. Booting never resolves the Gate. The first-class callables
        // hand the Gate Closures, which it reflects on to skip guests.
        $this->app->extend(Gate::class, static function (Gate $gate): Gate {
            $gate->before((new SpaceAccessRule($gate))->resolve(...));
            $gate->before((new ActionClassResolver($gate))->resolve(...));
            $gate->before((new PermissionSpaceResolver($gate))->resolve(...));
            $gate->before((new ScopeResolver($gate))->resolve(...));
            $gate->before((new ImpliedActionResolver($gate))->resolve(...));

            return $gate;
        });
    }

    public function boot(): void
    {
        $this->publishes([
            self::configFile() => $this->app->configPath('permissions.php'),
        ], 'permissions-config');

        // The HTTP kernel hands the router the app's own aliases before any provider boots, so an app
        // that already uses the name keeps its middleware.
        $this->callAfterResolving(Router::class, static function (Router $router): void {
            if (! \array_key_exists(EnsureSpaceAccess::ALIAS, $router->getMiddleware())) {
                $router->aliasMiddleware(EnsureSpaceAccess::ALIAS, EnsureSpaceAccess::class);
            }
        });

        // Every provider registers before any boots, so this sees Spatie's provider wherever it sits
        // in the list. Naming its class loads nothing, so the check is safe without Spatie installed.
        // bindIf keeps a role lookup the app bound itself.
        if ($this->app->getProviders(SpatiePermissionServiceProvider::class) !== []) {
            $this->app->bindIf(ResolvesRolePermissions::class, SpatieRolePermissions::class);
        }
    }

    private static function configFile(): string
    {
        return \dirname(__DIR__).'/config/permissions.php';
    }
}
