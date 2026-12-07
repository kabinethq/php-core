<?php

namespace Kabinet;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use LogicException;

/**
 * The protocol's dates: a day (`Day`, `2026-12-07`) and a moment (`Moment`, ISO 8601 in UTC with `Z`).
 *
 * The database side is the app's time zone (PHP's default, which Laravel sets from `app.timezone`): a value
 * without a zone is read in it, and a moment is written as its wall time there, as Eloquent and Doctrine do.
 */
final class Dates
{
    private const DAY = '/^\d{4}-\d{2}-\d{2}$/';

    private const MOMENT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z$/';

    /** A record's value as a day; what doesn't read as a date stays as it is. */
    public static function day(mixed $value): mixed
    {
        // Midnight of a `date` cast serialized in UTC is the day before east of Greenwich: back to the app's zone.
        return self::read($value)?->setTimezone(self::local())->format('Y-m-d') ?? $value;
    }

    /** A record's value as a moment; what doesn't read as a date stays as it is. */
    public static function moment(mixed $value): mixed
    {
        return self::read($value)?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') ?? $value;
    }

    /** An IANA zone's name, checked (an old alias too, such as `Europe/Kiev`): a moment shown or entered in it (`timezone`); the wire stays in UTC. */
    public static function zone(string $name): string
    {
        // Any name PHP knows, the old aliases too (`Europe/Kiev`): `listIdentifiers` holds only the current ones.
        // An offset or an abbreviation (`+02:00`, `EET`) has no location: the client wants a zone's name.
        try {
            $known = (new DateTimeZone($name))->getLocation() !== false;
        } catch (Exception) {
            $known = false;
        }
        $known || throw new LogicException("Time zone `{$name}`: expected an IANA name, such as `Europe/Kyiv` or `UTC`.");

        return $name;
    }

    public static function isDay(mixed $value): bool
    {
        return is_string($value) && preg_match(self::DAY, $value) === 1
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4));
    }

    public static function isMoment(mixed $value): bool
    {
        if (! is_string($value) || preg_match(self::MOMENT, $value) !== 1 || ! self::isDay(substr($value, 0, 10))) {
            return false;
        }
        [$hour, $minute, $second] = array_map('intval', explode(':', substr($value, 11, 8)));

        return $hour < 24 && $minute < 60 && $second < 60;
    }

    /** A moment as the database stores it: its wall time in the app's zone. */
    public static function stored(string $moment): string
    {
        return (new DateTimeImmutable($moment))->setTimezone(self::local())->format('Y-m-d H:i:s');
    }

    /** A spreadsheet cell or a person's text as a date, in the app's zone when it names none; null when it isn't one. */
    public static function read(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($value, self::local());
        } catch (Exception) {
            return null;
        }
    }

    private static function local(): DateTimeZone
    {
        return new DateTimeZone(date_default_timezone_get());
    }
}
