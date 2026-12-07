<?php

namespace Kabinet\Ports;

/** The user's notifications, as far as the core needs them: where the browser listens for their push. */
interface Notifications
{
    /** The bootstrap's `notifications.realtime`: a Pusher-protocol channel, or null when the browser only polls. */
    public function realtime(object $user): ?array;
}
