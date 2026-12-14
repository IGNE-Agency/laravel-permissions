<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Igne\Permissions\Contracts\ScopeEnum;

/**
 * App-defined scopes next to the package's own; the multi-word value shows the normalizer at work.
 */
enum TestTeamScope: string implements ScopeEnum
{
    case TEAM = 'team';
    case ASSIGNED_TO_ME = 'assignedToMe';
}
