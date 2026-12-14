<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Contracts\UsesActions;
use Igne\Permissions\Contracts\UsesScopes;
use Igne\Permissions\Contracts\UsesSpaces;
use Igne\Permissions\Exceptions\PermissionException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Config;

/**
 * The actions of every {@see UsesActions} subject, the spaces of every {@see UsesSpaces} subject
 * and the scopes of every {@see UsesScopes} subject that do not list their own, read from the
 * "actions", "soft_delete_actions", "spaces" and "scopes" config keys.
 */
final class PermissionDefaults
{
    /**
     * Every case of the configured action enum but the {@see PermissionAction::ALL} shorthand.
     *
     * @return list<PermissionActionEnum>
     */
    public static function actions(): array
    {
        $actionEnum = Config::get('permissions.actions', PermissionAction::class);

        if (! \is_string($actionEnum) || ! is_a($actionEnum, PermissionActionEnum::class, true)) {
            throw PermissionException::invalidConfig('actions', 'must be an action enum class');
        }

        return array_values(array_filter($actionEnum::cases(), static fn (PermissionActionEnum $action): bool => ! self::isShorthand($action)));
    }

    /**
     * Whether the action is the {@see PermissionAction::ALL} list shorthand, which is never one of a
     * subject's actions.
     */
    public static function isShorthand(PermissionActionEnum $action): bool
    {
        return $action === PermissionAction::ALL;
    }

    /**
     * @return list<ScopeEnum>
     */
    public static function scopes(): array
    {
        $scopeEnum = Config::get('permissions.scopes', PermissionScope::class);

        if (! \is_string($scopeEnum) || ! is_a($scopeEnum, ScopeEnum::class, true)) {
            throw PermissionException::invalidConfig('scopes', 'must be a scope enum class');
        }

        return $scopeEnum::cases();
    }

    /**
     * The default actions of one subject: all of them, except that a model without Laravel's
     * {@see SoftDeletes} trait does not get the soft delete actions, as its delete is final.
     *
     * @param  class-string  $subjectType
     * @return list<PermissionActionEnum>
     */
    public static function actionsFor(string $subjectType): array
    {
        $actions = self::actions();

        if (! is_a($subjectType, Model::class, true) || \in_array(SoftDeletes::class, class_uses_recursive($subjectType), true)) {
            return $actions;
        }

        $softDeleteActions = self::softDeleteActions();

        return array_values(array_filter($actions, static fn (PermissionActionEnum $action): bool => ! \in_array($action, $softDeleteActions, true)));
    }

    /**
     * The actions that only exist for a model with soft deletes, restore and destroy by default.
     *
     * @return list<PermissionActionEnum>
     */
    public static function softDeleteActions(): array
    {
        $configured = Config::get('permissions.soft_delete_actions', [PermissionAction::RESTORE, PermissionAction::DESTROY]);

        if (! \is_array($configured)) {
            throw PermissionException::invalidConfig('soft_delete_actions', 'must be a list of action enum cases');
        }

        return array_values(array_map(
            static fn (mixed $action): PermissionActionEnum => $action instanceof PermissionActionEnum
                ? $action
                : throw PermissionException::invalidConfig('soft_delete_actions', 'must be a list of action enum cases'),
            $configured,
        ));
    }

    /**
     * @param  class-string  $subjectType  the subject that asks, named when the config is missing
     * @return list<SpaceEnum>
     */
    public static function spaces(string $subjectType): array
    {
        $spaceEnum = Config::get('permissions.spaces');

        if ($spaceEnum === null) {
            throw PermissionException::invalidConfig('spaces', \sprintf('is needed for [%s], which uses every space; set the space enum or implement UsesCustomSpaces', $subjectType));
        }

        if (! \is_string($spaceEnum) || ! is_a($spaceEnum, SpaceEnum::class, true)) {
            throw PermissionException::invalidConfig('spaces', 'must be a space enum class or null');
        }

        return $spaceEnum::cases();
    }
}
