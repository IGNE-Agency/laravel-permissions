<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests;

use Igne\Permissions\PermissionAction;
use Igne\Permissions\PermissionScope;
use Igne\Permissions\Tests\Fixtures\TestSpace;
use Igne\Permissions\Tests\Fixtures\TestTicket;
use Igne\Permissions\Tests\Fixtures\TestUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Three tickets: the user's own, one of the user's team and one of someone else. The user's space
 * is ADMIN unless a test says otherwise.
 */
final class AuthorizesQueriesTest extends SpatieTestCase
{
    private const int TEAM = 7;

    private TestUser $member;

    private TestTicket $own;

    private TestTicket $related;

    private TestTicket $other;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('users', static function (Blueprint $table): void {
            $table->unsignedBigInteger('team_id')->nullable();
        });
        Schema::create('test_tickets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('team_id')->nullable();
            $table->timestamps();
        });

        $this->registerSubjects(TestTicket::class);

        $this->member = $this->user();
        $this->member->forceFill(['team_id' => self::TEAM])->save();
        $this->member->space = TestSpace::ADMIN;

        $this->own = TestTicket::create(['user_id' => $this->member->getKey()]);
        $this->related = TestTicket::create(['team_id' => self::TEAM]);
        $this->other = TestTicket::create(['user_id' => $this->user()->getKey(), 'team_id' => self::TEAM + 1]);
    }

    public function test_a_plain_grant_adds_no_filter(): void
    {
        $this->grant(permission()->in(TestSpace::ADMIN)->viewAny(TestTicket::class));

        $this->assertSame([$this->own->getKey(), $this->related->getKey(), $this->other->getKey()], $this->visibleKeys());
    }

    public function test_an_own_grant_lists_the_own_records(): void
    {
        $this->grant($this->viewAny(PermissionScope::OWN));

        $this->assertSame([$this->own->getKey()], $this->visibleKeys());
    }

    public function test_a_related_grant_lists_the_related_records(): void
    {
        $this->grant($this->viewAny(PermissionScope::RELATED));

        $this->assertSame([$this->related->getKey()], $this->visibleKeys());
    }

    public function test_both_grants_are_ored(): void
    {
        $this->grant($this->viewAny(PermissionScope::OWN), $this->viewAny(PermissionScope::RELATED));

        $this->assertSame([$this->own->getKey(), $this->related->getKey()], $this->visibleKeys());
    }

    public function test_no_grant_lists_nothing(): void
    {
        $this->grant(permission()->in(TestSpace::ADMIN)->scoped(PermissionScope::OWN)->update(TestTicket::class));

        $this->assertSame([], $this->visibleKeys());
    }

    public function test_a_count_matches_the_rows(): void
    {
        $this->grant($this->viewAny(PermissionScope::RELATED));

        $query = TestTicket::query()->whereAuthorized($this->member, PermissionAction::VIEW_ANY);

        $this->assertSame(1, $query->count());
        $this->assertCount(1, $query->get());
    }

    public function test_the_filter_follows_the_checked_action(): void
    {
        $this->grant($this->viewAny(PermissionScope::OWN), permission()->in(TestSpace::ADMIN)->scoped(PermissionScope::RELATED)->update(TestTicket::class));

        $this->assertSame(
            [$this->related->getKey()],
            TestTicket::query()->whereAuthorized($this->member, PermissionAction::UPDATE)->orderBy('id')->pluck('id')->all(),
        );
    }

    public function test_the_placeholder_combines_the_grants_of_every_space_of_the_user(): void
    {
        $this->member->space = [TestSpace::ADMIN, TestSpace::PORTAL];
        $this->grant($this->viewAny(PermissionScope::OWN), permission()->in(TestSpace::PORTAL)->scoped(PermissionScope::RELATED)->viewAny(TestTicket::class));

        $this->assertSame([$this->own->getKey(), $this->related->getKey()], $this->visibleKeys());

        $this->member->space = TestSpace::PORTAL;

        $this->assertSame([$this->related->getKey()], $this->visibleKeys());
    }

    private function grant(string ...$permissions): void
    {
        $this->member->givePermissionTo(...$permissions);
    }

    private function viewAny(PermissionScope $scope): string
    {
        return permission()->in(TestSpace::ADMIN)->scoped($scope)->viewAny(TestTicket::class);
    }

    /**
     * @return list<mixed>
     */
    private function visibleKeys(): array
    {
        return array_values(TestTicket::query()->whereAuthorized($this->member, PermissionAction::VIEW_ANY)->orderBy('id')->pluck('id')->all());
    }
}
