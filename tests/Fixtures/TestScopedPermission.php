<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\ResolvesPermissions;
use Igne\Permissions\Contracts\PermissionEnum;
use Igne\Permissions\Contracts\UsesScopes;

/**
 * A permission enum that uses scopes, which is not allowed: a case has no record to check.
 */
enum TestScopedPermission: string implements PermissionEnum, UsesScopes
{
    use ResolvesPermissions;

    case REPORT = 'report';
}
