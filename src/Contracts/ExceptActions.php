<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

/**
 * A {@see UsesActions} subject without some of its actions: the default actions, or those of
 * {@see UsesCustomActions}, minus the ones listed. It leaves out what {@see ExtendActions} adds too.
 */
interface ExceptActions extends UsesActions
{
    /**
     * @return list<PermissionActionEnum>
     */
    public static function exceptActions(): array;
}
