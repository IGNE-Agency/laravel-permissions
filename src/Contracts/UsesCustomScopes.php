<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

/**
 * A {@see UsesScopes} subject that lists its own scopes instead of the default ones.
 */
interface UsesCustomScopes extends UsesScopes
{
    /**
     * @return list<ScopeEnum>
     */
    public static function scopes(): array;
}
