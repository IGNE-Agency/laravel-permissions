<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\UsesCustomActions;
use Igne\Permissions\Contracts\UsesScopes;
use Illuminate\Database\Eloquent\Model;

/**
 * A model with scopes whose action enum does not implement ScopesActions, so none of its actions
 * is scoped.
 */
final class TestMemo extends Model implements PermissionSubject, UsesCustomActions, UsesScopes
{
    use HasPermissionKey;

    /**
     * @return list<PermissionActionEnum>
     */
    public static function actions(): array
    {
        return TestCustomAction::cases();
    }
}
