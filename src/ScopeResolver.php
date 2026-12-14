<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\ResolvesScopes;
use Igne\Permissions\Contracts\UsesScopes;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Model;

/**
 * The Gate hook behind {@see UsesScopes}: a plain name such as "admin:post:update" is granted when
 * the checked user holds one of its scoped names, "admin:post:update:own", and the model passed to
 * the check is in that scope ({@see ResolvesScopes::isInScope()}). The scoped names are checked
 * through the Gate with the same arguments, so revocations, the space access rule and implied
 * actions apply to them. A plain grant needs no scope: Spatie's hook or the app's own grants it.
 *
 * Without a model, that is without arguments or with a class name, only viewAny passes on a
 * scoped grant: the list it opens is filtered by {@see Concerns\AuthorizesQueries}. Any other
 * argument, such as a query, makes the hook step aside.
 *
 * Registered after {@see PermissionSpaceResolver}, so it sees concrete names, and before
 * {@see ImpliedActionResolver}.
 */
final class ScopeResolver
{
    /**
     * The abilities being resolved, so a check that comes back to the same ability steps aside
     * while every other ability still resolves.
     *
     * @var array<string, true>
     */
    private array $resolving = [];

    public function __construct(private readonly Gate $gate) {}

    /**
     * @param  array<mixed>  $arguments
     */
    public function resolve(Authorizable $user, string $ability, array $arguments = []): ?bool
    {
        if (isset($this->resolving[$ability])) {
            return null;
        }

        $registry = PermissionRegistry::fromConfig();
        $scopable = $registry->hasSpacePlaceholder($ability) ? null : $registry->scopableName($ability);

        if ($scopable === null) {
            return null;
        }

        $subject = $scopable['subject'];
        $target = $arguments[0] ?? null;
        $model = $target instanceof Model && is_a($target, $subject->type()) ? $target : null;
        $withoutModel = $target === null || \is_string($target);

        if ($model === null && ! ($withoutModel && $scopable['action'] === PermissionAction::VIEW_ANY)) {
            return null;
        }

        $subject->scopeResolver();

        $this->resolving[$ability] = true;

        try {
            $gate = $this->gate->forUser($user);

            foreach ($subject->scopes() as $scope) {
                $granted = $gate->allows($registry->name($subject, $scopable['action'], $scopable['space'], $scope), $arguments);

                if ($granted && (! $model instanceof ResolvesScopes || $model->isInScope($scope, $user))) {
                    return true;
                }
            }

            return null;
        } finally {
            unset($this->resolving[$ability]);
        }
    }
}
