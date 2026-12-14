<?php

declare(strict_types=1);

namespace Igne\Permissions\Tests;

use Igne\Permissions\NameVariants;
use Igne\Permissions\PermissionScope;
use PHPUnit\Framework\TestCase;

final class NameVariantsTest extends TestCase
{
    public function test_all_includes_the_plain_name_and_every_scope(): void
    {
        $variants = NameVariants::all();

        $this->assertTrue($variants->includes(null));
        $this->assertTrue($variants->includes(PermissionScope::OWN));
        $this->assertTrue($variants->includes(PermissionScope::RELATED));
    }

    public function test_plain_includes_only_the_plain_name(): void
    {
        $variants = NameVariants::plain();

        $this->assertTrue($variants->includes(null));
        $this->assertFalse($variants->includes(PermissionScope::OWN));
    }

    public function test_scoped_includes_only_the_given_scopes(): void
    {
        $variants = NameVariants::scoped([PermissionScope::OWN]);

        $this->assertFalse($variants->includes(null));
        $this->assertTrue($variants->includes(PermissionScope::OWN));
        $this->assertFalse($variants->includes(PermissionScope::RELATED));
    }
}
