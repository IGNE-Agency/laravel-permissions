<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\Contracts\SpaceEnum;

/**
 * The parts one permission name is rendered from: a subject's action in a space, plain or in a scope.
 *
 * @internal
 */
final readonly class NamedAction
{
    /**
     * @param  SpaceEnum|null  $space  null for a subject that uses no spaces
     * @param  ScopeEnum|null  $scope  null for the plain name
     */
    public function __construct(
        public Subject $subject,
        public PermissionActionEnum $action,
        public ?SpaceEnum $space,
        public ?ScopeEnum $scope,
    ) {}
}
