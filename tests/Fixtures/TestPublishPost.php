<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Contracts\UsesCustomSpaces;

/**
 * An action class in the ADMIN space, run on a {@see TestPost}: {@see TestPostPolicy::testPublishPost()}
 * decides for a post.
 */
final class TestPublishPost implements PermissionSubject, UsesCustomSpaces
{
    use HasPermissionKey;

    /**
     * @return list<SpaceEnum>
     */
    public static function spaces(): array
    {
        return [TestSpace::ADMIN];
    }
}
