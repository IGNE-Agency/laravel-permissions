<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

/**
 * Opt-in for an action enum: whether an action is about existing records and so can be narrowed by
 * a scope. Create is not: there is no record yet to own or be related to. An action enum without
 * this contract gets no scoped names.
 */
interface ScopesActions
{
    public function isScoped(): bool;
}
