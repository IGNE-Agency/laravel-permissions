<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

/**
 * A {@see UsesScopes} subject without some of its scopes: the default scopes, or those of
 * {@see UsesCustomScopes}, minus the ones listed. It leaves out what {@see ExtendScopes} adds too.
 */
interface ExceptScopes extends UsesScopes
{
    /**
     * @return list<ScopeEnum>
     */
    public static function exceptScopes(): array;
}
