<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests;

use Igne\Permissions\Exceptions\PermissionException;
use Igne\Permissions\PermissionAction;
use Igne\Permissions\PermissionScope;
use Igne\Permissions\Tests\Fixtures\TestSpace;
use Igne\Permissions\Tests\Fixtures\TestTask;
use Igne\Permissions\Tests\Fixtures\TestTicket;
use Igne\Permissions\Tests\Fixtures\TestUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

/**
 * Checks on TestTicket in ADMIN: a ticket is its creator's own and related to its team.
 */
final class ScopeResolverTest extends SpatieTestCase
{
    private const int TEAM = 7;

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

        $this->registerSubjects(TestTicket::class, TestTask::class);
    }

    public function test_a_plain_grant_covers_every_record(): void
    {
        $user = $this->member(permission()->in(TestSpace::ADMIN)->update(TestTicket::class));

        $this->assertTrue($user->can($this->update(), $this->ticketOf(null)));
    }

    public function test_an_own_grant_passes_on_the_users_own_record_only(): void
    {
        $user = $this->member($this->update(PermissionScope::OWN));

        $this->assertTrue($user->can($this->update(), $this->ticketOf($user)));
        $this->assertFalse($user->can($this->update(), $this->ticketOf(null)));
        $this->assertFalse($user->can($this->update(), $this->ticketOf(null, self::TEAM)));
    }

    public function test_a_related_grant_passes_on_a_related_record_only(): void
    {
        $user = $this->member($this->update(PermissionScope::RELATED));

        $this->assertTrue($user->can($this->update(), $this->ticketOf(null, self::TEAM)));
        $this->assertFalse($user->can($this->update(), $this->ticketOf($user)));
    }

    public function test_both_scopes_pass_when_either_passes(): void
    {
        $user = $this->member($this->update(PermissionScope::OWN), $this->update(PermissionScope::RELATED));

        $this->assertTrue($user->can($this->update(), $this->ticketOf($user)));
        $this->assertTrue($user->can($this->update(), $this->ticketOf(null, self::TEAM)));
        $this->assertFalse($user->can($this->update(), $this->ticketOf(null)));
    }

    public function test_a_scoped_grant_is_not_a_plain_grant_for_another_action(): void
    {
        $user = $this->member($this->update(PermissionScope::OWN));

        $this->assertFalse($user->can(permission()->in(TestSpace::ADMIN)->delete(TestTicket::class), $this->ticketOf($user)));
    }

    public function test_a_revoked_scoped_grant_grants_nothing(): void
    {
        $user = $this->member($this->update(PermissionScope::OWN));
        $user->revokedPermissions = [$this->update(PermissionScope::OWN)];

        $this->assertFalse($user->can($this->update(), $this->ticketOf($user)));
    }

    public function test_a_scoped_grant_needs_the_space_access(): void
    {
        Config::set('permissions.requires_access', true);
        $without = $this->member($this->update(PermissionScope::OWN));
        $with = $this->member($this->update(PermissionScope::OWN), permission()->in(TestSpace::ADMIN)->access());

        $this->assertFalse($without->can($this->update(), $this->ticketOf($without)));
        $this->assertTrue($with->can($this->update(), $this->ticketOf($with)));
    }

    public function test_the_placeholder_resolves_to_the_users_space_first(): void
    {
        $user = $this->member($this->update(PermissionScope::OWN));
        $user->space = TestSpace::ADMIN;

        $this->assertTrue($user->can(permission()->update(TestTicket::class), $this->ticketOf($user)));

        $user->space = TestSpace::PORTAL;

        $this->assertFalse($user->can(permission()->update(TestTicket::class), $this->ticketOf($user)));
    }

    public function test_an_implied_action_resolves_within_the_scope(): void
    {
        Config::set('permissions.implied_actions', [
            PermissionAction::UPDATE->value => [PermissionAction::VIEW],
            PermissionAction::VIEW->value => [PermissionAction::VIEW_ANY],
        ]);
        $user = $this->member($this->update(PermissionScope::OWN));
        $view = permission()->in(TestSpace::ADMIN)->view(TestTicket::class);

        $this->assertTrue($user->can($view, $this->ticketOf($user)));
        $this->assertFalse($user->can($view, $this->ticketOf(null, self::TEAM)));
        $this->assertTrue($user->can(permission()->in(TestSpace::ADMIN)->viewAny(TestTicket::class)));
    }

    public function test_view_any_without_a_model_passes_on_a_scoped_grant(): void
    {
        $user = $this->member(permission()->in(TestSpace::ADMIN)->scoped(PermissionScope::RELATED)->viewAny(TestTicket::class));
        $viewAny = permission()->in(TestSpace::ADMIN)->viewAny(TestTicket::class);

        $this->assertTrue($user->can($viewAny));
        $this->assertTrue($user->can($viewAny, TestTicket::class));
        $this->assertFalse($this->member()->can($viewAny));
    }

    public function test_another_action_without_a_model_is_refused_on_a_scoped_grant(): void
    {
        $user = $this->member($this->update(PermissionScope::OWN));

        $this->assertFalse($user->can($this->update()));
        $this->assertFalse($user->can($this->update(), TestTicket::class));
    }

    public function test_a_model_without_resolves_scopes_throws(): void
    {
        $user = $this->member(permission()->scoped(PermissionScope::OWN)->update(TestTask::class));

        $this->expectException(PermissionException::class);
        $this->expectExceptionMessage('ResolvesScopes');

        $user->can(permission()->update(TestTask::class), new TestTask);
    }

    private function update(?PermissionScope $scope = null): string
    {
        $permission = permission()->in(TestSpace::ADMIN);

        return ($scope === null ? $permission : $permission->scoped($scope))->update(TestTicket::class);
    }

    private function member(string ...$permissions): TestUser
    {
        $user = $this->user(...$permissions);
        $user->forceFill(['team_id' => self::TEAM])->save();

        return $user;
    }

    private function ticketOf(?TestUser $owner, ?int $team = null): TestTicket
    {
        return TestTicket::create(['user_id' => $owner?->getKey(), 'team_id' => $team]);
    }
}
