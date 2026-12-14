<?php

declare(strict_types=1);

namespace Igne\Permissions\Concerns;

use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\ResolvesScopes;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\PermissionRegistry;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * The Eloquent scope whereAuthorized() for a {@see ResolvesScopes} model: a list of only the records
 * the user may act on, by the same rule as the single-record check through the Gate.
 *
 *   Post::query()->whereAuthorized($user, PermissionAction::VIEW)->get();
 *
 * With the plain name granted it adds no filter; otherwise it ORs whereInScope() over every scope
 * whose scoped name the user holds, and with none of them it matches nothing.
 */
trait AuthorizesQueries
{
    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function whereAuthorized(Builder $query, Authorizable $user, PermissionActionEnum $action): void
    {
        $subject = PermissionRegistry::fromConfig()->subject(static::class);
        $resolver = $subject->scopeResolver();
        $gate = Gate::forUser($user);

        // The query as the argument keeps the scope hook out of the plain check: without it, viewAny
        // would pass on any scoped grant, which is exactly what this filter narrows.
        if ($gate->allows(permission()->action($action, static::class), [$query])) {
            return;
        }

        $grantedScopes = array_values(array_filter(
            $subject->scopes(),
            static fn (ScopeEnum $scope): bool => $gate->allows(permission()->scoped($scope)->action($action, static::class)),
        ));

        if ($grantedScopes === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->where(static function (Builder $inScope) use ($grantedScopes, $resolver, $user): void {
            foreach ($grantedScopes as $scope) {
                $inScope->orWhere(static fn (Builder $inThisScope): Builder => $resolver::whereInScope($inThisScope, $scope, $user));
            }
        });
    }
}
