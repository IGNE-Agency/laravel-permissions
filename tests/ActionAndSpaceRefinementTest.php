<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests;

use Igne\Permissions\Exceptions\PermissionException;
use Igne\Permissions\Tests\Fixtures\TestLabel;
use Igne\Permissions\Tests\Fixtures\TestPost;
use Igne\Permissions\Tests\Fixtures\TestResourcePermission;
use Igne\Permissions\Tests\Fixtures\TestSpace;
use Igne\Permissions\Tests\Fixtures\TestTag;
use Illuminate\Support\Facades\Config;

final class ActionAndSpaceRefinementTest extends PermissionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('permissions.subjects', [...Config::array('permissions.subjects'), TestTag::class, TestLabel::class]);
    }

    public function test_a_model_without_soft_deletes_has_no_restore_or_destroy(): void
    {
        $this->assertSame(
            ['backend:testTag:viewAny', 'backend:testTag:view', 'backend:testTag:create', 'backend:testTag:update', 'backend:testTag:delete'],
            permissions()->in(TestSpace::ADMIN)->only(TestTag::class)->names(),
        );
    }

    public function test_building_a_soft_delete_action_of_a_model_without_soft_deletes_throws(): void
    {
        $this->expectException(PermissionException::class);

        permission()->in(TestSpace::ADMIN)->restore(TestTag::class);
    }

    public function test_a_model_with_soft_deletes_keeps_restore_and_destroy(): void
    {
        $this->assertSame('backend:testPost:restore', permission()->in(TestSpace::ADMIN)->restore(TestPost::class));
        $this->assertSame('backend:testPost:destroy', permission()->in(TestSpace::ADMIN)->destroy(TestPost::class));
    }

    public function test_a_subject_that_is_not_a_model_keeps_restore_and_destroy(): void
    {
        $this->assertSame('backend:article:restore', permission()->in(TestSpace::ADMIN)->restore(TestResourcePermission::ARTICLE));
    }

    public function test_an_empty_soft_delete_config_gives_every_model_all_default_actions(): void
    {
        Config::set('permissions.soft_delete_actions', []);

        $this->assertSame('backend:testTag:destroy', permission()->in(TestSpace::ADMIN)->destroy(TestTag::class));
    }

    public function test_an_invalid_soft_delete_config_throws(): void
    {
        Config::set('permissions.soft_delete_actions', ['restore']);

        $this->expectException(PermissionException::class);

        permission()->in(TestSpace::ADMIN)->view(TestTag::class);
    }

    public function test_extended_actions_are_added_once_and_excepted_actions_left_out(): void
    {
        $this->assertSame(
            ['backend:testLabel:viewAny', 'backend:testLabel:view', 'backend:testLabel:update', 'backend:testLabel:delete', 'backend:testLabel:destroy', 'backend:testLabel:read'],
            permissions()->in(TestSpace::ADMIN)->only(TestLabel::class)->names(),
        );
    }

    public function test_excepted_spaces_have_no_names(): void
    {
        $this->assertNotEmpty(permissions()->in(TestSpace::PORTAL)->only(TestLabel::class)->names());
        $this->assertSame([], permissions()->in(TestSpace::GUEST)->only(TestLabel::class)->names());
    }
}
