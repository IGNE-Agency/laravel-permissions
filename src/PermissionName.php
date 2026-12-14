<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\PermissionEnum;
use Igne\Permissions\Contracts\ScopeEnum;
use Igne\Permissions\Contracts\SpaceEnum;
use Igne\Permissions\Normalizer\SegmentNormalizer;

/**
 * Immutable value object for a single resolved permission string.
 *
 * Composed of up to six segments (global prefix, space prefix, group, permission, action, scope),
 * each normalized by the same {@see SegmentNormalizer} and joined by the separator.
 * Null and empty segments are dropped.
 */
final readonly class PermissionName
{
    private function __construct(public string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * @param  bool  $spacePlaceholder  Without a space, render {@see Permissions::SPACE_PLACEHOLDER} in its position, never normalized.
     */
    public static function make(
        PermissionEnum|string|null $permission = null,
        ?PermissionActionEnum $action = null,
        ?ScopeEnum $scope = null,
        ?SpaceEnum $space = null,
        ?string $group = null,
        ?string $prefix = null,
        string $separator = ':',
        ?SegmentNormalizer $normalizer = null,
        bool $spacePlaceholder = false,
    ): self {
        $normalize = $normalizer ?? SegmentNormalizer::default();

        $segments = [
            self::normalized($prefix, $normalize),
            $space === null
                ? ($spacePlaceholder ? Permissions::SPACE_PLACEHOLDER : null)
                : self::normalized($space->spacePrefix(), $normalize),
            self::normalized($group, $normalize),
            self::normalized($permission instanceof PermissionEnum ? (string) $permission->value : $permission, $normalize),
            self::normalized($action === null ? null : (string) $action->value, $normalize),
            self::normalized($scope === null ? null : (string) $scope->value, $normalize),
        ];

        return new self(implode($separator, array_filter($segments, static fn (?string $segment): bool => $segment !== null)));
    }

    private static function normalized(?string $segment, SegmentNormalizer $normalize): ?string
    {
        if ($segment === null || $segment === '') {
            return null;
        }

        return $normalize($segment);
    }
}
