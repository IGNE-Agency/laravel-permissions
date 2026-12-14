<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

/**
 * A {@see UsesSpaces} subject without some of its spaces: every space, or those of
 * {@see UsesCustomSpaces}, minus the ones listed. The subject has no names in them.
 */
interface ExceptSpaces extends UsesSpaces
{
    /**
     * @return list<SpaceEnum>
     */
    public static function exceptSpaces(): array;
}
