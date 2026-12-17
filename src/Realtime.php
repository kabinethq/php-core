<?php

namespace Kabinet;

/**
 * What the protocol fixes about realtime, whatever sends the push: the user's own channel as each
 * transport names it, the event, and Centrifugo's tokens. Channels are `kabinet.users.{id}`;
 * a transport adds only what it requires (Pusher `private-`, Centrifugo `#` before a user's id).
 */
final class Realtime
{
    public const EVENT = 'notification.created';

    /** A Centrifugo token's life; the browser asks for a new one when it runs out. Short: it can't be revoked at logout. */
    private const TOKEN_TTL = 600;

    /** The private channel only the user may join: the backend's channel auth checks it. */
    public static function pusherChannel(string $userId): string
    {
        return "private-kabinet.users.{$userId}";
    }

    /** User-limited: Centrifugo itself lets only the connection whose `sub` is `userId` subscribe. */
    public static function centrifugoChannel(string $userId): string
    {
        return "kabinet.users#{$userId}";
    }

    /**
     * The WebSocket endpoint of the Centrifugo whose HTTP API is at `apiUrl` (`http://host:8000`).
     *
     * ponytail: the browser connects where the backend publishes; give it its own URL when Centrifugo
     * sits behind a proxy.
     */
    public static function centrifugoUrl(string $apiUrl): string
    {
        return preg_replace('/^http/', 'ws', rtrim($apiUrl, '/')).'/connection/websocket';
    }

    /**
     * The connection token: an HS256 JWT, `sub` the user's key, signed with Centrifugo's
     * `client.token.hmac_secret_key`. No channels: the user's own is user-limited.
     */
    public static function centrifugoToken(string $userId, string $secret): string
    {
        return self::jwt(['sub' => $userId], $secret);
    }

    /**
     * The token to join `channel`, any but the user's own: the app has already allowed it. Signed with the
     * same secret (Centrifugo's default when no `client.subscription_token` key is set).
     */
    public static function centrifugoSubscriptionToken(string $userId, string $channel, string $secret): string
    {
        return self::jwt(['sub' => $userId, 'channel' => $channel], $secret);
    }

    private static function jwt(array $claims, string $secret): string
    {
        $claims['exp'] = time() + self::TOKEN_TTL;
        $signed = self::base64url(json_encode(['typ' => 'JWT', 'alg' => 'HS256'])).'.'.self::base64url(json_encode($claims));

        return $signed.'.'.self::base64url(hash_hmac('sha256', $signed, $secret, true));
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
