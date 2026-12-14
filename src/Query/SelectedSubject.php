<?php

declare(strict_types=1);

namespace Igne\Permissions\Query;

use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Subject;

/**
 * One subject of a selection with the actions selected for it.
 *
 * @internal
 */
final readonly class SelectedSubject
{
    /**
     * @param  list<PermissionActionEnum>|null  $actions  null for every action
     */
    public function __construct(
        public Subject $subject,
        public ?array $actions,
    ) {}

    /**
     * The actions joined with those already selected; every action (null) wins.
     *
     * @param  list<PermissionActionEnum>|null  $actions
     */
    public function withActions(?array $actions): self
    {
        if ($this->actions === null || $actions === null) {
            return new self($this->subject, null);
        }

        return new self($this->subject, array_values(array_unique([...$this->actions, ...$actions], SORT_REGULAR)));
    }
}
