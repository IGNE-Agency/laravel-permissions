<?php

declare(strict_types=1);

namespace Igne\Permissions\Http\Middleware;

use Closure;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Exceptions\PermissionException;
use Igne\Permissions\Exceptions\SpaceAccessDeniedException;
use Igne\Permissions\PermissionRegistry;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only for a user who holds the built-in access permission of one of the
 * route's spaces, checked through the Gate. Anyone else, a guest included, gets a
 * {@see SpaceAccessDeniedException}.
 *
 * Register it with {@see self::using()}, as in EnsureSpaceAccess::using(Space::PORTAL), or by its
 * alias, as in 'space:portal'.
 */
final class EnsureSpaceAccess
{
    public const string ALIAS = 'space';

    public function __construct(
        private readonly Gate $gate,
        private readonly PermissionRegistry $registry,
    ) {}

    /**
     * The middleware with its spaces as parameters, by their values.
     */
    public static function using(SpaceEnum ...$spaces): string
    {
        return self::class.':'.implode(',', array_map(static fn (SpaceEnum $space): string => (string) $space->value, $spaces));
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$spaces): Response
    {
        if ($spaces === []) {
            throw PermissionException::invalidSelection('EnsureSpaceAccess needs at least one space');
        }

        $accessNames = array_map(fn (string $value): string => $this->registry->accessName($this->space($value)), $spaces);

        if (! $this->gate->forUser($request->user())->any($accessNames)) {
            throw new SpaceAccessDeniedException;
        }

        return $next($request);
    }

    /**
     * The registered space with the value, from the spaces the subjects declare.
     */
    private function space(string $value): SpaceEnum
    {
        return collect($this->registry->spaces())->first(static fn (SpaceEnum $space): bool => (string) $space->value === $value)
            ?? throw PermissionException::invalidSelection(\sprintf('[%s] is not a space of any registered subject', $value));
    }
}
