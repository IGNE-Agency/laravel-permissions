<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests;

use Igne\Permissions\Http\Middleware\EnsureSpaceAccess;
use Igne\Permissions\PermissionAction;
use Igne\Permissions\PermissionsServiceProvider;
use Igne\Permissions\SubjectDiscovery;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;

final class PermissionsServiceProviderTest extends TestCase
{
    public function test_the_package_config_is_merged_with_its_defaults(): void
    {
        $this->assertSame([app_path()], Config::array('permissions.discover'));
        $this->assertSame([], Config::array('permissions.subjects'));
        $this->assertSame(':', Config::string('permissions.separator'));
        $this->assertSame(PermissionAction::class, Config::get('permissions.actions'));
        $this->assertNull(Config::get('permissions.spaces'));
        $this->assertSame('camel', Config::string('permissions.normalizer'));
        $this->assertNull(Config::get('permissions.prefix'));
        $this->assertSame(
            ['update' => [PermissionAction::VIEW], 'view' => [PermissionAction::VIEW_ANY]],
            Config::array('permissions.implied_actions'),
        );
        $this->assertTrue(Config::boolean('permissions.requires_access'));
    }

    public function test_app_config_wins_over_the_package_defaults(): void
    {
        Config::set('permissions', ['separator' => '.']);

        (new PermissionsServiceProvider(app()))->register();

        $this->assertSame('.', Config::string('permissions.separator'));
        $this->assertSame('camel', Config::string('permissions.normalizer'));
        $this->assertSame([], Config::array('permissions.subjects'));
    }

    public function test_discovery_is_one_instance_per_app(): void
    {
        $this->assertSame(app(SubjectDiscovery::class), app(SubjectDiscovery::class));
    }

    public function test_the_config_is_publishable_under_its_tag(): void
    {
        $this->assertSame(
            [\dirname(__DIR__).'/config/permissions.php' => app()->configPath('permissions.php')],
            ServiceProvider::pathsToPublish(PermissionsServiceProvider::class, 'permissions-config'),
        );
    }

    public function test_the_space_access_middleware_has_an_alias(): void
    {
        $this->assertSame(EnsureSpaceAccess::class, app(Router::class)->getMiddleware()['space']);
    }

    public function test_an_alias_the_app_registered_under_the_name_is_kept(): void
    {
        $router = app(Router::class);
        $router->aliasMiddleware('space', 'App\\Http\\Middleware\\Space');

        (new PermissionsServiceProvider(app()))->boot();

        $this->assertSame('App\\Http\\Middleware\\Space', $router->getMiddleware()['space']);
    }
}
