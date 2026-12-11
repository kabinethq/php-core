<?php

namespace Kabinet\Table;

use BackedEnum;
use Kabinet\HasLabel;
use Kabinet\Options;

/** One of fixed options, shown by its label, such as an enum's cases. */
class BadgeColumn extends Column
{
    /** @var array<string|int, string>|class-string<BackedEnum&HasLabel> */
    private array|string $options = [];

    /** @param  array<string|int, string>|class-string<BackedEnum&HasLabel>  $options  value => label, or an enum */
    public function options(array|string $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function schema(): array
    {
        $schema = parent::schema();
        $schema['props']['options'] = Options::schema($this->options);

        return $schema;
    }

    public function present(mixed $value): mixed
    {
        return Options::value(parent::present($value));
    }
}
