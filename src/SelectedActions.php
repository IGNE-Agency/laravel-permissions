<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Closure;
use Igne\Permissions\Contracts\PermissionActionEnum;

/**
 * Which actions of a subject to render: every action it has, only the listed ones, or none.
 *
 * @internal
 */
final readonly class SelectedActions
{
    /**
     * @param  list<PermissionActionEnum>  $actions  the listed actions; unused when every action is selected
     */
    private function __construct(
        private bool $isEvery,
        private array $actions,
    ) {}

    /**
     * Every action of the subject, whichever it has.
     */
    public static function every(): self
    {
        return new self(true, []);
    }

    /**
     * Only the listed actions.
     *
     * @param  list<PermissionActionEnum>  $actions
     */
    public static function only(array $actions): self
    {
        return new self(false, array_values(array_unique($actions, SORT_REGULAR)));
    }

    public static function none(): self
    {
        return new self(false, []);
    }

    /**
     * The listed actions, or every action when the list holds {@see PermissionAction::ALL}.
     *
     * @param  list<PermissionActionEnum>  $actions
     */
    public static function fromList(array $actions): self
    {
        return collect($actions)->contains(PermissionDefaults::isShorthand(...)) ? self::every() : self::only($actions);
    }

    public function isEvery(): bool
    {
        return $this->isEvery;
    }

    public function isNone(): bool
    {
        return ! $this->isEvery && $this->actions === [];
    }

    /**
     * The actions of both; every action wins.
     */
    public function merge(self $other): self
    {
        if ($this->isEvery || $other->isEvery) {
            return self::every();
        }

        return self::only([...$this->actions, ...$other->actions]);
    }

    /**
     * The selection narrowed to what the subject has: every action stays every action unless the
     * subject has none, and a list keeps the actions the subject supports.
     */
    public function forSubject(Subject $subject): self
    {
        if ($this->isEvery) {
            return $subject->actions() === [] ? self::none() : self::every();
        }

        return self::only(array_values(array_filter($this->actions, $subject->supports(...))));
    }

    /**
     * The subject's actions this selection holds, in the order of the selection.
     *
     * @return list<PermissionActionEnum>
     */
    public function of(Subject $subject): array
    {
        return $this->isEvery ? $subject->actions() : $this->actions;
    }

    /**
     * The first listed action that passes the test; null when none does, and always for every action.
     *
     * @param  Closure(PermissionActionEnum): bool  $test
     */
    public function firstListed(Closure $test): ?PermissionActionEnum
    {
        return collect($this->actions)->first($test);
    }
}
