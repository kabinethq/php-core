<?php

namespace Kabinet\Tests\Fixtures;

use Kabinet\Action;
use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\SelectFilter;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** A small valid resource that pages and API calls can name. */
final class Products extends Resource
{
    public const MODEL = 'Product';

    public const NAME = 'products';

    public const LABEL = 'Products';

    public function form(): Form
    {
        return Form::make([TextInput::make('name')->required()->maxLength(50)]);
    }

    public function table(): Table
    {
        return Table::make()
            ->columns([TextColumn::make('name')->searchable()])
            ->filters([SelectFilter::make('status')->options(Status::class)]);
    }

    public function actions(): array
    {
        return [Action::bulk('archive', fn () => null)];
    }
}
