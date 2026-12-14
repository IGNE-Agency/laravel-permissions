<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Countable;
use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\PermissionEnum;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Exceptions\PermissionException;
use Igne\Permissions\Query\FilterOperation;
use Igne\Permissions\Query\SelectedSubject;
use Igne\Permissions\Query\Selection;
use Igne\Permissions\Query\SelectionOperation;
use Illuminate\Support\Collection;
use IteratorAggregate;
use Traversable;

/**
 * Immutable list builder over one or more spaces: the spaces given to in(), or without in() the
 * subjects that use no spaces plus every space.
 * Lists never carry the space placeholder.
 *
 * The operations are recorded in order and replayed per space:
 *
 *   - when the first operation is only(), the list starts empty and each only() adds its names;
 *   - otherwise the list starts as the whole space and each only() caps every subject it names to
 *     exactly the listed names, leaving other subjects whole;
 *   - each except() removes its names;
 *   - onlyAction() and onlyScope() narrow the list to the names of those actions or scopes, on
 *     every subject; exceptAction() removes the plain and scoped names of those actions, and
 *     exceptScope() the scoped names of those scopes.
 *
 * onlyFor() and exceptFor() pin an operation to one space. withAccess() keeps each space's access
 * permission whatever the operations select. The result follows the space's own order.
 *
 * A selection is one item or a list of items. An item is a subject (all of its actions), a bare
 * action (that action on every subject that lists it), a [subject, actions] pair, or a
 * subject-class => actions entry. A second $actions argument applies to every subject in the
 * selection. {@see PermissionAction::ALL} stands for every action of the subject:
 *
 *   ->only([Post::class, PermissionAction::VIEW])            // Post whole, view on everything
 *   ->only([[Post::class, [PermissionAction::VIEW]]])        // Post's view only
 *   ->only([Post::class => [PermissionAction::VIEW]])         // the same, keyed
 *   ->only([Post::class, Comment::class], PermissionAction::VIEW)
 *
 * A third $scopes argument selects scoped names instead. Without it, only() selects the plain
 * names and except() removes the plain names with every scoped one:
 *
 *   ->only(Post::class, PermissionAction::UPDATE, PermissionScope::OWN)   // post:update:own
 *   ->only(Post::class, PermissionAction::ALL, PermissionScope::OWN)      // every scoped action, own
 *   ->except(Post::class, PermissionAction::UPDATE)                       // update, update:own, update:related
 *
 * @implements IteratorAggregate<int, string>
 */
final class PermissionQuery implements Countable, IteratorAggregate
{
    /**
     * @param  list<SpaceEnum|null>  $spaces
     * @param  list<SelectionOperation|FilterOperation>  $operations
     */
    private function __construct(
        private readonly PermissionRegistry $registry,
        private readonly array $spaces,
        private array $operations = [],
        private bool $withAccess = false,
    ) {}

    /**
     * @param  list<SpaceEnum>|null  $spaces  null for every space and the subjects without one
     */
    public static function for(PermissionRegistry $registry, ?array $spaces): self
    {
        if ($spaces === []) {
            throw PermissionException::invalidSelection('in() needs at least one space');
        }

        return new self($registry, $spaces ?? $registry->spacesAndNone());
    }

    /**
     * Keep each space's access permission in the result, even when only() leaves it out.
     */
    public function withAccess(): self
    {
        $clone = clone $this;
        $clone->withAccess = true;

        return $clone;
    }

    /**
     * @param  class-string<PermissionSubject>|PermissionSubject|PermissionEnum|PermissionActionEnum|array<mixed>  $selection
     * @param  PermissionActionEnum|list<PermissionActionEnum>|null  $actions
     * @param  ScopeEnum|list<ScopeEnum>|null  $scopes  the scoped names to add; null adds the plain names
     */
    public function only(string|PermissionSubject|PermissionEnum|PermissionActionEnum|array $selection, PermissionActionEnum|array|null $actions = null, ScopeEnum|array|null $scopes = null): self
    {
        return $this->withOperation(true, null, $selection, $actions, $scopes);
    }

    /**
     * @param  class-string<PermissionSubject>|PermissionSubject|PermissionEnum|PermissionActionEnum|array<mixed>  $selection
     * @param  PermissionActionEnum|list<PermissionActionEnum>|null  $actions
     * @param  ScopeEnum|list<ScopeEnum>|null  $scopes  the scoped names to remove; null removes the plain names and every scoped one
     */
    public function except(string|PermissionSubject|PermissionEnum|PermissionActionEnum|array $selection, PermissionActionEnum|array|null $actions = null, ScopeEnum|array|null $scopes = null): self
    {
        return $this->withOperation(false, null, $selection, $actions, $scopes);
    }

    /**
     * Like only(), for one space; the other spaces are unaffected.
     *
     * @param  class-string<PermissionSubject>|PermissionSubject|PermissionEnum|PermissionActionEnum|array<mixed>  $selection
     * @param  PermissionActionEnum|list<PermissionActionEnum>|null  $actions
     * @param  ScopeEnum|list<ScopeEnum>|null  $scopes
     */
    public function onlyFor(SpaceEnum $space, string|PermissionSubject|PermissionEnum|PermissionActionEnum|array $selection, PermissionActionEnum|array|null $actions = null, ScopeEnum|array|null $scopes = null): self
    {
        return $this->withOperation(true, $space, $selection, $actions, $scopes);
    }

    /**
     * Like except(), for one space; the other spaces are unaffected.
     *
     * @param  class-string<PermissionSubject>|PermissionSubject|PermissionEnum|PermissionActionEnum|array<mixed>  $selection
     * @param  PermissionActionEnum|list<PermissionActionEnum>|null  $actions
     * @param  ScopeEnum|list<ScopeEnum>|null  $scopes
     */
    public function exceptFor(SpaceEnum $space, string|PermissionSubject|PermissionEnum|PermissionActionEnum|array $selection, PermissionActionEnum|array|null $actions = null, ScopeEnum|array|null $scopes = null): self
    {
        return $this->withOperation(false, $space, $selection, $actions, $scopes);
    }

    /**
     * Keep only the names of these actions, plain and scoped, on every subject.
     *
     * @param  PermissionActionEnum|list<PermissionActionEnum>  $actions
     */
    public function onlyAction(PermissionActionEnum|array $actions): self
    {
        return $this->withFilter(new FilterOperation(true, $this->filterActions($actions), NameVariants::all()));
    }

    /**
     * Remove the names of these actions, plain and scoped, on every subject.
     *
     * @param  PermissionActionEnum|list<PermissionActionEnum>  $actions
     */
    public function exceptAction(PermissionActionEnum|array $actions): self
    {
        return $this->withFilter(new FilterOperation(false, $this->filterActions($actions), NameVariants::all()));
    }

    /**
     * Keep only the scoped names of these scopes, on every subject.
     *
     * @param  ScopeEnum|list<ScopeEnum>  $scopes
     */
    public function onlyScope(ScopeEnum|array $scopes): self
    {
        return $this->withFilter(new FilterOperation(true, null, NameVariants::scoped($this->scopeList($scopes))));
    }

    /**
     * Remove the scoped names of these scopes, on every subject.
     *
     * @param  ScopeEnum|list<ScopeEnum>  $scopes
     */
    public function exceptScope(ScopeEnum|array $scopes): self
    {
        return $this->withFilter(new FilterOperation(false, null, NameVariants::scoped($this->scopeList($scopes))));
    }

    /**
     * The selected names, space by space in the space's own order.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_values(collect($this->spaces)
            ->flatMap($this->namesIn(...))
            ->unique()
            ->all());
    }

    public function count(): int
    {
        return \count($this->names());
    }

    /**
     * @return Traversable<int, string>
     */
    public function getIterator(): Traversable
    {
        yield from $this->names();
    }

    /**
     * Record an only() or except(). The selection is resolved and checked here, at the call site.
     * Without scopes, only() selects the plain names and except() every name.
     */
    private function withOperation(bool $isOnly, ?SpaceEnum $space, mixed $selection, mixed $actions, mixed $scopes): self
    {
        $scopeList = $scopes === null ? null : $this->scopeList($scopes);

        $clone = clone $this;
        $clone->operations = [...$this->operations, new SelectionOperation(
            $isOnly,
            $space,
            $this->selection($selection, $actions, $scopeList),
            match (true) {
                $scopeList !== null => NameVariants::scoped($scopeList),
                $isOnly => NameVariants::plain(),
                default => NameVariants::all(),
            },
        )];

        return $clone;
    }

    private function withFilter(FilterOperation $filter): self
    {
        $clone = clone $this;
        $clone->operations = [...$this->operations, $filter];

        return $clone;
    }

    /**
     * Replay the operations that apply to the space, then keep the space's own order.
     *
     * @return list<string>
     */
    private function namesIn(?SpaceEnum $space): array
    {
        $operations = collect($this->operations)
            ->filter(static fn (SelectionOperation|FilterOperation $operation): bool => $operation instanceof FilterOperation || $operation->appliesTo($space))
            ->values();

        $first = $operations->first();
        $restrict = $first instanceof SelectionOperation && $first->isOnly;

        $kept = $operations->reduce(
            fn (Collection $names, SelectionOperation|FilterOperation $operation): Collection => $this->applied($names, $operation, $restrict, $space),
            collect($restrict ? [] : $this->registry->spaceNames($space)),
        );

        if ($this->withAccess && $space !== null) {
            $kept->push($this->registry->accessName($space));
        }

        return array_values(collect($this->registry->spaceNames($space))->intersect($kept)->all());
    }

    /**
     * One operation of the replay. A filter keeps or removes its names; only() and except() apply
     * one selected subject at a time: except() removes the subject's selected names, and only()
     * adds them when restricting, or caps the subject to them otherwise.
     *
     * @param  Collection<int, string>  $names
     * @return Collection<int, string>
     */
    private function applied(Collection $names, SelectionOperation|FilterOperation $operation, bool $restrict, ?SpaceEnum $space): Collection
    {
        if ($operation instanceof FilterOperation) {
            $filtered = $this->filteredNames($operation, $space);

            return $operation->isOnly ? $names->intersect($filtered) : $names->diff($filtered);
        }

        foreach ($this->selectedIn($operation, $space) as $selected) {
            $selectedNames = $this->registry->namesOf($selected->subject, $selected->actions, $space, $operation->variants);

            $names = match (true) {
                ! $operation->isOnly => $names->diff($selectedNames),
                $restrict => $names->merge($selectedNames),
                default => $names->diff($this->registry->namesOf($selected->subject, null, $space, NameVariants::all()))->merge($selectedNames),
            };
        }

        return $names;
    }

    /**
     * The names a filter matches, on every subject in the space.
     *
     * @return list<string>
     */
    private function filteredNames(FilterOperation $filter, ?SpaceEnum $space): array
    {
        return array_values(collect($this->registry->subjects())
            ->reject(static fn (Subject $subject): bool => $filter->actions !== null && $subject->actions() === [])
            ->flatMap(fn (Subject $subject): array => $this->registry->namesOf(
                $subject,
                $filter->actions === null ? null : self::actionsOf($subject, $filter->actions),
                $space,
                $filter->variants,
            ))
            ->all());
    }

    /**
     * The operation's subjects with their actions, the bare actions merged into every subject in
     * the space that lists them.
     *
     * @return list<SelectedSubject>
     */
    private function selectedIn(SelectionOperation $operation, ?SpaceEnum $space): array
    {
        $bareActions = $operation->selection->bareActions;

        $selection = collect($this->registry->subjects())
            ->filter(static fn (Subject $subject): bool => $subject->rendersIn($space))
            ->map(static fn (Subject $subject): SelectedSubject => new SelectedSubject($subject, self::actionsOf($subject, $bareActions)))
            ->reject(static fn (SelectedSubject $bare): bool => $bare->actions === [])
            ->reduce(static fn (Selection $selection, SelectedSubject $bare): Selection => $selection->withSubject($bare), $operation->selection);

        return array_values($selection->subjectsById);
    }

    /**
     * The actions of the list the subject lists; null, every action, for {@see PermissionAction::ALL}
     * on a subject with actions.
     *
     * @param  list<PermissionActionEnum>  $actions
     * @return list<PermissionActionEnum>|null
     */
    private static function actionsOf(Subject $subject, array $actions): ?array
    {
        if (collect($actions)->contains(PermissionDefaults::isShorthand(...))) {
            return $subject->actions() === [] ? [] : null;
        }

        return array_values(array_filter($actions, $subject->supports(...)));
    }

    /**
     * Resolve a selection into its subjects with their actions, and its bare actions.
     *
     * @param  list<ScopeEnum>|null  $scopes
     */
    private function selection(mixed $selection, mixed $actions, ?array $scopes): Selection
    {
        $sharedActions = $actions === null ? null : $this->actionList($actions);
        $items = \is_array($selection) ? $selection : [$selection];

        if ($items === []) {
            throw PermissionException::invalidSelection('select at least one subject or action');
        }

        return collect($items)
            ->map(fn (mixed $item, int|string $key): SelectedSubject|PermissionActionEnum => $this->entry($item, $key, $sharedActions, $scopes))
            ->reduce(static fn (Selection $selection, SelectedSubject|PermissionActionEnum $entry): Selection => $entry instanceof SelectedSubject
                ? $selection->withSubject($entry)
                : $selection->withBareAction($entry), new Selection);
    }

    /**
     * One item of a selection: a subject with its actions, or a bare action without a subject.
     *
     * @param  list<PermissionActionEnum>|null  $sharedActions
     * @param  list<ScopeEnum>|null  $scopes
     */
    private function entry(mixed $item, int|string $key, ?array $sharedActions, ?array $scopes): SelectedSubject|PermissionActionEnum
    {
        if (\is_int($key) && ! $item instanceof PermissionActionEnum && ! \is_array($item)) {
            return $this->subjectWithActions($item, $sharedActions, $scopes);
        }

        $this->assertNoSharedActions($sharedActions);

        return match (true) {
            \is_string($key) => $this->subjectWithActions($key, $this->actionList($item), $scopes),
            $item instanceof PermissionActionEnum => $this->listedAction($item),
            \is_array($item) => $this->subjectWithActions($item[0] ?? null, $this->actionList($item[1] ?? null), $scopes),
            default => throw PermissionException::invalidSelection('expected a subject, an action, a [subject, actions] pair or a keyed entry'),
        };
    }

    /**
     * A subject with the actions selected for it; {@see PermissionAction::ALL} selects every action.
     * With scopes, the subject must have each of them, and each listed action must be scoped.
     *
     * @param  list<PermissionActionEnum>|null  $actions
     * @param  list<ScopeEnum>|null  $scopes
     */
    private function subjectWithActions(mixed $input, ?array $actions, ?array $scopes): SelectedSubject
    {
        $subject = $this->registry->subject($input);
        $actions = $actions === null ? null : self::actionsOrEvery($actions);
        $unsupported = collect($actions ?? [])->first(static fn (PermissionActionEnum $action): bool => ! $subject->supports($action));

        if ($unsupported !== null) {
            throw PermissionException::unsupportedAction($subject, $unsupported);
        }

        $unsupportedScope = collect($scopes ?? [])->first(static fn (ScopeEnum $scope): bool => ! $subject->supportsScope($scope));

        if ($unsupportedScope !== null) {
            throw PermissionException::unsupportedScope($subject, $unsupportedScope);
        }

        $unscoped = $scopes === null ? null : collect($actions ?? [])->first(static fn (PermissionActionEnum $action): bool => ! $subject->isScoped($action));

        if ($unscoped !== null) {
            throw PermissionException::unscopedAction($subject, $unscoped);
        }

        return new SelectedSubject($subject, $actions);
    }

    /**
     * @param  list<PermissionActionEnum>  $actions
     * @return list<PermissionActionEnum>|null
     */
    private static function actionsOrEvery(array $actions): ?array
    {
        return collect($actions)->contains(PermissionDefaults::isShorthand(...)) ? null : $actions;
    }

    private function listedAction(PermissionActionEnum $action): PermissionActionEnum
    {
        if (PermissionDefaults::isShorthand($action)) {
            return $action;
        }

        return collect($this->registry->subjects())->contains(static fn (Subject $subject): bool => $subject->supports($action))
            ? $action
            : throw PermissionException::invalidSelection(\sprintf('no registered subject lists action [%s]', $action->value));
    }

    /**
     * @param  list<PermissionActionEnum>|null  $sharedActions
     */
    private function assertNoSharedActions(?array $sharedActions): void
    {
        if ($sharedActions !== null) {
            throw PermissionException::invalidSelection('a second actions argument applies to subjects only; pair actions with each subject instead');
        }
    }

    /**
     * @return list<PermissionActionEnum>
     */
    private function actionList(mixed $actions): array
    {
        return array_values(collect(\is_array($actions) ? $actions : [$actions])
            ->map(static fn (mixed $action): PermissionActionEnum => $action instanceof PermissionActionEnum
                ? $action
                : throw PermissionException::invalidSelection('actions must be action enum cases'))
            ->all());
    }

    /**
     * @return list<PermissionActionEnum>|null
     */
    private function filterActions(mixed $actions): ?array
    {
        return self::actionsOrEvery($this->actionList($actions));
    }

    /**
     * @return list<ScopeEnum>
     */
    private function scopeList(mixed $scopes): array
    {
        $list = \is_array($scopes) ? $scopes : [$scopes];

        if ($list === []) {
            throw PermissionException::invalidSelection('select at least one scope');
        }

        return array_values(collect($list)
            ->map(static fn (mixed $scope): ScopeEnum => $scope instanceof ScopeEnum
                ? $scope
                : throw PermissionException::invalidSelection('scopes must be scope enum cases'))
            ->all());
    }
}
