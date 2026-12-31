# Checking permissions

The names are the strings the app stores, so Laravel's Gate takes them as they are, and so do Spatie's methods in an app on Spatie. A name built without `in()` lets the Gate fill in the space of the user it checks, so a policy names only the permission.

## In a policy

```php
public function update(User $user, Post $post): bool
{
    return $user->can(permission()->update($post));
}
```

`permission()->update($post)` renders `{space}:post:update`. The package's Gate hook replaces `{space}` with the checked user's space and checks the concrete name, such as `admin:post:update`, as an ordinary Gate check: whatever grants the stored names, Spatie's hook or the app's own `Gate::before`, and every other `before` and `after` callback apply to it. A subject without spaces has no placeholder and needs none of this.

## The user's space

By default a user is checked in every space whose `access` permission they hold. With Spatie that comes from their roles, so the user model needs nothing. When the app decides the spaces differently, the user model names them:

```php
final class User extends Authenticatable implements HasPermissionSpace
{
    public function permissionSpace(): SpaceEnum|array
    {
        return $this->space;                       // one space: Space::ADMIN
        // return [Space::ADMIN, Space::PORTAL];   // several: granted when any of them grants
        // return [];                              // none: every placeholder check is denied
    }
}
```

With several spaces, `{space}:post:update` is checked as `admin:post:update` and as `portal:post:update`, and passes when either passes. `permissionSpace()` must not check a name built without `in()`, because resolving that name calls it again.

## Entry points

The space always comes from the user the Gate checks:

| Entry point | Whose space |
|-------------|-------------|
| `$user->can()`, `cannot()`, `canAny()` | `$user` |
| `Gate::allows()`, `@can`, `$this->authorize()`, the `can:` middleware | The authenticated user |
| `Gate::forUser($other)->allows()` | `$other` |
| Spatie's `permission:` middleware | The authenticated user |

A guest is denied. Route middleware keeps the placeholder as a fixed string, so `route:cache` works:

```php
Route::get('/posts', PostIndexController::class)->middleware('can:'.permission()->viewAny(Post::class));
```

## Scopes through the Gate

For a model with [scopes](defining-permissions.md#scopes), check the plain name and pass the model:

```php
public function update(User $user, Post $post): bool
{
    return $user->can(permission()->update($post), $post);
}
```

The check passes when the user holds `admin:post:update`, or holds `admin:post:update:own` and owns this post, or holds `admin:post:update:related` and is related to it. A plain grant covers every scope. The scopes do not overlap: a user who holds both `own` and `related` passes when either passes. The model decides through `ResolvesScopes`:

```php
final class Post extends Model implements PermissionSubject, ResolvesScopes, UsesScopes, UsesSpaces
{
    use AuthorizesQueries;
    use HasPermissionKey;

    public function isInScope(ScopeEnum $scope, Authorizable $user): bool
    {
        return match ($scope) {
            PermissionScope::OWN => $this->author()->is($user),
            PermissionScope::RELATED => $this->team->members()->whereKey($user->getKey())->exists(),
        };
    }

    public static function whereInScope(Builder $query, ScopeEnum $scope, Authorizable $user): Builder
    {
        return match ($scope) {
            PermissionScope::OWN => $query->whereBelongsTo($user, 'author'),
            PermissionScope::RELATED => $query->whereHas('team.members', fn (Builder $members) => $members->whereKey($user->getKey())),
        };
    }
}
```

Without the model, a scoped grant counts for `viewAny` only, as the list it opens is filtered by `whereAuthorized()` below. Every other action needs the model: `$user->can(permission()->update(Post::class))` is denied to a user who holds only `update:own`. A scoped check on a model without `ResolvesScopes` throws a `PermissionException`.

## Filtering lists

The `AuthorizesQueries` trait gives the model the `whereAuthorized()` scope, which filters by the same rule as the single-record check:

```php
Post::query()->whereAuthorized($user, PermissionAction::VIEW_ANY)->paginate();
```

| The user holds | Rows |
|----------------|------|
| `admin:post:viewAny` | Every post, no filter |
| `admin:post:viewAny:own` | The posts `whereInScope(PermissionScope::OWN, …)` matches |
| `…:viewAny:own` and `…:viewAny:related` | Both, ORed |
| None of them | None |

The names are built without `in()`, so the user's spaces apply as for every check: a user in two spaces gets the scopes of both.

## An action class as the ability

An [action class](defining-permissions.md) is a subject without actions, so it has one name per space. Pass the class itself to the Gate instead of a string:

```php
$user->can(PublishPost::class);          // the name '{space}:publishPost' in the user's space
$user->can(PublishPost::class, $post);   // PostPolicy::publishPost(), when the policy has it
```

With a first argument whose policy has a method named after the class in camel case, `publishPost()` for `PublishPost`, that method decides. It runs through the Gate, so the policy's `before()` and every `after` callback apply, and a `Response::deny()` message reaches `Gate::inspect()`. The method checks the permission itself, in the space it needs, next to its rules for the record:

```php
public function publishPost(User $user, Post $post): bool
{
    return $user->can(permission()->in(Space::ADMIN)->name(PublishPost::class))
        && ! $post->isPublished();
}
```

Without such a method, or without an argument, the class's own name decides in the checked user's space, as `$user->can(permission()->name(PublishPost::class))` would. A subject with actions, such as a model, is no ability: `$user->can(Post::class)` is left to the Gate, which denies it.

In a controller, `$this->authorize(PublishPost::class, $post)` does not work: Laravel's `AuthorizesRequests` reads a string with a backslash as a model class and guesses the ability from the method name. Ask the Gate instead, through the injected `Illuminate\Contracts\Auth\Access\Gate` or `Gate::authorize(PublishPost::class, $post)`, or from a Form Request's `authorize()`.

## Space access on a route group

`EnsureSpaceAccess` lets a request through only for a user who holds the `access` permission of one of the given spaces, such as the spaces a single-page app serves while an admin panel has its own:

```php
use Igne\Permissions\Http\Middleware\EnsureSpaceAccess;

Route::middleware(['auth:sanctum', EnsureSpaceAccess::using(Space::PORTAL, Space::GUEST)])->group(function (): void {
    // ...
});
```

The package registers the middleware under the alias `space`, so a route can name the spaces by their values, as with Sanctum's `abilities:`. `EnsureSpaceAccess::using()` takes the enum cases instead, so a typo fails where it is written. An app that already has a `space` alias keeps its own and reaches this middleware through `using()`.

```php
Route::middleware(['auth:sanctum', 'space:portal,guest'])->group(function (): void {
    // ...
});
```

The check goes through the Gate, so roles and revocations count as for any other name. Anyone else, a guest included, gets a `SpaceAccessDeniedException`: an `AuthorizationException` that Laravel answers with 403. Its code, `SpaceAccessDeniedException::CODE` (`space_access_required`), tells it apart from other refusals, as the code of a policy response would, for an app that renders its own error codes. A space that no registered subject declares, or the middleware without spaces, throws a `PermissionException`.

## A fixed space

When the space is not the user's own, name it: `$user->can(permission()->in(Space::ADMIN)->view(Post::class))`. Seeding and granting need this form as well. In an app on Spatie, its direct methods such as `givePermissionTo()` and `hasPermissionTo()` never reach the Gate and need this form too; a placeholder name throws Spatie's `PermissionDoesNotExist` there.

## Rules the Gate applies

Five `Gate::before` hooks run ahead of any callback that grants, Spatie's or the app's own. Each steps aside for a name it has no rule for:

1. **Space access**: in a space that requires access (every space, by default), a name is denied unless the user also holds the space's `access`.
2. **Action classes**: an action class as the ability goes to its policy method or its own name, as above.
3. **The placeholder**: replaced by the user's space, as above.
4. **Scopes**: a plain name is granted when the user holds one of its scoped names and the model passed to the check is in that scope, as above.
5. **Implied actions**: a name is granted when the user holds a name that implies it, such as `admin:post:update` for `admin:post:view` with the default config. Within a scope too: `update:own` implies `view:own`, so `$user->can(permission()->view($post), $post)` passes for the author who holds only `update:own`.

Both rules are configured in `config/permissions.php` and can be overridden per space enum or per subject; see [spaces that require access](defining-permissions.md#spaces-that-require-access) and [implied actions](defining-permissions.md#implied-actions).

The extra checks go through the Gate too, so revocations apply to them. Spatie's direct methods, in an app on Spatie, see only the stored names: holding `admin:post:update` does not make `hasPermissionTo('admin:post:update:own')` true, and holding `update:own` does not make `hasPermissionTo('admin:post:update')` true for any post.

## What the package decides and what a policy decides

The subjects say which permissions exist and which grant which. Whether a record is a user's own or related to them is answered once, by the model's `ResolvesScopes`, and a role decides per scope whether that is enough:

```php
// Editors may update every post, authors only their own: the role holds 'admin:post:update' or 'admin:post:update:own'.
return $user->can(permission()->update($post), $post);
```

A rule that is not about a scope, such as a post that is locked once published, stays in the policy next to the check:

```php
return ! $post->isLocked() && $user->can(permission()->update($post), $post);
```

## Revoking and the permission cache

In an app on Spatie: Spatie caches permissions for 24 hours and flushes the cache through its own methods. A change made around them shows after `php artisan permission:cache-reset`. A loaded user model keeps the roles it loaded; reload it with `$user->fresh()` where a revocation must count at once. The rules above add no cache of their own.

## What throws and what is denied

| Situation | Result |
|-----------|--------|
| The checked user holds no space's `access` and does not implement `HasPermissionSpace` | Denied |
| A guest | Denied, 403 from the middlewares |
| The resolved name was never seeded | Denied |
| With Spatie, a placeholder name in one of its direct methods | Spatie's `PermissionDoesNotExist` |
| A name in a space that requires access, without that `access` | Denied, 403 from the middlewares |
| An implied action the subject does not list | `PermissionException` |
| A scoped check or `whereAuthorized()` on a model without `ResolvesScopes` | `PermissionException` |
| A permission subject class as the ability that is not registered | `PermissionException` |
| A scoped grant and a check without the model, for any action but `viewAny` | Denied |

A placeholder check evaluates twice, so `GateEvaluated` events and `Gate::after` callbacks see `{space}:post:view` and then `admin:post:view`.
