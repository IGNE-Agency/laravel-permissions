<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

/**
 * A {@see UsesActions} subject that gets more actions next to its own: the default actions, or
 * those of {@see UsesCustomActions}. Use it to add an action of another enum, or to add back
 * restore and destroy on a model without soft deletes (see the "soft_delete_actions" config key).
 */
interface ExtendActions extends UsesActions
{
    /**
     * The actions added after the subject's own; one it already has is not added twice.
     *
     * @return list<PermissionActionEnum>
     */
    public static function extendActions(): array;
}
