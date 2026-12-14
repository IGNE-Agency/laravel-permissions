<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests;

use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\PermissionAction;
use Igne\Permissions\SelectedActions;
use Igne\Permissions\Subject;
use Igne\Permissions\Tests\Fixtures\TestCustomAction;
use Igne\Permissions\Tests\Fixtures\TestExportReports;
use Igne\Permissions\Tests\Fixtures\TestPost;

final class SelectedActionsTest extends PermissionTestCase
{
    public function test_every_holds_each_action_of_the_subject(): void
    {
        $post = Subject::ofClass(TestPost::class);

        $this->assertSame($post->actions(), SelectedActions::every()->of($post));
    }

    public function test_only_holds_the_listed_actions_once(): void
    {
        $actions = SelectedActions::only([PermissionAction::VIEW, PermissionAction::UPDATE, PermissionAction::VIEW]);

        $this->assertSame([PermissionAction::VIEW, PermissionAction::UPDATE], $actions->of(Subject::ofClass(TestPost::class)));
    }

    public function test_none_and_an_empty_list_hold_nothing(): void
    {
        $this->assertTrue(SelectedActions::none()->isNone());
        $this->assertTrue(SelectedActions::only([])->isNone());
        $this->assertFalse(SelectedActions::every()->isNone());
    }

    public function test_from_list_turns_the_all_shorthand_into_every(): void
    {
        $this->assertTrue(SelectedActions::fromList([PermissionAction::VIEW, PermissionAction::ALL])->isEvery());
        $this->assertFalse(SelectedActions::fromList([PermissionAction::VIEW])->isEvery());
    }

    public function test_merge_joins_lists_and_every_wins(): void
    {
        $post = Subject::ofClass(TestPost::class);
        $view = SelectedActions::only([PermissionAction::VIEW]);

        $this->assertSame(
            [PermissionAction::VIEW, PermissionAction::UPDATE],
            $view->merge(SelectedActions::only([PermissionAction::UPDATE, PermissionAction::VIEW]))->of($post),
        );
        $this->assertTrue($view->merge(SelectedActions::every())->isEvery());
        $this->assertTrue(SelectedActions::every()->merge(SelectedActions::none())->isEvery());
    }

    public function test_for_subject_keeps_what_the_subject_supports(): void
    {
        $post = Subject::ofClass(TestPost::class);

        $this->assertSame(
            [PermissionAction::VIEW],
            SelectedActions::only([PermissionAction::VIEW, TestCustomAction::READ])->forSubject($post)->of($post),
        );
        $this->assertTrue(SelectedActions::every()->forSubject($post)->isEvery());
        $this->assertTrue(SelectedActions::every()->forSubject(Subject::ofClass(TestExportReports::class))->isNone());
    }

    public function test_first_listed_never_matches_every(): void
    {
        $isRead = static fn (PermissionActionEnum $action): bool => $action === TestCustomAction::READ;

        $this->assertSame(TestCustomAction::READ, SelectedActions::only([PermissionAction::VIEW, TestCustomAction::READ])->firstListed($isRead));
        $this->assertNull(SelectedActions::every()->firstListed($isRead));
    }
}
