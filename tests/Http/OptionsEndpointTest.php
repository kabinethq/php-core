<?php

namespace Kabinet\Tests\Http;

use Kabinet\Form\Form;
use Kabinet\Form\RelationshipSelect;
use Kabinet\Form\Select;
use Kabinet\Http\Api;
use Kabinet\Http\Request;
use Kabinet\Kabinet;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Tests\TestCase;

/** A parent's value in `depends[…]` reaches the options' query only when the parent offers it. */
final class OptionsEndpointTest extends TestCase
{
    public function test_a_select_parent_must_offer_the_value(): void
    {
        $api = new Api((new Kabinet)->resource(Customers::class));
        $request = new Request($this->user, query: ['depends' => ['country' => 'xx']]);

        $this->assertSame(['data' => []], $api->options($request, 'customers', 'city_id')->data);
    }
}

final class Customers extends Resource
{
    public const MODEL = 'Customer';

    public const NAME = 'customers';

    public const LABEL = 'Customers';

    public function form(): Form
    {
        return Form::make([
            Select::make('country')->options(['ua' => 'Ukraine']),
            RelationshipSelect::make('city_id')->relationship('city', 'name')->dependsOn(['country']),
        ]);
    }

    public function table(): Table
    {
        return Table::make();
    }
}
