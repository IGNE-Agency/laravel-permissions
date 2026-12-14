<?php

declare(strict_types=1);

namespace Igne\Permissions\Query;

use Igne\Permissions\SelectedActions;
use Igne\Permissions\Subject;

/**
 * One subject of a selection with the actions selected for it.
 *
 * @internal
 */
final readonly class SelectedSubject
{
    public function __construct(
        public Subject $subject,
        public SelectedActions $actions,
    ) {}

    /**
     * The actions joined with those already selected; every action wins.
     */
    public function withActions(SelectedActions $actions): self
    {
        return new self($this->subject, $this->actions->merge($actions));
    }
}
