<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests\Fixtures;

use Illuminate\Auth\Access\Response;

/**
 * Publishes a post with the {@see TestPublishPost} permission in the ADMIN space, unless the post
 * is locked.
 */
final class TestPostPolicy
{
    public function testPublishPost(TestUser $user, TestPost $post): Response
    {
        if ($post->getAttribute('is_locked') === true) {
            return Response::deny('The post is locked.');
        }

        return $user->can(permission()->in(TestSpace::ADMIN)->name(TestPublishPost::class))
            ? Response::allow()
            : Response::deny();
    }
}
