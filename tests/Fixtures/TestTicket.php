<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Contracts\UsesCustomSpaces;
use Igne\Permissions\Contracts\UsesScopes;
use Illuminate\Database\Eloquent\Model;

/**
 * A model with the default scopes, own and related, in the ADMIN and PORTAL spaces. Without soft
 * deletes it has viewAny, view, create, update and delete; every one but create is scoped.
 */
final class TestTicket extends Model implements PermissionSubject, UsesCustomSpaces, UsesScopes
{
    use HasPermissionKey;

    /**
     * @return list<SpaceEnum>
     */
    public static function spaces(): array
    {
        return [TestSpace::ADMIN, TestSpace::PORTAL];
    }
}
