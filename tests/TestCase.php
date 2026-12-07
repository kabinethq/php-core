<?php

namespace Kabinet\Tests;

use Kabinet\Backend;
use Kabinet\Ports\Events;
use Kabinet\Ports\Notifications;
use Kabinet\Ports\Queue;
use Kabinet\Ports\Relations;
use Kabinet\Tests\Fakes\FakeAccess;
use Kabinet\Tests\Fakes\FakeFiles;
use Kabinet\Tests\Fakes\FakeQueries;
use Kabinet\Tests\Fakes\FakeRecords;

/** For code that reaches the ports: each test gets fresh fakes, as an adapter sets them at boot. */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected FakeRecords $records;

    protected FakeQueries $queries;

    protected FakeFiles $files;

    protected object $user;

    protected function setUp(): void
    {
        $this->records = new FakeRecords;
        $this->queries = new FakeQueries;
        $this->files = new FakeFiles;
        $this->user = (object) ['id' => 7];
        // Ports no test here reaches are stubs: a call to one returns an empty default.
        Backend::use(
            $this->records,
            $this->queries,
            $this->createStub(Relations::class),
            new FakeAccess,
            $this->files,
            $this->createStub(Queue::class),
            $this->createStub(Events::class),
            $this->createStub(Notifications::class),
        );
    }

    protected function tearDown(): void
    {
        // The key is process-wide: one test's must not sign another's.
        Backend::sign('');
    }
}
