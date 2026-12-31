<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\PermissionSubject;

/**
 * An action class no test registers.
 */
final class TestUnregisteredAction implements PermissionSubject
{
    use HasPermissionKey;
}
