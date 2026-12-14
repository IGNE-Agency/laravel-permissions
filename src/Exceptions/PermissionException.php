<?php

declare(strict_types=1);

namespace Igne\Permissions\Exceptions;

use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\ResolvesRolePermissions;
use Igne\Permissions\Contracts\ResolvesScopes;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Subject;
use LogicException;

/**
 * A developer error in how permissions are defined, configured or named. Never a runtime
 * condition to recover from: fix the call site or the config.
 */
final class PermissionException extends LogicException
{
    public static function unsupportedAction(Subject $subject, PermissionActionEnum $action): self
    {
        if ($subject->actions() === []) {
            return new self(\sprintf(
                'Permission subject [%s] does not use actions; call name() instead of %s().',
                $subject->id(),
                $action->value,
            ));
        }

        return new self(\sprintf(
            'Permission subject [%s] does not support action [%s]. Its actions are: %s.',
            $subject->id(),
            $action->value,
            implode(', ', array_map(static fn (PermissionActionEnum $supported): string => (string) $supported->value, $subject->actions())),
        ));
    }

    public static function actionRequired(Subject $subject): self
    {
        return new self(\sprintf(
            'Permission subject [%s] uses actions; call an action method such as view() or action() instead of name().',
            $subject->id(),
        ));
    }

    public static function unregisteredSubject(Subject $subject): self
    {
        return new self(\sprintf(
            'Permission subject [%s] is not registered: put it in a folder listed in permissions.discover, or list its class in permissions.subjects.',
            $subject->id(),
        ));
    }

    public static function notAllowedInSpace(Subject $subject, SpaceEnum $space): self
    {
        return new self(\sprintf(
            'Permission subject [%s] is not allowed in space [%s]: it is missing from spaces() or allowedForSpace() excludes it.',
            $subject->id(),
            $space::class.'::'.$space->name,
        ));
    }

    public static function invalidSelection(string $detail): self
    {
        return new self(\sprintf('Invalid permission selection: %s.', $detail));
    }

    public static function unknownNormalizer(string $name): self
    {
        return new self(\sprintf('Unknown segment normalizer [%s]; use camel, snake, kebab or studly.', $name));
    }

    public static function invalidConfig(string $key, string $detail): self
    {
        return new self(\sprintf('Invalid permissions config [%s]: %s.', $key, $detail));
    }

    public static function missingRolePermissions(): self
    {
        return new self(\sprintf(
            'Role checks need a binding for [%s]: register spatie/laravel-permission, or bind the app\'s own role lookup in a service provider.',
            ResolvesRolePermissions::class,
        ));
    }

    public static function unsupportedImpliedAction(Subject $subject, PermissionActionEnum $action, PermissionActionEnum $implied): self
    {
        return new self(\sprintf(
            '[%s] says action [%s] implies [%s], which is not one of its actions().',
            $subject->type(),
            $action->value,
            $implied->value,
        ));
    }

    public static function scopesNeedModel(Subject $subject): self
    {
        return new self(\sprintf(
            'Permission subject [%s] uses scopes, but only an Eloquent model can: the record decides whether it is in a scope.',
            $subject->id(),
        ));
    }

    /**
     * @param  string  $usedIn  where it was passed, as in "action()" or "the actions of [App\Models\Post]"
     */
    public static function shorthandAction(string $usedIn): self
    {
        return new self(\sprintf(
            'Action [all] is a shorthand for permission lists only and never one of a subject\'s actions; it cannot be used in %s.',
            $usedIn,
        ));
    }

    public static function unsupportedScope(Subject $subject, ScopeEnum $scope): self
    {
        if ($subject->scopes() === []) {
            return new self(\sprintf('Permission subject [%s] does not use scopes; implement UsesScopes on it.', $subject->id()));
        }

        return new self(\sprintf(
            'Permission subject [%s] does not support scope [%s]. Its scopes are: %s.',
            $subject->id(),
            $scope->value,
            implode(', ', array_map(static fn (ScopeEnum $supported): string => (string) $supported->value, $subject->scopes())),
        ));
    }

    public static function unscopedAction(Subject $subject, PermissionActionEnum $action): self
    {
        return new self(\sprintf(
            'Action [%s] of permission subject [%s] is not scoped, so it has no scoped names.',
            $action->value,
            $subject->id(),
        ));
    }

    public static function missingScopeResolver(Subject $subject): self
    {
        return new self(\sprintf(
            'Permission subject [%s] uses scopes, so a scoped check or list needs it to implement %s.',
            $subject->id(),
            ResolvesScopes::class,
        ));
    }
}
