# Defining permissions

A permission subject is anything the app wants a permission for: a model, an action class, or a case of an enum. The package builds every name from the subjects; the app keeps its roles and labels.

## Subjects

A class implements `PermissionSubject`. The `HasPermissionKey` trait takes the key from the class name:

```php
final class Post extends Model implements PermissionSubject
{
    use HasPermissionKey;
}
```

Name: `post`. The key goes through the configured normalizer, so `BlogPost` becomes `blogPost`.

A permission without a class behind it is a case of a `PermissionEnum`. Each case is a subject; its value is the key:

```php
enum FeaturePermission: string implements PermissionEnum
{
    use ResolvesPermissions;

    case EXPORT_DATA = 'exportData';
}
```

Name: `exportData`.

### Keeping a name after a rename

With `HasPermissionKey`, renaming `Post` to `Article` renames `post` to `article` in every name, and roles lose the stored ones. Define the key yourself to keep it:

```php
public static function permissionKey(): string
{
    return 'post';
}
```

## Options

Every option is an interface on the subject, on a class and on an enum alike. Leave it out and its segment is absent.

| Option | Add to the subject | Names for `Post` |
|--------|--------------------|------------------|
| None | | `post` |
| Default actions | `UsesActions` | `post:viewAny`, `post:view`, `post:create`, `post:update`, `post:delete`, `post:restore`, `post:destroy`; without `restore` and `destroy` for a model without soft deletes, see [soft deletes](#soft-deletes) |
| Own actions | `UsesCustomActions`, `actions()` returns `[PostAction::PUBLISH]` | `post:publish` |
| More actions | `ExtendActions`, `extendActions()` returns `[PostAction::PUBLISH]` | the default names and `post:publish` |
| Fewer actions | `ExceptActions`, `exceptActions()` returns `[PermissionAction::CREATE]` | the default names without `post:create` |
| Every space | `UsesSpaces`, with the space enum in the `spaces` config key | `admin:post:view`, `portal:post:view` |
| Own spaces | `UsesCustomSpaces`, `spaces()` returns `[Space::ADMIN]` | `admin:post:view` |
| Fewer spaces | `ExceptSpaces`, `exceptSpaces()` returns `[Space::PORTAL]` | every space but `portal` |
| Default scopes (models only) | `UsesScopes`, with the scope enum in the `scopes` config key | `post:update`, `post:update:own`, `post:update:related`, and so on for every scoped action; see [scopes](#scopes) |
| Own scopes | `UsesCustomScopes`, `scopes()` returns `[PermissionScope::OWN]` | `post:update`, `post:update:own` |
| More scopes | `ExtendScopes`, `extendScopes()` returns `[PostScope::TEAM]` | the default names and `post:update:team` |
| Fewer scopes | `ExceptScopes`, `exceptScopes()` returns `[PermissionScope::RELATED]` | the default names without the `related` ones |
| Group | `UsesGroup`, `group()` returns `'blog'` | `blog:post:view` |
| Allowed per space | `FiltersPerSpace`, `allowedForSpace()` returns `false` for `Space::PORTAL` | `admin:post:view` only; see [allowed per space](#allowed-per-space) |
| Own implied actions | `ImpliesActions`, `impliedActions()` | Names unchanged; see [implied actions](#implied-actions) |
| Labels | `HasLabel`, `label()` and `description()` | Names unchanged; for admin screens |

`UsesActions`, `UsesSpaces` and `UsesScopes` need no methods. `ExtendActions` and `ExceptActions` include `UsesActions`, `ExceptSpaces` includes `UsesSpaces`, and `UsesCustomScopes`, `ExtendScopes` and `ExceptScopes` include `UsesScopes`, which includes `UsesActions`, so a subject names only the refinement. They apply on top of the subject's own list too: `ExceptSpaces` next to `UsesCustomSpaces` leaves spaces out of `spaces()`. An action in both `extendActions()` and `exceptActions()` is left out. The default actions are the cases of the action enum in the `actions` config key, `PermissionAction` unless the app changes it. Every space is every case of the enum in the `spaces` config key. A subject only writes `actions()` or `spaces()` when it implements `UsesCustomActions` or `UsesCustomSpaces`. A subject with `UsesSpaces` but without its own spaces throws a `PermissionException` while `spaces` is `null`.

The config adds options for every name at once: a `prefix`, the `separator` and the `normalizer`. See [installation](installation.md#config-keys).

## Spaces

A space is an area of the app with its own `access` permission, such as an admin panel or a customer portal. It is a string-backed enum:

```php
enum Space: string implements SpaceEnum
{
    case ADMIN = 'admin';
    case PORTAL = 'portal';

    public function spacePrefix(): string
    {
        return $this->value;
    }
}
```

`spacePrefix()` is the first segment of every name in the space. Every space a subject declares gets `admin:access`, `portal:access`. Spaces are optional: without `UsesSpaces` a subject's names have no space segment and no `access` permission.

Name the enum in the config so `UsesSpaces` subjects get all of its spaces:

```php
'spaces' => Space::class,
```

### Allowed per space

`FiltersPerSpace` decides, per space, whether a subject exists there. A subject that is not allowed in a space has no names in it: nothing about it can be seeded or granted there, every check is denied, and building one of its names with `in()` for that space throws.

A model or other class returns `true` or `false`:

```php
final class Invoice extends Model implements FiltersPerSpace, PermissionSubject, UsesActions, UsesSpaces
{
    // ...

    public static function allowedForSpace(SpaceEnum $space): bool
    {
        return $space !== Space::PORTAL;
    }
}
```

An enum returns the cases allowed in the space. The `FiltersCases` trait gives `all()`, `only()`, `except()` and `none()`:

```php
public static function allowedForSpace(SpaceEnum $space): array
{
    return match ($space) {
        Space::ADMIN => self::all(),
        Space::PORTAL => self::only([self::EXPORT_DATA]),
    };
}
```

### Spaces that require access

By default every name in a space also needs the space's `access` permission: a user with `admin:post:view` but without `admin:access` is denied through the Gate, so removing `admin:access` closes the whole space at once.

| Setting | Effect |
|---------|--------|
| `'requires_access' => true` in the config (the default) | Every space requires its `access` |
| `'requires_access' => false` | No space requires it; `access` is one permission among the others |
| The space enum implements `RequiresAccess` | Its own `spacesRequiringAccess()` decides for its spaces, whatever the config says |

```php
public static function spacesRequiringAccess(): array
{
    return [self::ADMIN];
}
```

See [checking permissions](checking-permissions.md#rules-the-gate-applies).

## Actions

`PermissionAction` is the default set: `viewAny`, `view`, `create`, `update`, `delete`, `restore`, `destroy`. Its values never change. Its `ALL` case is a shorthand for [permission lists](permission-lists.md#every-action-at-once) only: it is never one of a subject's actions and never a name, and listing it in `actions()`, `extendActions()`, `exceptActions()` or `impliedActions()` throws. An app's own set is a string-backed enum:

```php
enum PostAction: string implements PermissionActionEnum
{
    case PUBLISH = 'publish';
    case ARCHIVE = 'archive';
}
```

### Soft deletes

`restore` and `destroy` only mean something next to a soft delete: without one, `delete` is final. A model subject without Laravel's `SoftDeletes` trait therefore does not get them among its default actions:

| Subject | Default actions |
|---------|-----------------|
| A model with `SoftDeletes` | all seven |
| A model without it | `viewAny`, `view`, `create`, `update`, `delete` |
| Any other class or enum | all seven |

A model that needs them without soft deletes adds them back:

```php
final class Post extends Model implements ExtendActions, PermissionSubject, UsesSpaces
{
    use HasPermissionKey;

    public static function extendActions(): array
    {
        return [PermissionAction::RESTORE, PermissionAction::DESTROY];
    }
}
```

`UsesCustomActions` lists its actions as they are; `self::defaultActions()` of the `UsesDefaultActions` trait follows the rule above. The `soft_delete_actions` config key lists the actions concerned; `[]` gives every subject all default actions.

### Scopes

A scope narrows an action to some records: `post:update:own` lets a user update the posts they own, `post:update:related` the posts they are related to, next to the plain `post:update` for every post. Only a model uses scopes, as the record decides whether it is in a scope; `UsesScopes` on any other class or on an enum throws.

```php
final class Post extends Model implements PermissionSubject, UsesScopes, UsesSpaces
{
    use HasPermissionKey;
}
```

`PermissionScope` is the default set: `own` and `related`. Its values never change. Each scope follows the action as the last segment. Per action, the plain name comes first, then one name per scope:

```
admin:post:viewAny  admin:post:viewAny:own  admin:post:viewAny:related
admin:post:view     admin:post:view:own     admin:post:view:related
admin:post:create
admin:post:update   admin:post:update:own   admin:post:update:related
…
```

The action enum decides which actions have scoped names, through `ScopesActions`. In `PermissionAction` every action but `create` is scoped: a record that does not exist yet has no owner. An action enum without `ScopesActions` gets no scoped names.

```php
enum PostAction: string implements PermissionActionEnum, ScopesActions
{
    case PUBLISH = 'publish';
    case IMPORT = 'import';

    public function isScoped(): bool
    {
        return $this === self::PUBLISH;
    }
}
```

An app's own scopes are a string-backed enum that implements `ScopeEnum`. Name it in the `scopes` config key to make it the default set, or return its cases from `scopes()` or `extendScopes()` on one model. `PermissionScope` implements `HasLabel`, so a screen can show an action label with a scope label: "Update (Only own)".

A plain grant covers every scope of its action, and a user holding several scopes passes when any of them passes. The model decides whether a record is in a scope through `ResolvesScopes`; see [scopes through the Gate](checking-permissions.md#scopes-through-the-gate) and [filtering lists](checking-permissions.md#filtering-lists). Implied actions stay within their scope: `update:own` implies `view:own`.

### Implied actions

One action can grant others on the same subject in the same space. By default the config says update grants view and view grants viewAny:

```php
'implied_actions' => [
    PermissionAction::UPDATE->value => [PermissionAction::VIEW],
    PermissionAction::VIEW->value => [PermissionAction::VIEW_ANY],
],
```

A user with `admin:post:update` then passes a Gate check of `admin:post:view` and, through the chain, `admin:post:viewAny`. A scoped grant implies within its scope: `admin:post:update:own` implies `admin:post:view:own`. The rule applies to every subject that lists both actions; a subject without `view` is skipped. Set `'implied_actions' => []` to turn it off.

A subject that implements `ImpliesActions` replaces the config with its own rules:

```php
public static function impliedActions(PermissionActionEnum $action): array
{
    return match ($action) {
        PostAction::ARCHIVE => [PostAction::PUBLISH],
        default => [],
    };
}
```

Each action it names must be one of the subject's own `actions()`. Only the Gate applies implications; Spatie's direct methods see the stored names.

## Discovery

The package scans the `discover` folders, `app/` by default, for every class that implements `PermissionSubject` and every enum that implements `PermissionEnum`. A new subject takes part as soon as its file exists.

Only files that name one of the two interfaces are loaded, plus files that name an abstract class or interface already found to implement one. A subject that reaches the interface only through a parent outside the scanned folders names the interface itself, or goes in the `subjects` config key. Building a name for a subject that is neither discovered nor listed throws.

## The name format

```
[prefix]:[space]:[group]:[key]:[action]:[scope]
```

Every segment but the key is optional; the scope only follows a scoped action of a model with scopes.
