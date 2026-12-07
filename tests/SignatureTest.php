<?php

namespace Kabinet\Tests;

use Kabinet\Backend;
use Kabinet\Version;
use LogicException;

final class SignatureTest extends TestCase
{
    public function test_signing_without_a_key_fails(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No secret key');

        Backend::signature('data');
    }

    public function test_a_signature_is_the_keyed_sha256_in_hex(): void
    {
        Backend::sign('secret');

        $this->assertSame(hash_hmac('sha256', 'data', 'secret'), Backend::signature('data'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', Backend::signature('data'));
    }

    public function test_another_key_signs_differently(): void
    {
        Backend::sign('one');
        $one = Backend::signature('data');
        Backend::sign('two');

        $this->assertNotSame($one, Backend::signature('data'));
    }

    public function test_a_version_needs_a_key(): void
    {
        $this->expectException(LogicException::class);

        Version::of((object) ['id' => 1]);
    }

    public function test_a_version_ignores_the_order_of_columns(): void
    {
        Backend::sign('secret');

        $this->assertSame(Version::of((object) ['id' => 1, 'name' => 'Desk']), Version::of((object) ['name' => 'Desk', 'id' => 1]));
    }

    public function test_a_version_changes_with_a_value(): void
    {
        Backend::sign('secret');

        $this->assertNotSame(Version::of((object) ['id' => 1, 'name' => 'Desk']), Version::of((object) ['id' => 1, 'name' => 'Chair']));
    }

    public function test_a_version_tells_types_apart(): void
    {
        Backend::sign('secret');

        $this->assertNotSame(Version::of((object) ['id' => 1, 'qty' => 1]), Version::of((object) ['id' => 1, 'qty' => '1']));
    }

    public function test_a_version_changes_with_the_key(): void
    {
        $record = (object) ['id' => 1, 'name' => 'Desk'];
        Backend::sign('one');
        $one = Version::of($record);
        Backend::sign('two');

        $this->assertNotSame($one, Version::of($record));
    }
}
