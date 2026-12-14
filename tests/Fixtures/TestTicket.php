<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\AuthorizesQueries;
use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\ResolvesScopes;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Contracts\UsesCustomSpaces;
use Igne\Permissions\Contracts\UsesScopes;
use Igne\Permissions\PermissionScope;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A model with the default scopes, own and related, in the ADMIN and PORTAL spaces. Without soft
 * deletes it has viewAny, view, create, update and delete; every one but create is scoped.
 *
 * A ticket is its creator's own (user_id) and related to every user of its team (team_id).
 *
 * @property int|null $user_id
 * @property int|null $team_id
 */
final class TestTicket extends Model implements PermissionSubject, ResolvesScopes, UsesCustomSpaces, UsesScopes
{
    use AuthorizesQueries;
    use HasPermissionKey;

    protected $guarded = [];

    /**
     * @return list<SpaceEnum>
     */
    public static function spaces(): array
    {
        return [TestSpace::ADMIN, TestSpace::PORTAL];
    }

    public function isInScope(ScopeEnum $scope, Authorizable $user): bool
    {
        return match ($scope) {
            PermissionScope::OWN => $this->user_id !== null && $this->user_id === self::userKey($user),
            PermissionScope::RELATED => $this->team_id !== null && $this->team_id === self::teamKey($user),
            default => false,
        };
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereInScope(Builder $query, ScopeEnum $scope, Authorizable $user): Builder
    {
        return match ($scope) {
            PermissionScope::OWN => $query->where('user_id', self::userKey($user)),
            PermissionScope::RELATED => $query->where('team_id', self::teamKey($user)),
            default => $query->whereRaw('0 = 1'),
        };
    }

    private static function userKey(Authorizable $user): int
    {
        $key = $user instanceof TestUser ? $user->getKey() : null;

        return \is_int($key) ? $key : throw new LogicException('Tickets are checked for saved test users only.');
    }

    private static function teamKey(Authorizable $user): ?int
    {
        $team = $user instanceof TestUser ? $user->getAttribute('team_id') : null;

        return \is_int($team) ? $team : null;
    }
}
