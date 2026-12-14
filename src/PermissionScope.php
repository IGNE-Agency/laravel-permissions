<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\HasLabel;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\Contracts\UsesScopes;

/**
 * The default scope set: the default of the "scopes" config key, which every {@see UsesScopes}
 * subject gets unless it lists its own.
 *
 * The values are stored data in every installing app; they never change.
 */
enum PermissionScope: string implements HasLabel, ScopeEnum
{
    case OWN = 'own';
    case RELATED = 'related';

    public function label(): string
    {
        return match ($this) {
            self::OWN => __('Only own'),
            self::RELATED => __('Only related'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::OWN => __('Requires an ownership check.'),
            self::RELATED => __('Requires a relation check.'),
        };
    }
}
