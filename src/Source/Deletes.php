<?php

namespace Kabinet\Source;

interface Deletes
{
    public function delete(object $record, object $user): void;
}
