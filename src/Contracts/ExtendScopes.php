<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

/**
 * A {@see UsesScopes} subject that gets more scopes next to its own: the default scopes, or those
 * of {@see UsesCustomScopes}.
 */
interface ExtendScopes extends UsesScopes
{
    /**
     * The scopes added after the subject's own; one it already has is not added twice.
     *
     * @return list<ScopeEnum>
     */
    public static function extendScopes(): array;
}
