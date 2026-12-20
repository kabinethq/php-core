<?php

namespace Kabinet\Form;

/** A tab of a form: `Form::make([...Tab::make('Main', [...]), ...Tab::make('Summary', [...])])`. */
final class Tab
{
    /**
     * `fields`, each shown on the tab `label` (`Field::tab`).
     *
     * @param  list<Field>  $fields
     * @return list<Field>
     */
    public static function make(string $label, array $fields): array
    {
        return array_map(fn (Field $field) => $field->tab($label), $fields);
    }
}
