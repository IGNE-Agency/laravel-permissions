<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests;

use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Exceptions\PermissionException;
use Igne\Permissions\Tests\Fixtures\TestArchivePost;
use Igne\Permissions\Tests\Fixtures\TestPost;
use Igne\Permissions\Tests\Fixtures\TestPostPolicy;
use Igne\Permissions\Tests\Fixtures\TestPublishPost;
use Igne\Permissions\Tests\Fixtures\TestSpace;
use Igne\Permissions\Tests\Fixtures\TestUnregisteredAction;
use Igne\Permissions\Tests\Fixtures\TestUser;
use Illuminate\Support\Facades\Gate;

/**
 * An action class as the ability: the policy method named after it decides for a model, its own
 * name in the user's space decides otherwise.
 */
final class ActionClassAbilityTest extends SpatieTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->registerSubjects(TestPublishPost::class, TestArchivePost::class);
        Gate::policy(TestPost::class, TestPostPolicy::class);
    }

    public function test_without_a_model_the_name_in_the_users_space_decides(): void
    {
        $holder = $this->userIn(TestSpace::ADMIN, permission()->in(TestSpace::ADMIN)->name(TestPublishPost::class));

        $this->assertTrue($holder->can(TestPublishPost::class));
        $this->assertFalse($this->userIn(TestSpace::ADMIN)->can(TestPublishPost::class));
        $this->assertFalse($this->userIn(TestSpace::PORTAL, permission()->in(TestSpace::ADMIN)->name(TestPublishPost::class))->can(TestPublishPost::class));
    }

    public function test_the_policy_method_named_after_the_class_decides_for_a_model(): void
    {
        $holder = $this->userIn(TestSpace::ADMIN, permission()->in(TestSpace::ADMIN)->name(TestPublishPost::class));
        $lockedPost = (new TestPost)->forceFill(['is_locked' => true]);

        $this->assertTrue($holder->can(TestPublishPost::class, new TestPost));
        $this->assertFalse($holder->can(TestPublishPost::class, $lockedPost));
        $this->assertFalse($this->userIn(TestSpace::ADMIN)->can(TestPublishPost::class, new TestPost));
        $this->assertSame('The post is locked.', Gate::forUser($holder)->inspect(TestPublishPost::class, $lockedPost)->message());
    }

    public function test_without_a_policy_method_the_name_decides_for_a_model(): void
    {
        $holder = $this->userIn(TestSpace::PORTAL, permission()->in(TestSpace::PORTAL)->name(TestArchivePost::class));

        $this->assertTrue($holder->can(TestArchivePost::class, new TestPost));
        $this->assertFalse($this->userIn(TestSpace::ADMIN, permission()->in(TestSpace::PORTAL)->name(TestArchivePost::class))->can(TestArchivePost::class, new TestPost));
    }

    public function test_a_subject_with_actions_is_left_to_the_gate(): void
    {
        $holder = $this->userIn(TestSpace::ADMIN, ...permissions()->in(TestSpace::ADMIN)->only(TestPost::class)->names());

        $this->assertFalse($holder->can(TestPost::class));
    }

    public function test_an_unregistered_action_class_throws(): void
    {
        $this->expectException(PermissionException::class);

        $this->userIn(TestSpace::ADMIN)->can(TestUnregisteredAction::class);
    }

    /**
     * @param  SpaceEnum|list<SpaceEnum>  $space
     */
    private function userIn(SpaceEnum|array $space, string ...$permissions): TestUser
    {
        $user = $this->user(...$permissions);
        $user->space = $space;

        return $user;
    }
}
