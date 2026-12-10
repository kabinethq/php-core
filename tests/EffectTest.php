<?php

namespace Kabinet\Tests;

use Kabinet\Backend;
use Kabinet\Effect;

final class EffectTest extends TestCase
{
    public function test_a_message(): void
    {
        $this->assertSame('{"type":"message","message":"Done."}', json_encode(Effect::message('Done.')));
    }

    public function test_open_names_the_record_by_its_key(): void
    {
        $this->assertSame('{"type":"open","resource":"orders","record":"5"}', json_encode(Effect::open('orders', (object) ['id' => 5])));
    }

    public function test_an_event_without_a_payload_leaves_it_out(): void
    {
        $this->assertSame('{"type":"event","name":"refresh"}', json_encode(Effect::event('refresh')));
        $this->assertSame('{"type":"event","name":"refresh","payload":{"id":1}}', json_encode(Effect::event('refresh', ['id' => 1])));
    }

    public function test_a_modal_without_props_sends_an_object(): void
    {
        $this->assertSame('{"type":"modal","title":"Info","component":"KeyValue","props":{}}', json_encode(Effect::modal('Info', 'KeyValue')));
    }

    public function test_deleted(): void
    {
        $this->assertSame('{"type":"deleted"}', json_encode(Effect::deleted()));
    }

    public function test_a_download_name_is_a_file_name_not_a_path(): void
    {
        $this->assertSame(['type' => 'download', 'name' => '..etcpasswd'], Effect::download('../etc/"passwd\\', 'x')->jsonSerialize());
    }

    public function test_a_delivered_download_is_kept_for_its_user_and_gets_a_url(): void
    {
        $json = Effect::download('report.csv', 'a,b')->deliverTo($this->user)->jsonSerialize();

        $this->assertMatchesRegularExpression('~^/kabinet/downloads/[0-9a-f-]{36}$~D', $json['url']);
        $id = basename($json['url']);
        $this->assertSame(["downloads/7/{$id}/report.csv" => 'a,b'], $this->files->written);
    }

    public function test_a_download_is_kept_once_however_often_it_is_delivered(): void
    {
        $effect = Effect::download('report.csv', 'a,b');
        $effect->deliverTo($this->user)->deliverTo($this->user);

        $this->assertCount(1, $this->files->written);
    }

    public function test_a_delivered_download_url_is_under_the_apps_prefix(): void
    {
        Backend::mount('/admin/api/');
        try {
            $this->assertStringStartsWith('/admin/api/downloads/', Effect::download('a.txt', 'x')->deliverTo($this->user)->jsonSerialize()['url']);
        } finally {
            Backend::mount('/kabinet');
        }
    }

    public function test_a_url_opens_here_or_in_a_new_tab(): void
    {
        $this->assertSame('{"type":"url","url":"/previews/7"}', json_encode(Effect::url('/previews/7'), JSON_UNESCAPED_SLASHES));
        $this->assertSame('{"type":"url","url":"https://example.test/a","new_tab":true}', json_encode(Effect::url('https://example.test/a', newTab: true), JSON_UNESCAPED_SLASHES));
    }

    public function test_a_url_is_http_or_same_site(): void
    {
        foreach (['javascript:alert(1)', '//evil.test/a', 'data:text/html,x', 'previews/7'] as $url) {
            try {
                Effect::url($url);
                $this->fail("{$url} was taken");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
