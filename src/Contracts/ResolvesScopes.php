<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

use Igne\Permissions\Concerns\AuthorizesQueries;
use Igne\Permissions\ScopeResolver;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A {@see UsesScopes} model that decides whether a user is in each of its scopes: once for a single
 * record and once as a query constraint, so a check and a list follow the same rule.
 *
 * {@see ScopeResolver} calls isInScope() for a scoped grant checked through the Gate with the model;
 * {@see AuthorizesQueries} calls whereInScope() to filter a list.
 */
interface ResolvesScopes
{
    /**
     * Whether this record is in the scope for the user, such as owned by them for "own".
     */
    public function isInScope(ScopeEnum $scope, Authorizable $user): bool;

    /**
     * Constrain the query to the records in the scope for the user; the query form of isInScope().
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereInScope(Builder $query, ScopeEnum $scope, Authorizable $user): Builder;
}
