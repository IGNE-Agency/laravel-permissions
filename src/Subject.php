<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\ExceptActions;
use Igne\Permissions\Contracts\ExceptScopes;
use Igne\Permissions\Contracts\ExceptSpaces;
use Igne\Permissions\Contracts\ExtendActions;
use Igne\Permissions\Contracts\ExtendScopes;
use Igne\Permissions\Contracts\FiltersPerSpace;
use Igne\Permissions\Contracts\ImpliesActions;
use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\PermissionEnum;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\ResolvesScopes;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\Contracts\ScopesActions;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Contracts\UsesActions;
use Igne\Permissions\Contracts\UsesCustomActions;
use Igne\Permissions\Contracts\UsesCustomScopes;
use Igne\Permissions\Contracts\UsesCustomSpaces;
use Igne\Permissions\Contracts\UsesGroup;
use Igne\Permissions\Contracts\UsesScopes;
use Igne\Permissions\Contracts\UsesSpaces;
use Igne\Permissions\Exceptions\PermissionException;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing names are built for: a {@see PermissionSubject} class, or one case of a
 * {@see PermissionEnum}. The opt-in contracts are read from the class or the case's enum.
 */
final readonly class Subject
{
    /**
     * @param  class-string  $type
     */
    private function __construct(
        private string $type,
        private ?PermissionEnum $case,
    ) {}

    /**
     * @param  class-string<PermissionSubject>  $subjectClass
     */
    public static function ofClass(string $subjectClass): self
    {
        return new self($subjectClass, null);
    }

    public static function ofCase(PermissionEnum $case): self
    {
        return new self($case::class, $case);
    }

    /**
     * The class that carries the opt-in contracts: the subject class, or the case's enum.
     *
     * @return class-string
     */
    public function type(): string
    {
        return $this->type;
    }

    /**
     * The permission segment before normalization.
     */
    public function key(): string
    {
        if ($this->case !== null) {
            return (string) $this->case->value;
        }

        $type = $this->type;

        if (! is_a($type, PermissionSubject::class, true)) {
            throw PermissionException::invalidSelection(\sprintf('[%s] is not a permission subject', $type));
        }

        return $type::permissionKey();
    }

    /**
     * Unique per subject: the class, or the enum and case name.
     */
    public function id(): string
    {
        return $this->case === null ? $this->type : $this->type.'::'.$this->case->name;
    }

    public function is(self $other): bool
    {
        return $this->id() === $other->id();
    }

    public function usesSpaces(): bool
    {
        return is_a($this->type(), UsesSpaces::class, true);
    }

    /**
     * The spaces this subject renders in: the declared spaces it is allowed in, see
     * {@see FiltersPerSpace}. Empty when the subject does not use spaces.
     *
     * @return list<SpaceEnum>
     */
    public function spaces(): array
    {
        return array_values(array_filter($this->declaredSpaces(), $this->isAllowedIn(...)));
    }

    /**
     * The spaces the subject's class declares, before {@see FiltersPerSpace} narrows them: its own
     * list, every space, or none, without those of {@see ExceptSpaces}.
     *
     * @return list<SpaceEnum>
     */
    public function declaredSpaces(): array
    {
        $type = $this->type();

        $spaces = match (true) {
            is_a($type, UsesCustomSpaces::class, true) => $type::spaces(),
            is_a($type, UsesSpaces::class, true) => PermissionDefaults::spaces($type),
            default => [],
        };

        return is_a($type, ExceptSpaces::class, true) ? self::without($spaces, $type::exceptSpaces()) : $spaces;
    }

    /**
     * Whether the subject renders in the space: a space it is offered in, or no space (null) for a
     * subject that does not use spaces.
     */
    public function rendersIn(?SpaceEnum $space): bool
    {
        if ($space === null) {
            return ! $this->usesSpaces();
        }

        return \in_array($space, $this->spaces(), true);
    }

    /**
     * The subject's own actions, its default actions or none, then those of {@see ExtendActions}
     * added and those of {@see ExceptActions} left out.
     *
     * @return list<PermissionActionEnum>
     */
    public function actions(): array
    {
        $type = $this->type();

        $actions = $this->checkedForShorthand(match (true) {
            is_a($type, UsesCustomActions::class, true) => $type::actions(),
            is_a($type, UsesActions::class, true) => PermissionDefaults::actionsFor($type),
            default => [],
        });

        if (is_a($type, ExtendActions::class, true)) {
            $actions = [...$actions, ...self::without($this->checkedForShorthand($type::extendActions()), $actions)];
        }

        return is_a($type, ExceptActions::class, true) ? self::without($actions, $this->checkedForShorthand($type::exceptActions())) : $actions;
    }

    /**
     * Whether the action renders a name per scope next to the plain one: one of the subject's
     * actions, of an action enum with {@see ScopesActions} that scopes it, on a subject with scopes.
     */
    public function isScoped(PermissionActionEnum $action): bool
    {
        return $this->supports($action) && $this->scopes() !== [] && self::scopesAction($action);
    }

    public function usesScopes(): bool
    {
        return is_a($this->type(), UsesScopes::class, true);
    }

    /**
     * The subject's own scopes, the default scopes or none, then those of {@see ExtendScopes} added
     * and those of {@see ExceptScopes} left out. Only a model uses scopes.
     *
     * @return list<ScopeEnum>
     */
    public function scopes(): array
    {
        $type = $this->type();

        if (! $this->usesScopes()) {
            return [];
        }

        $scopes = is_a($type, UsesCustomScopes::class, true) ? $type::scopes() : PermissionDefaults::scopes();

        if (! is_a($type, Model::class, true)) {
            throw PermissionException::scopesNeedModel($this);
        }

        if (is_a($type, ExtendScopes::class, true)) {
            $scopes = [...$scopes, ...self::without($type::extendScopes(), $scopes)];
        }

        return is_a($type, ExceptScopes::class, true) ? self::without($scopes, $type::exceptScopes()) : $scopes;
    }

    /**
     * The model class that decides its scopes, for a scoped check or list.
     *
     * @return class-string<ResolvesScopes>
     */
    public function scopeResolver(): string
    {
        $type = $this->type();

        return is_a($type, ResolvesScopes::class, true) ? $type : throw PermissionException::missingScopeResolver($this);
    }

    public function supportsScope(ScopeEnum $scope): bool
    {
        return \in_array($scope, $this->scopes(), true);
    }

    public function supports(PermissionActionEnum $action): bool
    {
        return \in_array($action, $this->actions(), true);
    }

    public function group(): ?string
    {
        $type = $this->type();

        return is_a($type, UsesGroup::class, true) ? $type::group() : null;
    }

    /**
     * The actions a grant of the given action also grants, as the subject declares them through
     * {@see ImpliesActions}; null when it does not, so the configured implications apply.
     *
     * @return list<PermissionActionEnum>|null
     */
    public function declaredImplications(PermissionActionEnum $action): ?array
    {
        $type = $this->type();

        return is_a($type, ImpliesActions::class, true) ? $type::impliedActions($action) : null;
    }

    /**
     * A class is allowed by a bool; an enum case by a bool for every case or by being listed.
     */
    private function isAllowedIn(SpaceEnum $space): bool
    {
        $type = $this->type();

        if (! is_a($type, FiltersPerSpace::class, true)) {
            return true;
        }

        $allowed = $type::allowedForSpace($space);

        return \is_bool($allowed) ? $allowed : $this->case !== null && \in_array($this->case, $allowed, true);
    }

    private static function scopesAction(PermissionActionEnum $action): bool
    {
        return $action instanceof ScopesActions && $action->isScoped();
    }

    /**
     * @param  list<PermissionActionEnum>  $actions
     * @return list<PermissionActionEnum>
     */
    private function checkedForShorthand(array $actions): array
    {
        foreach ($actions as $action) {
            if (PermissionDefaults::isShorthand($action)) {
                throw PermissionException::shorthandAction(\sprintf('the actions of [%s]', $this->id()));
            }
        }

        return $actions;
    }

    /**
     * The cases of the list that are not excluded, in order and each once.
     *
     * @template TCase of PermissionActionEnum|SpaceEnum|ScopeEnum
     *
     * @param  list<TCase>  $cases
     * @param  list<TCase>  $excluded
     * @return list<TCase>
     */
    private static function without(array $cases, array $excluded): array
    {
        $kept = [];

        foreach ($cases as $case) {
            if (! \in_array($case, $excluded, true) && ! \in_array($case, $kept, true)) {
                $kept[] = $case;
            }
        }

        return $kept;
    }
}
