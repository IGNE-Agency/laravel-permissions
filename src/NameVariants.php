<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\ScopeEnum;

/**
 * Which names of a scoped action to render: the plain name ("post:update"), the scoped names
 * ("post:update:own"), or both. An action without scopes only has its plain name.
 *
 * @internal
 */
final readonly class NameVariants
{
    /**
     * @param  list<ScopeEnum>|null  $scopes  the scopes whose names are included; null for every scope
     */
    private function __construct(
        private bool $includesPlain,
        private ?array $scopes,
    ) {}

    /**
     * The plain name and the name of every scope.
     */
    public static function all(): self
    {
        return new self(true, null);
    }

    /**
     * The plain name only.
     */
    public static function plain(): self
    {
        return new self(true, []);
    }

    /**
     * The names of the given scopes only, without the plain name.
     *
     * @param  list<ScopeEnum>  $scopes
     */
    public static function scoped(array $scopes): self
    {
        return new self(false, $scopes);
    }

    /**
     * Whether the variant is included: null for the plain name, a scope for its scoped name.
     */
    public function includes(?ScopeEnum $scope): bool
    {
        if ($scope === null) {
            return $this->includesPlain;
        }

        return $this->scopes === null || \in_array($scope, $this->scopes, true);
    }
}
