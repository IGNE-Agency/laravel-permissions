<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests;

use Igne\Permissions\Exceptions\PermissionException;
use Igne\Permissions\Exceptions\SpaceAccessDeniedException;
use Igne\Permissions\Http\Middleware\EnsureSpaceAccess;
use Igne\Permissions\Tests\Fixtures\TestSpace;
use Illuminate\Support\Facades\Route;

final class EnsureSpaceAccessTest extends SpatieTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/portal', static fn (): string => 'ok')->middleware(EnsureSpaceAccess::using(TestSpace::PORTAL, TestSpace::GUEST));
    }

    public function test_a_user_with_access_to_one_of_the_spaces_passes(): void
    {
        $this->actingAs($this->user(permission()->in(TestSpace::GUEST)->access()))->get('/portal')->assertOk();
    }

    public function test_a_user_without_access_to_any_of_the_spaces_is_refused(): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(SpaceAccessDeniedException::class);
        $this->expectExceptionCode(SpaceAccessDeniedException::CODE);

        $this->actingAs($this->user(permission()->in(TestSpace::ADMIN)->access()))->get('/portal');
    }

    public function test_the_refusal_is_a_forbidden_response(): void
    {
        $this->actingAs($this->user(permission()->in(TestSpace::ADMIN)->access()))->get('/portal')->assertForbidden();
    }

    public function test_a_guest_is_refused(): void
    {
        $this->get('/portal')->assertForbidden();
    }

    public function test_the_alias_takes_the_space_values(): void
    {
        Route::get('/aliased', static fn (): string => 'ok')->middleware('space:portal,guest');

        $this->actingAs($this->user(permission()->in(TestSpace::GUEST)->access()))->get('/aliased')->assertOk();
        $this->actingAs($this->user(permission()->in(TestSpace::ADMIN)->access()))->get('/aliased')->assertForbidden();
    }

    public function test_an_unknown_space_throws(): void
    {
        Route::get('/unknown', static fn (): string => 'ok')->middleware(EnsureSpaceAccess::class.':unknown');

        $this->withoutExceptionHandling();
        $this->expectException(PermissionException::class);

        $this->actingAs($this->user())->get('/unknown');
    }

    public function test_the_middleware_needs_a_space(): void
    {
        Route::get('/none', static fn (): string => 'ok')->middleware(EnsureSpaceAccess::using());

        $this->withoutExceptionHandling();
        $this->expectException(PermissionException::class);

        $this->actingAs($this->user())->get('/none');
    }
}
