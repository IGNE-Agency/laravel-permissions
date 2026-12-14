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
 * @phpstan-type Selected array<string, array{subject: Subject, actions: list<PermissionActionEnum>|null}>
 * @phpstan-type Filter array{actions: list<PermissionActionEnum>|null, variants: list<ScopeEnum|null>|null}
 * @phpstan-type Operation array{type: string, space: SpaceEnum|null, subjects: Selected, actions: list<PermissionActionEnum>, variants: list<ScopeEnum|null>|null, filter: Filter|null}
 *
 * @implements IteratorAggregate<int, string>
 */
final class PermissionQuery implements Countable, IteratorAggregate
{
    /**
     * @param  list<SpaceEnum|null>  $spaces
     * @param  list<Operation>  $operations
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
        return $this->withOperation('only', null, $selection, $actions, $scopes);
    }

    /**
     * @param  class-string<PermissionSubject>|PermissionSubject|PermissionEnum|PermissionActionEnum|array<mixed>  $selection
     * @param  PermissionActionEnum|list<PermissionActionEnum>|null  $actions
     * @param  ScopeEnum|list<ScopeEnum>|null  $scopes  the scoped names to remove; null removes the plain names and every scoped one
     */
    public function except(string|PermissionSubject|PermissionEnum|PermissionActionEnum|array $selection, PermissionActionEnum|array|null $actions = null, ScopeEnum|array|null $scopes = null): self
    {
        return $this->withOperation('except', null, $selection, $actions, $scopes);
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
        return $this->withOperation('only', $space, $selection, $actions, $scopes);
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
        return $this->withOperation('except', $space, $selection, $actions, $scopes);
    }

    /**
     * Keep only the names of these actions, plain and scoped, on every subject.
     *
     * @param  PermissionActionEnum|list<PermissionActionEnum>  $actions
     */
    public function onlyAction(PermissionActionEnum|array $actions): self
    {
        return $this->withFilter('onlyAction', ['actions' => $this->filterActions($actions), 'variants' => null]);
    }

    /**
     * Remove the names of these actions, plain and scoped, on every subject.
     *
     * @param  PermissionActionEnum|list<PermissionActionEnum>  $actions
     */
    public function exceptAction(PermissionActionEnum|array $actions): self
    {
        return $this->withFilter('exceptAction', ['actions' => $this->filterActions($actions), 'variants' => null]);
    }

    /**
     * Keep only the scoped names of these scopes, on every subject.
     *
     * @param  ScopeEnum|list<ScopeEnum>  $scopes
     */
    public function onlyScope(ScopeEnum|array $scopes): self
    {
        return $this->withFilter('onlyScope', ['actions' => null, 'variants' => $this->scopeList($scopes)]);
    }

    /**
     * Remove the scoped names of these scopes, on every subject.
     *
     * @param  ScopeEnum|list<ScopeEnum>  $scopes
     */
    public function exceptScope(ScopeEnum|array $scopes): self
    {
        return $this->withFilter('exceptScope', ['actions' => null, 'variants' => $this->scopeList($scopes)]);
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
     * Record an operation. The selection is resolved and checked here, at the call site.
     *
     * @param  'only'|'except'  $type
     */
    private function withOperation(string $type, ?SpaceEnum $space, mixed $selection, mixed $actions, mixed $scopes): self
    {
        $variants = $scopes === null ? ($type === 'only' ? [null] : null) : $this->scopeList($scopes);

        $clone = clone $this;
        $clone->operations = [...$this->operations, [
            'type' => $type,
            'space' => $space,
            ...$this->selection($selection, $actions, $scopes === null ? null : $this->scopeList($scopes)),
            'variants' => $variants,
            'filter' => null,
        ]];

        return $clone;
    }

    /**
     * @param  'onlyAction'|'exceptAction'|'onlyScope'|'exceptScope'  $type
     * @param  Filter  $filter
     */
    private function withFilter(string $type, array $filter): self
    {
        $clone = clone $this;
        $clone->operations = [...$this->operations, [
            'type' => $type,
            'space' => null,
            'subjects' => [],
            'actions' => [],
            'variants' => null,
            'filter' => $filter,
        ]];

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
            ->filter(static fn (array $operation): bool => $operation['space'] === null || $operation['space'] === $space)
            ->values();

        $restrict = ($operations->first()['type'] ?? null) === 'only';

        $kept = $operations->reduce(
            fn (Collection $names, array $operation): Collection => $this->applied($names, $operation, $restrict, $space),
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
     * @param  Operation  $operation
     * @return Collection<int, string>
     */
    private function applied(Collection $names, array $operation, bool $restrict, ?SpaceEnum $space): Collection
    {
        if ($operation['filter'] !== null) {
            $filtered = $this->filteredNames($operation['filter'], $space);

            return str_starts_with($operation['type'], 'only') ? $names->intersect($filtered) : $names->diff($filtered);
        }

        foreach ($this->selectedIn($operation, $space) as $selected) {
            $selectedNames = $this->registry->namesOf($selected['subject'], $selected['actions'], $space, $operation['variants']);

            $names = match (true) {
                $operation['type'] === 'except' => $names->diff($selectedNames),
                $restrict => $names->merge($selectedNames),
                default => $names->diff($this->registry->namesOf($selected['subject'], null, $space))->merge($selectedNames),
            };
        }

        return $names;
    }

    /**
     * The names a filter matches, on every subject in the space.
     *
     * @param  Filter  $filter
     * @return list<string>
     */
    private function filteredNames(array $filter, ?SpaceEnum $space): array
    {
        return array_values(collect($this->registry->subjects())
            ->reject(static fn (Subject $subject): bool => $filter['actions'] !== null && $subject->actions() === [])
            ->flatMap(fn (Subject $subject): array => $this->registry->namesOf(
                $subject,
                $filter['actions'] === null ? null : self::actionsOf($subject, $filter['actions']),
                $space,
                $filter['variants'],
            ))
            ->all());
    }

    /**
     * The operation's subjects with their actions, the bare actions merged into every subject in
     * the space that lists them.
     *
     * @param  Operation  $operation
     * @return list<array{subject: Subject, actions: list<PermissionActionEnum>|null}>
     */
    private function selectedIn(array $operation, ?SpaceEnum $space): array
    {
        $selected = collect($this->registry->subjects())
            ->filter(static fn (Subject $subject): bool => $subject->rendersIn($space))
            ->map(static fn (Subject $subject): array => [
                'subject' => $subject,
                'actions' => self::actionsOf($subject, $operation['actions']),
            ])
            ->reject(static fn (array $bare): bool => $bare['actions'] === [])
            ->reduce(static fn (array $selected, array $bare): array => self::merged($selected, $bare['subject'], $bare['actions']), $operation['subjects']);

        return array_values($selected);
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
     * @return array{subjects: Selected, actions: list<PermissionActionEnum>}
     */
    private function selection(mixed $selection, mixed $actions, ?array $scopes): array
    {
        $sharedActions = $actions === null ? null : $this->actionList($actions);
        $items = \is_array($selection) ? $selection : [$selection];

        if ($items === []) {
            throw PermissionException::invalidSelection('select at least one subject or action');
        }

        $entries = collect($items)->map(fn (mixed $item, int|string $key): array => $this->entry($item, $key, $sharedActions, $scopes));

        return [
            'subjects' => self::subjectsIn($entries->all()),
            'actions' => array_values($entries
                ->flatMap(static fn (array $entry): array => $entry['subject'] === null ? ($entry['actions'] ?? []) : [])
                ->all()),
        ];
    }

    /**
     * The entries' subjects, each with the actions of all its entries merged.
     *
     * @param  array<array{subject: Subject|null, actions: list<PermissionActionEnum>|null}>  $entries
     * @return Selected
     */
    private static function subjectsIn(array $entries): array
    {
        $subjects = [];

        foreach ($entries as $entry) {
            if ($entry['subject'] !== null) {
                $subjects = self::merged($subjects, $entry['subject'], $entry['actions']);
            }
        }

        return $subjects;
    }

    /**
     * One item of a selection: a subject with its actions, or a bare action without a subject.
     *
     * @param  list<PermissionActionEnum>|null  $sharedActions
     * @param  list<ScopeEnum>|null  $scopes
     * @return array{subject: Subject|null, actions: list<PermissionActionEnum>|null}
     */
    private function entry(mixed $item, int|string $key, ?array $sharedActions, ?array $scopes): array
    {
        if (\is_int($key) && ! $item instanceof PermissionActionEnum && ! \is_array($item)) {
            return $this->subjectWithActions($item, $sharedActions, $scopes);
        }

        $this->assertNoSharedActions($sharedActions);

        return match (true) {
            \is_string($key) => $this->subjectWithActions($key, $this->actionList($item), $scopes),
            $item instanceof PermissionActionEnum => ['subject' => null, 'actions' => [$this->listedAction($item)]],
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
     * @return array{subject: Subject, actions: list<PermissionActionEnum>|null}
     */
    private function subjectWithActions(mixed $input, ?array $actions, ?array $scopes): array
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

        return ['subject' => $subject, 'actions' => $actions];
    }

    /**
     * @param  list<PermissionActionEnum>  $actions
     * @return list<PermissionActionEnum>|null
     */
    private static function actionsOrEvery(array $actions): ?array
    {
        return collect($actions)->contains(PermissionDefaults::isShorthand(...)) ? null : $actions;
    }

    /**
     * Add a subject to a selection; its actions join those already selected for it, and null
     * (every action) wins.
     *
     * @param  Selected  $selected
     * @param  list<PermissionActionEnum>|null  $actions
     * @return Selected
     */
    private static function merged(array $selected, Subject $subject, ?array $actions): array
    {
        $existing = \array_key_exists($subject->id(), $selected) ? $selected[$subject->id()]['actions'] : [];
        $merged = $actions === null || $existing === null ? null : array_values(array_unique([...$existing, ...$actions], SORT_REGULAR));

        $selected[$subject->id()] = ['subject' => $subject, 'actions' => $merged];

        return $selected;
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
