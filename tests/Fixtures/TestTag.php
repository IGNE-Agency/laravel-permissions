<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\UsesActions;
use Igne\Permissions\Contracts\UsesSpaces;
use Illuminate\Database\Eloquent\Model;

/**
 * A model without soft deletes on the default actions in every space: no restore or destroy.
 */
final class TestTag extends Model implements PermissionSubject, UsesActions, UsesSpaces
{
    use HasPermissionKey;
}
