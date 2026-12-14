<?php

declare(strict_types=1);

namespace Igne\Permissions\Query;

use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\SelectedActions;

/**
 * A resolved only() or except() selection: its subjects with their actions, and its bare actions,
 * which apply to every subject that lists them.
 *
 * @internal
 */
final readonly class Selection
{
    /**
     * @param  array<string, SelectedSubject>  $subjectsById
     * @param  list<PermissionActionEnum>  $bareActions
     */
    public function __construct(
        public array $subjectsById = [],
        public array $bareActions = [],
    ) {}

    /**
     * Add a subject; a subject already selected gets the actions of both.
     */
    public function withSubject(SelectedSubject $added): self
    {
        $id = $added->subject->id();
        $existing = $this->subjectsById[$id] ?? new SelectedSubject($added->subject, SelectedActions::none());

        return new self(
            [...$this->subjectsById, $id => $existing->withActions($added->actions)],
            $this->bareActions,
        );
    }

    public function withBareAction(PermissionActionEnum $action): self
    {
        return new self($this->subjectsById, [...$this->bareActions, $action]);
    }
}
