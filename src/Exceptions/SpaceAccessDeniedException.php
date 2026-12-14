<?php

declare(strict_types=1);

namespace Igne\Permissions\Exceptions;

use Igne\Permissions\Http\Middleware\EnsureSpaceAccess;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Thrown by {@see EnsureSpaceAccess} when the user holds the access permission of none of the
 * route's spaces. Laravel answers it as 403 like any refused authorization; its code,
 * {@see self::CODE}, lets an app tell it apart, as the code of a policy response would.
 */
final class SpaceAccessDeniedException extends AuthorizationException
{
    public const string CODE = 'space_access_required';

    public function __construct()
    {
        parent::__construct('This action is unauthorized.', self::CODE);
    }
}
