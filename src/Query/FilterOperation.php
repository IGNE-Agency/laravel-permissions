<?php

declare(strict_types=1);

namespace Igne\Permissions\Query;

use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\NameVariants;

/**
 * A recorded onlyAction(), exceptAction(), onlyScope() or exceptScope() call, which applies to
 * every subject in every space.
 *
 * @internal
 */
final readonly class FilterOperation
{
    /**
     * @param  list<PermissionActionEnum>|null  $actions  the actions it matches; null for every action
     * @param  NameVariants  $variants  the names of those actions it matches
     */
    public function __construct(
        public bool $isOnly,
        public ?array $actions,
        public NameVariants $variants,
    ) {}
}
