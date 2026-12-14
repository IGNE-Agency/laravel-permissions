<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\ExceptActions;
use Igne\Permissions\Contracts\ExceptSpaces;
use Igne\Permissions\Contracts\ExtendActions;
use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\PermissionAction;
use Illuminate\Database\Eloquent\Model;

/**
 * A model without soft deletes that refines the defaults: destroy and the app's read added back
 * (view is already there), create left out, and every space but GUEST.
 */
final class TestLabel extends Model implements ExceptActions, ExceptSpaces, ExtendActions, PermissionSubject
{
    use HasPermissionKey;

    /**
     * @return list<PermissionActionEnum>
     */
    public static function extendActions(): array
    {
        return [PermissionAction::DESTROY, TestCustomAction::READ, PermissionAction::VIEW];
    }

    /**
     * @return list<PermissionActionEnum>
     */
    public static function exceptActions(): array
    {
        return [PermissionAction::CREATE];
    }

    /**
     * @return list<SpaceEnum>
     */
    public static function exceptSpaces(): array
    {
        return [TestSpace::GUEST];
    }
}
