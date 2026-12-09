<?php

namespace Kabinet\Tests\Fixtures;

use Kabinet\Form\Form;
use Kabinet\Page;
use Kabinet\Resource;
use Kabinet\Table\Table;

/** Resources and pages for the menu: who opens them is the user's `admin` flag. */
abstract class MenuResource extends Resource
{
    public function form(): Form
    {
        return Form::make([]);
    }

    public function table(): Table
    {
        return Table::make();
    }
}

final class Orders extends MenuResource
{
    public const NAME = 'orders';

    public const LABEL = 'Orders';

    public const GROUP = ['Sales'];

    public const ICON = 'shopping-cart';
}

final class Customers extends MenuResource
{
    public const NAME = 'customers';

    public const LABEL = 'Customers';

    public const GROUP = ['Sales'];

    public const SORT = -5;
}

final class Secrets extends MenuResource
{
    public const NAME = 'secrets';

    public const LABEL = 'Secrets';

    public function viewableBy(object $user): bool
    {
        return $user->admin;
    }
}

final class Dashboard extends Page
{
    public const NAME = 'dashboard';

    public const LABEL = 'Dashboard';

    public function layout(): array
    {
        return [];
    }
}

final class Reports extends Page
{
    public const NAME = 'reports';

    public const LABEL = 'Reports';

    public const GROUP = ['Sales'];

    public function layout(): array
    {
        return [];
    }

    public function allows(object $user): bool
    {
        return $user->admin;
    }
}

/** Label and group from methods, as an app reading them from translations does. */
final class Invoices extends MenuResource
{
    public const NAME = 'invoices';

    public static function label(): string
    {
        return 'Рахунки';
    }

    public static function group(): array
    {
        return ['Продажі'];
    }
}

final class Attachments extends MenuResource
{
    public const NAME = 'attachments';

    public const LABEL = 'Attachments';

    public const MENU = false;
}
