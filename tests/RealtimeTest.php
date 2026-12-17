<?php

namespace Kabinet\Tests;

use Kabinet\Realtime;
use PHPUnit\Framework\TestCase;

final class RealtimeTest extends TestCase
{
    public function test_pusher_channel_is_private(): void
    {
        $this->assertSame('private-kabinet.users.7', Realtime::pusherChannel('7'));
    }

    public function test_centrifugo_channel_is_user_limited(): void
    {
        $this->assertSame('kabinet.users#7', Realtime::centrifugoChannel('7'));
    }

    public function test_centrifugo_url_is_its_websocket_endpoint(): void
    {
        $this->assertSame('ws://localhost:8000/connection/websocket', Realtime::centrifugoUrl('http://localhost:8000/'));
        $this->assertSame('wss://rt.example.com/connection/websocket', Realtime::centrifugoUrl('https://rt.example.com'));
    }

    public function test_a_centrifugo_token_is_an_hs256_jwt_for_the_user(): void
    {
        [$header, $claims, $signature] = explode('.', Realtime::centrifugoToken('7', 'secret'));

        $this->assertSame(['typ' => 'JWT', 'alg' => 'HS256'], self::decode($header));
        $this->assertSame('7', self::decode($claims)['sub']);
        $this->assertSame(hash_hmac('sha256', "{$header}.{$claims}", 'secret', true), base64_decode(strtr($signature, '-_', '+/')));
    }

    public function test_a_centrifugo_token_lives_ten_minutes(): void
    {
        $before = time();
        $exp = self::decode(explode('.', Realtime::centrifugoToken('7', 'secret'))[1])['exp'];

        $this->assertGreaterThanOrEqual($before + 600, $exp);
        $this->assertLessThanOrEqual(time() + 600, $exp);
    }

    public function test_a_centrifugo_token_is_url_safe(): void
    {
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', Realtime::centrifugoToken('7', 'secret'));
    }

    public function test_a_subscription_token_names_its_channel(): void
    {
        $claims = self::decode(explode('.', Realtime::centrifugoSubscriptionToken('7', 'orders', 'secret'))[1]);

        $this->assertSame('7', $claims['sub']);
        $this->assertSame('orders', $claims['channel']);
    }

    private static function decode(string $part): array
    {
        return json_decode(base64_decode(strtr($part, '-_', '+/')), true);
    }
}
