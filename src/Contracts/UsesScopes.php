<?php

declare(strict_types=1);

namespace Igne\Permissions\Contracts;

use Igne\Permissions\PermissionDefaults;

/**
 * Opt-in capability: a model subject whose scoped actions also render per scope, as in
 * "…:update:own" next to "…:update". Only a model can use scopes, as the record decides whether it
 * is in a scope.
 *
 * The subject gets the default scopes: the cases of the scope enum in the "scopes" config key
 * ({@see PermissionDefaults::scopes()}). Implement {@see UsesCustomScopes} instead to list other
 * scopes. Which actions are scoped is up to the action enum, see {@see ScopesActions}.
 */
interface UsesScopes extends UsesActions {}
