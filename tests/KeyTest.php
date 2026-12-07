<?php

namespace Kabinet\Tests;

use Kabinet\Key;

final class KeyTest extends TestCase
{
    public function test_a_uuid_is_version_4(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', Key::uuid());
    }

    public function test_uuids_differ(): void
    {
        $this->assertNotSame(Key::uuid(), Key::uuid());
    }

    public function test_is_uuid_takes_either_case(): void
    {
        $this->assertTrue(Key::isUuid('0f8fad5b-d9cb-469f-a165-70867728950e'));
        $this->assertTrue(Key::isUuid('0F8FAD5B-D9CB-469F-A165-70867728950E'));
    }

    public function test_is_uuid_refuses_anything_else(): void
    {
        foreach (['', '1', '0f8fad5b-d9cb-469f-a165-70867728950', "0f8fad5b-d9cb-469f-a165-70867728950e\n", '../0f8fad5b-d9cb-469f-a165-70867728950e'] as $value) {
            $this->assertFalse(Key::isUuid($value), json_encode($value));
        }
    }

    public function test_a_records_key_is_the_adapters_text(): void
    {
        $this->assertSame('42', Key::of((object) ['id' => 42]));
    }
}
