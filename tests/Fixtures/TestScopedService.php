<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\UsesScopes;

/**
 * A class that is not a model but uses scopes, which is not allowed.
 */
final class TestScopedService implements PermissionSubject, UsesScopes
{
    use HasPermissionKey;
}
