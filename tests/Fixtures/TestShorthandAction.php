<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\UsesCustomActions;
use Igne\Permissions\PermissionAction;

/**
 * A subject that lists the ALL shorthand among its actions, which is not allowed.
 */
final class TestShorthandAction implements PermissionSubject, UsesCustomActions
{
    use HasPermissionKey;

    /**
     * @return list<PermissionActionEnum>
     */
    public static function actions(): array
    {
        return [PermissionAction::VIEW, PermissionAction::ALL];
    }
}
