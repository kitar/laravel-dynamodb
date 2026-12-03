# Upgrade Guide

## Upgrading to 2.0 from 1.x

v2 re-ports its Eloquent overrides from Laravel 13, so the model behaves more like a regular Eloquent model. Review the changes below.

### Requirements

- PHP 8.3 or later
- Laravel 13

Update `kitar/laravel-dynamodb` to `^2.0` together with Laravel 13. If you are on Laravel 12 or earlier, keep using v1.x.

### Model

#### `increment()` and `decrement()` update `updated_at`

If the model uses timestamps, `increment()` and `decrement()` now also write `updated_at`, as Eloquent does. To set the value yourself, pass `updated_at` in the extra attributes. To keep it unchanged, wrap the call in `withoutTimestamps()`:

```php
Thread::withoutTimestamps(fn () => $thread->increment('Views'));
```

After the update, the incremented attribute and the automatically set `updated_at` are no longer marked as dirty, so a following `save()` won't send them again.

#### `increment()` and `decrement()` apply casts on a loaded model

On a model loaded from DynamoDB, the extra attributes now go through the model's mutators and casts before they are sent. For example, an array passed to an attribute with the `array` cast is stored as a JSON string, not as a map.

If the incremented attribute uses a cast that implements `DeviatesCastableAttributes`, the amount is also converted by the cast. Pass the amount in the same unit as the attribute value, not in the stored unit.

#### Items are addressed by their original key

> If your code changes a key attribute on a loaded model and then calls `delete()`, `increment()`, or `decrement()`, it now affects the original item. DynamoDB doesn't allow updating key attributes, so to change the key, create a new item and delete the old one.

A default key value on a new model (set by `$sortKeyDefault` or `$attributes`) is not an original value, so `isDirty()` now returns `true` for it. `save()` doesn't send it when it updates an existing item.

#### Models record their connection name

A model now records the name of its connection when it is retrieved or first saved, as Eloquent does. After that, it keeps using that connection even if the default connection changes.

`is()` compares the connection name, so it now returns `false` between a retrieved model and a new, unsaved instance with the same key, unless the instance has the same connection name set.

#### Unique IDs are generated on insert

Models using `HasUuids` or `HasUlids` now get their unique IDs before the `creating` event, as Eloquent does. If a `creating` listener sets the key only when it is empty, it no longer does so. Set the key before calling `save()`, or remove the trait if you generate the key yourself.

#### `delete()` returns `null` for an unsaved model without a key

Calling `delete()` on a model that doesn't exist and has no key now returns `null` instead of throwing `KeyMissingException`.

### Query Builder

#### Comparing with `null`

A comparison with `null`, such as `filter('deleted_at', '=', null)`, now matches the DynamoDB `NULL` type. In v1, it built an invalid expression and DynamoDB rejected the request. With `null`, the operators `<`, `<=`, `>` and `>=` throw `InvalidArgumentException`.

#### Negated `between` conditions

`filterBetween()`, `conditionBetween()` and `keyConditionBetween()` now respect the `$not` argument, and so does `whereNotBetween()` in a nested closure. v1 ignored the negation, so `filterBetween('score', [1, 5], 'and', true)` matched the items inside the range. It now matches the items outside the range.

DynamoDB doesn't accept a negated key condition. If you pass `$not` to `keyConditionBetween()`, remove it.

#### `Grammar` requires a connection

If you create `Kitar\Dynamodb\Query\Grammar` yourself, pass the connection to the constructor:

```php
$grammar = new Grammar($connection);
```

#### `Processor` methods take the connection name

`processSingleItem()`, `processMultipleItems()` and `processBatchGetItems()` of `Kitar\Dynamodb\Query\Processor` now take the connection name as the third argument. If you override them, add the argument, and pass it on to the parent method or to `newFromBuilder()`:

```php
public function processSingleItem(Result $awsResponse, $modelClass = null, $connection = null)
```

### Authentication

#### `AuthUserProvider` ignores every key that contains `password`

`retrieveByCredentials()` now ignores every credential key that contains `password` (for example `password_confirmation`), as Laravel's `EloquentUserProvider` does. v1 ignored only the `password` key. If your key attribute or `api_token_name` contains `password`, the provider can no longer look up users by it.
