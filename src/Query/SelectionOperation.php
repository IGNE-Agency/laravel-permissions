<?php

declare(strict_types=1);

namespace Igne\Permissions\Query;

use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\NameVariants;

/**
 * A recorded only(), except(), onlyFor() or exceptFor() call.
 *
 * @internal
 */
final readonly class SelectionOperation
{
    /**
     * @param  SpaceEnum|null  $space  the one space it is pinned to; null for every space
     * @param  NameVariants  $variants  the names of the selected actions it selects
     */
    public function __construct(
        public bool $isOnly,
        public ?SpaceEnum $space,
        public Selection $selection,
        public NameVariants $variants,
    ) {}

    public function appliesTo(?SpaceEnum $space): bool
    {
        return $this->space === null || $this->space === $space;
    }
}
