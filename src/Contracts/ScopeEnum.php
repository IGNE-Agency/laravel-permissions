<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

use BackedEnum;
use Igne\Permissions\PermissionScope;

/**
 * A scope enum: the segment after the action that narrows a permission to some records, as in
 * "own" of "supplier:product:update:own".
 *
 * {@see PermissionScope} is the default set. An app defines its own by implementing this contract
 * and naming its enum in the "scopes" config key, or returning the cases from a subject's scopes().
 */
interface ScopeEnum extends BackedEnum {}
