# kabinet/core

The framework-free PHP core of [kabinet](https://kabinethq.com): declarative resources, pages, actions and
metrics, their schema and validation, and the panel's JSON API handlers. For framework adapters and plugin
authors; an app installs an adapter, which brings this package.

## Install

In a Laravel app, install the adapter instead:

```sh
composer require kabinet/laravel
```

To build an adapter or a framework-free plugin on the core alone:

```sh
composer require kabinet/core
```

Requires PHP 8.3+. No other dependency.

## How it fits

The core never touches the framework directly. It reaches the database, access checks, files, the queue,
events and notifications through the ports in `Kabinet\Ports`, which an adapter implements and sets at boot
with `Kabinet\Backend::use(...)`. The HTTP side is `Kabinet\Http\Api`: a plain `Kabinet\Http\Request` in, a plain
`Kabinet\Http\Response` out.

The app builds a `Kabinet\Kabinet` with its resources and pages:

```php
use Kabinet\Kabinet;

$kabinet = (new Kabinet)
    ->allow(fn (User $user) => $user->is_staff)   // who may sign in
    ->resource(OrderResource::class)
    ->page(DashboardPage::class)
    ->validate();                                  // a typo in a page or action name fails here, at boot
```

Plugins use the panel's public hooks: `listen` (record changes, inside their transaction), `recordRoute`
(`GET {prefix}/resources/{resource}/records/{id}/{name}`) and `extendSchema`.

## Learn more

- Docs (Laravel): https://kabinethq.com/backends/laravel-php/
- Plugins and hooks: https://kabinethq.com/backends/laravel-php/plugins
- The protocol: https://kabinethq.com/guide/protocol
- Adapter: [`kabinet/laravel`](https://packagist.org/packages/kabinet/laravel)

## License

MIT
