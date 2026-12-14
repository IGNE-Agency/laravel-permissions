<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Concerns\HasPermissionKey;
use Igne\Permissions\Contracts\ExceptScopes;
use Igne\Permissions\Contracts\ExtendScopes;
use Igne\Permissions\Contracts\PermissionSubject;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\Contracts\UsesCustomScopes;
use Igne\Permissions\PermissionScope;
use Illuminate\Database\Eloquent\Model;

/**
 * A model without spaces that lists its own scopes, extends them with the team scope and leaves
 * related out again: own and team.
 */
final class TestTask extends Model implements ExceptScopes, ExtendScopes, PermissionSubject, UsesCustomScopes
{
    use HasPermissionKey;

    /**
     * @return list<ScopeEnum>
     */
    public static function scopes(): array
    {
        return [PermissionScope::OWN, PermissionScope::RELATED];
    }

    /**
     * @return list<ScopeEnum>
     */
    public static function extendScopes(): array
    {
        return [TestTeamScope::TEAM, PermissionScope::OWN];
    }

    /**
     * @return list<ScopeEnum>
     */
    public static function exceptScopes(): array
    {
        return [PermissionScope::RELATED];
    }
}
