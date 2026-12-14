<?php

declare(strict_types=1);

namespace Igne\Permissions\Query;

use Igne\Permissions\NameVariants;
use Igne\Permissions\SelectedActions;

/**
 * A recorded onlyAction(), exceptAction(), onlyScope() or exceptScope() call, which applies to
 * every subject in every space.
 *
 * @internal
 */
final readonly class FilterOperation
{
    /**
     * @param  SelectedActions  $actions  the actions it matches
     * @param  NameVariants  $variants  the names of those actions it matches
     */
    public function __construct(
        public bool $isOnly,
        public SelectedActions $actions,
        public NameVariants $variants,
    ) {}
}
