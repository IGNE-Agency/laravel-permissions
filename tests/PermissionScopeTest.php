<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests;

use Igne\Permissions\Exceptions\PermissionException;
use Igne\Permissions\Normalizer\SegmentNormalizer;
use Igne\Permissions\PermissionAction;
use Igne\Permissions\PermissionDefaults;
use Igne\Permissions\PermissionName;
use Igne\Permissions\PermissionScope;
use Igne\Permissions\Subject;
use Igne\Permissions\Tests\Fixtures\TestCustomAction;
use Igne\Permissions\Tests\Fixtures\TestMemo;
use Igne\Permissions\Tests\Fixtures\TestPost;
use Igne\Permissions\Tests\Fixtures\TestScopedPermission;
use Igne\Permissions\Tests\Fixtures\TestScopedService;
use Igne\Permissions\Tests\Fixtures\TestShorthandAction;
use Igne\Permissions\Tests\Fixtures\TestSpace;
use Igne\Permissions\Tests\Fixtures\TestTask;
use Igne\Permissions\Tests\Fixtures\TestTeamScope;
use Igne\Permissions\Tests\Fixtures\TestTicket;
use Illuminate\Support\Facades\Config;

/**
 * TestTicket has the default scopes in ADMIN and PORTAL, TestTask its own scopes (own and team)
 * without spaces, and TestMemo scopes but an action enum without ScopesActions.
 */
final class PermissionScopeTest extends PermissionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('permissions.subjects', [...Config::array('permissions.subjects'), TestTicket::class, TestTask::class, TestMemo::class]);
    }

    public function test_a_scoped_action_renders_its_plain_name_then_one_per_scope(): void
    {
        $this->assertSame([
            'backend:testTicket:viewAny',
            'backend:testTicket:viewAny:own',
            'backend:testTicket:viewAny:related',
            'backend:testTicket:view',
            'backend:testTicket:view:own',
            'backend:testTicket:view:related',
            'backend:testTicket:create',
            'backend:testTicket:update',
            'backend:testTicket:update:own',
            'backend:testTicket:update:related',
            'backend:testTicket:delete',
            'backend:testTicket:delete:own',
            'backend:testTicket:delete:related',
        ], permissions()->in(TestSpace::ADMIN)->only(TestTicket::class, null, [PermissionScope::OWN, PermissionScope::RELATED])->only(TestTicket::class)->names());
    }

    public function test_whole_lists_contain_every_plain_and_scoped_name(): void
    {
        $all = permissions()->all();

        $this->assertContains('backend:testTicket:update', $all);
        $this->assertContains('backend:testTicket:update:own', $all);
        $this->assertContains('portal:testTicket:view:related', $all);
        $this->assertContains('testTask:delete:team', $all);
        $this->assertNotContains('testTask:delete:related', $all);
    }

    public function test_scoped_builds_one_scoped_name_in_either_order_with_in(): void
    {
        $this->assertSame('backend:testTicket:update:related', permission()->in(TestSpace::ADMIN)->scoped(PermissionScope::RELATED)->update(TestTicket::class));
        $this->assertSame('backend:testTicket:update:related', permission()->scoped(PermissionScope::RELATED)->in(TestSpace::ADMIN)->update(TestTicket::class));
        $this->assertSame('portal:testTicket:viewAny:own', permission()->in(TestSpace::PORTAL)->scoped(PermissionScope::OWN)->action(PermissionAction::VIEW_ANY, TestTicket::class));
        $this->assertSame(
            ['backend:testTicket:view:own', 'backend:testTicket:delete:own'],
            permission()->in(TestSpace::ADMIN)->scoped(PermissionScope::OWN)->any(TestTicket::class, PermissionAction::VIEW, PermissionAction::DELETE),
        );
    }

    public function test_scoped_without_in_renders_the_space_placeholder(): void
    {
        $this->assertSame('{space}:testTicket:view:own', permission()->scoped(PermissionScope::OWN)->view(TestTicket::class));
        $this->assertSame('testTask:update:team', permission()->scoped(TestTeamScope::TEAM)->update(TestTask::class));
    }

    public function test_the_scope_segment_follows_the_prefix_separator_and_normalizer(): void
    {
        Config::set('permissions.prefix', 'app');
        Config::set('permissions.separator', '.');
        Config::set('permissions.normalizer', 'snake');

        $this->assertSame('app.backend.test_ticket.view_any.own', permission()->in(TestSpace::ADMIN)->scoped(PermissionScope::OWN)->viewAny(TestTicket::class));
        $this->assertContains('app.test_task.view_any.team', permissions()->all());
    }

    public function test_every_normalizer_applies_to_the_scope_segment(): void
    {
        $expected = ['camel' => 'post:view:assignedToMe', 'snake' => 'post:view:assigned_to_me', 'kebab' => 'post:view:assigned-to-me', 'studly' => 'Post:View:AssignedToMe'];

        foreach ($expected as $normalizer => $name) {
            $this->assertSame($name, (string) PermissionName::make(
                permission: 'post',
                action: PermissionAction::VIEW,
                scope: TestTeamScope::ASSIGNED_TO_ME,
                normalizer: SegmentNormalizer::fromName($normalizer),
            ));
        }
    }

    public function test_custom_extended_and_excepted_scopes_combine(): void
    {
        $this->assertSame([PermissionScope::OWN, TestTeamScope::TEAM], Subject::ofClass(TestTask::class)->scopes());
        $this->assertSame([PermissionScope::OWN, PermissionScope::RELATED], Subject::ofClass(TestTicket::class)->scopes());
        $this->assertSame([], Subject::ofClass(TestPost::class)->scopes());
    }

    public function test_the_scopes_config_names_the_default_scopes(): void
    {
        Config::set('permissions.scopes', TestTeamScope::class);

        $this->assertSame('backend:testTicket:view:team', permission()->in(TestSpace::ADMIN)->scoped(TestTeamScope::TEAM)->view(TestTicket::class));
    }

    public function test_an_invalid_scopes_config_throws(): void
    {
        Config::set('permissions.scopes', TestCustomAction::class);

        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('Invalid permissions config [scopes]');

        permissions()->all();
    }

    public function test_create_is_not_scoped(): void
    {
        $this->assertFalse(PermissionAction::CREATE->isScoped());
        $this->assertFalse(PermissionAction::ALL->isScoped());
        $this->assertTrue(PermissionAction::UPDATE->isScoped());

        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('is not scoped');

        permission()->in(TestSpace::ADMIN)->scoped(PermissionScope::OWN)->create(TestTicket::class);
    }

    public function test_an_action_enum_without_scopes_actions_gets_no_scoped_names(): void
    {
        $this->assertSame(['testMemo:read', 'testMemo:write'], permissions()->only(TestMemo::class)->names());
        $this->assertNotContains('testMemo:read:own', permissions()->all());

        $this->expectException(PermissionException::class);

        permission()->scoped(PermissionScope::OWN)->action(TestCustomAction::READ, TestMemo::class);
    }

    public function test_a_scope_the_subject_does_not_have_throws(): void
    {
        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('does not support scope [team]');

        permission()->in(TestSpace::ADMIN)->scoped(TestTeamScope::TEAM)->view(TestTicket::class);
    }

    public function test_a_subject_without_scopes_has_no_scoped_name(): void
    {
        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('does not use scopes');

        permission()->in(TestSpace::ADMIN)->scoped(PermissionScope::OWN)->view(TestPost::class);
    }

    public function test_access_has_no_scoped_name(): void
    {
        $this->expectException(PermissionException::class);

        permission()->in(TestSpace::ADMIN)->scoped(PermissionScope::OWN)->access();
    }

    public function test_name_has_no_scoped_name(): void
    {
        $this->expectException(PermissionException::class);

        permission()->scoped(PermissionScope::OWN)->name(TestTicket::class);
    }

    public function test_the_all_shorthand_is_never_a_single_name(): void
    {
        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('shorthand');

        permission()->in(TestSpace::ADMIN)->action(PermissionAction::ALL, TestTicket::class);
    }

    public function test_the_all_shorthand_is_rejected_by_any(): void
    {
        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('shorthand');

        permission()->in(TestSpace::ADMIN)->any(TestTicket::class, PermissionAction::VIEW, PermissionAction::ALL);
    }

    public function test_the_all_shorthand_is_never_a_default_or_listed_action(): void
    {
        $this->assertNotContains(PermissionAction::ALL, PermissionDefaults::actions());
        $this->assertNotContains('backend:testTicket:all', permissions()->all());

        Config::set('permissions.subjects', [TestShorthandAction::class]);

        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('shorthand');

        permissions()->all();
    }

    public function test_a_subject_that_is_not_a_model_cannot_use_scopes(): void
    {
        Config::set('permissions.subjects', [TestScopedService::class]);

        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('only an Eloquent model can');

        permissions()->all();
    }

    public function test_a_permission_enum_cannot_use_scopes(): void
    {
        Config::set('permissions.subjects', [TestScopedPermission::class]);

        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('only an Eloquent model can');

        permission()->name(TestScopedPermission::REPORT);
    }
}
