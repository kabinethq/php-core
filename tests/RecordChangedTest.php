<?php

namespace Kabinet\Tests;

use Closure;
use Kabinet\Backend;
use Kabinet\Form\Form;
use Kabinet\Form\Password;
use Kabinet\Form\TextInput;
use Kabinet\Ports\Events;
use Kabinet\Ports\Notifications;
use Kabinet\Ports\Queue;
use Kabinet\Ports\Relations;
use Kabinet\RecordChanged;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Tests\Fakes\FakeAccess;
use Throwable;

final class RecordChangedTest extends TestCase
{
    public function test_a_password_only_update_is_a_change_without_the_password(): void
    {
        $events = new class implements Events
        {
            /** @var list<RecordChanged> */
            public array $dispatched = [];

            public function listen(Closure $listener): void {}

            public function dispatch(RecordChanged $change): void
            {
                $this->dispatched[] = $change;
            }

            public function report(Throwable $failure): void {}
        };
        Backend::use($this->records, $this->queries, $this->createStub(Relations::class), new FakeAccess, $this->files,
            $this->createStub(Queue::class), $events, $this->createStub(Notifications::class));

        (new Admins)->update($this->user, (object) ['id' => 1, 'name' => 'Ann', 'password' => 'old-hash'], ['password' => 'new secret']);

        $this->assertCount(1, $events->dispatched);
        $this->assertSame(['name' => 'Ann', 'password' => null], $events->dispatched[0]->before);
        $this->assertSame(['name' => 'Ann', 'password' => Password::CHANGED], $events->dispatched[0]->after);
    }
}

final class Admins extends Resource
{
    public const MODEL = 'Admin';

    public const NAME = 'admins';

    public const LABEL = 'Admins';

    public function form(): Form
    {
        return Form::make([TextInput::make('name'), Password::make('password')]);
    }

    public function table(): Table
    {
        return Table::make();
    }
}
