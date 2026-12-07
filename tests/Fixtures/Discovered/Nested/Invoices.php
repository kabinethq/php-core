<?php

namespace Kabinet\Tests\Fixtures\Discovered\Nested;

use Kabinet\Form\Form;
use Kabinet\Resource;
use Kabinet\Table\Table;

final class Invoices extends Resource
{
    public const NAME = 'invoices';

    public const LABEL = 'Invoices';

    public function form(): Form
    {
        return Form::make([]);
    }

    public function table(): Table
    {
        return Table::make();
    }
}
