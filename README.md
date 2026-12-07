# kabinet/core

The framework-free PHP core of kabinet: declarative resources and pages, their schema, validation and the
panel's API handlers (`Kabinet\Http\Api`: a plain `Request` in, a plain `Response` out). PHP 8.3+, no other
dependency. It reaches the framework only through the ports in `Kabinet\Ports`, which an adapter implements
and sets at boot (`Backend::use`): `kabinet/laravel` or `kabinet/symfony`.

The app builds a `Kabinet\Panel` with its resources and pages, as its framework registers services:

```php
$panel = (new Panel)
    ->resource(OrderResource::class)
    ->page(DashboardPage::class)
    ->validate();
```

Plugins use the panel's public hooks: `listen` (record changes, in their transaction), `recordRoute`
(`GET /kabinet/resources/{resource}/records/{id}/{name}`) and `extendSchema`.

License: MIT.
