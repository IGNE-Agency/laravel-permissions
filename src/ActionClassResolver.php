<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\PermissionSubject;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Str;

/**
 * The Gate hook behind an action class as the ability: $user->can(PublishPost::class, $post).
 *
 * An action class is a {@see PermissionSubject} without actions, so it has one name per space.
 * When the first argument has a policy with a method named after the class, publishPost() for
 * PublishPost, that method decides, through the Gate, so the policy's before() and every after
 * callback apply. Otherwise the check is the class's own name in the checked user's space, as
 * permission()->name(PublishPost::class) renders it. Any other ability is left to the Gate.
 *
 * A permission subject class that is not registered throws a {@see Exceptions\PermissionException},
 * like building its name does.
 */
final class ActionClassResolver
{
    public function __construct(private readonly Gate $gate) {}

    /**
     * @param  array<mixed>  $arguments
     */
    public function resolve(Authorizable $user, string $ability, array $arguments = []): ?Response
    {
        if (! str_contains($ability, '\\') || ! is_a($ability, PermissionSubject::class, true)) {
            return null;
        }

        $registry = PermissionRegistry::fromConfig();
        $subject = $registry->subject($ability);

        if ($subject->actions() !== []) {
            return null;
        }

        $gate = $this->gate->forUser($user);
        $method = self::policyMethod($ability);
        $target = $arguments[0] ?? null;
        $policy = \is_object($target) || \is_string($target) ? $gate->getPolicyFor($target) : null;

        if (\is_object($policy) && method_exists($policy, $method)) {
            return $gate->inspect($method, $arguments);
        }

        return $gate->inspect($registry->name($subject, null, null), $arguments);
    }

    /**
     * The policy method that decides for the action class: its class name in camel case.
     *
     * @param  class-string<PermissionSubject>  $action
     */
    private static function policyMethod(string $action): string
    {
        return Str::camel(class_basename($action));
    }
}
