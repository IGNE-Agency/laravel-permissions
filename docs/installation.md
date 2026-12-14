# Installation

## Requirements

- PHP 8.4
- Laravel 12 or 13
- Optional: spatie/laravel-permission 7 or 8, installed and migrated in the app

## Storing and granting

The package builds names and lists; it stores and grants nothing. Whatever answers `$user->can($name)` in the app receives the names:

- **With spatie/laravel-permission**, the app seeds the names as Spatie permissions and grants them through Spatie's roles. Nothing else needs setting up.
- **Without it**, the app stores the names its own way and grants them in a `Gate::before` callback:

```php
Gate::before(fn (User $user, string $ability): ?bool => $user->holdsPermission($ability) ? true : null);
```

Return `null` rather than `false` for a name the user does not hold, so the Gate goes on to the policies.
The role checks of the [access guard](access-guard.md#role-checks) also need a role lookup.

## Install

```bash
composer require igne-agency/laravel-permissions
php artisan vendor:publish --tag=permissions-config
```

Laravel discovers the service provider. The published `config/permissions.php` only needs the keys the app changes; the package merges its defaults underneath.

## Config keys

| Key | Default | Meaning | Example |
|-----|---------|---------|---------|
| `discover` | `[app_path()]` | Folders scanned for permission subjects | `[app_path(), base_path('modules')]` |
| `subjects` | `[]` | Subjects outside those folders | `[\Vendor\Package\Comment::class]` |
| `actions` | `PermissionAction::class` | The action enum whose cases every `UsesActions` subject gets | `PostAction::class` |
| `soft_delete_actions` | restore and destroy | The default actions a model without `SoftDeletes` does not get | `[]` gives every subject all default actions |
| `spaces` | `null` | The space enum whose cases every `UsesSpaces` subject gets | `Space::class` |
| `scopes` | `PermissionScope::class` | The scope enum whose cases every `UsesScopes` model gets | `PostScope::class` |
| `separator` | `':'` | Joins the segments of a name | `'.'` gives `admin.post.view` |
| `normalizer` | `'camel'` | Casing of every segment: `camel`, `snake`, `kebab` or `studly` | `'snake'` gives `admin:blog_post:view_any` |
| `prefix` | `null` | A first segment for every name | `'app'` gives `app:admin:post:view` |
| `implied_actions` | update grants view, view grants viewAny | Per action value, the actions a grant of it also grants through the Gate | `[]` turns it off |
| `requires_access` | `true` | Whether every name in a space needs the space's `access` too | `false` makes `access` an ordinary permission |

A folder in `discover` that does not exist, an unknown normalizer or a `subjects` entry that is not a subject throws a `PermissionException`.
So does an `implied_actions` or `soft_delete_actions` entry that lists anything other than action enum cases, an `actions` entry that is not an action enum, a `spaces` entry that is not a space enum, and a `scopes` entry that is not a scope enum. A `UsesSpaces` subject without its own spaces throws while `spaces` is `null`.

## Versioning

The names are stored in every installing app's database. Releases follow semantic versioning, and any change to a generated name is a major version. During 0.x the package is not stable yet: a minor release may change names, and its release notes say which. Changing `separator`, `normalizer` or `prefix` in an app that already has permissions is a data migration in that app.
