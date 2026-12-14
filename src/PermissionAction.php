<?php

declare(strict_types=1);

namespace Igne\Permissions;

use Igne\Permissions\Contracts\HasLabel;
use Igne\Permissions\Contracts\PermissionActionEnum;
use Igne\Permissions\Contracts\ScopesActions;
use Igne\Permissions\Contracts\UsesActions;

/**
 * The default action set: the default of the "actions" config key, which every {@see UsesActions}
 * subject gets unless it lists its own.
 *
 * The values are stored data in every installing app; they never change.
 *
 * ALL is a shorthand for lists only: only() and except() expand it to the subject's actions. It is
 * never one of a subject's actions, never rendered and never stored, so a grant never silently
 * covers an action added later.
 */
enum PermissionAction: string implements HasLabel, PermissionActionEnum, ScopesActions
{
    case VIEW_ANY = 'viewAny';
    case VIEW = 'view';
    case CREATE = 'create';
    case UPDATE = 'update';
    case DELETE = 'delete';
    case RESTORE = 'restore';
    case DESTROY = 'destroy';
    case ALL = 'all';

    public function label(): string
    {
        return match ($this) {
            self::VIEW_ANY => __('View Any'),
            self::VIEW => __('View'),
            self::CREATE => __('Create'),
            self::UPDATE => __('Update'),
            self::DELETE => __('Delete'),
            self::RESTORE => __('Restore'),
            self::DESTROY => __('Destroy'),
            self::ALL => __('All'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::VIEW_ANY => __('View a list of all items for this resource.'),
            self::VIEW => __('View any single item of this resource.'),
            self::CREATE => __('Create a new item for this resource.'),
            self::UPDATE => __('Update any single item of this resource.'),
            self::DELETE => __('Delete any single item of this resource.'),
            self::RESTORE => __('Restore any deleted item of this resource.'),
            self::DESTROY => __('Permanently delete any item of this resource.'),
            self::ALL => __('Perform all actions on all items of this resource.'),
        };
    }

    /**
     * Every action on existing records; create has no record yet, and the ALL shorthand is never
     * rendered.
     */
    public function isScoped(): bool
    {
        return $this !== self::CREATE && $this !== self::ALL;
    }
}
