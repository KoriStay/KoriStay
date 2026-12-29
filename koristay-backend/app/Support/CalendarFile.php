<?php

namespace App\Support;

use App\Enums\CalendarFeedError;
use App\Enums\OccupancyKind;
use App\Exceptions\CalendarUnreadableException;
use App\Models\UnitOccupancy;
use Carbon\CarbonImmutable;
use DateInterval;
use Throwable;

/** The part of iCalendar (RFC 5545) that booking sites use to share closed nights. */
final class CalendarFile
{
    private const MAX_EVENTS = 2000;

    /**
     * The nights of every event. end is exclusive. Complete is false when an entry was left out or repeats.
     *
     * @return array{events: list<array{uid: string, start: string, end: string, summary: string}>, complete: bool}
     *
     * @throws CalendarUnreadableException
     */
    public static function parse(string $text, string $timezone): array
    {
        $text = trim(str_replace("\0", '', mb_scrub($text, 'UTF-8')), "\u{FEFF} \t\r\n");
        // A line that starts with a space continues the line before it.
        $lines = array_map(rtrim(...), preg_split('/\r\n|\n|\r/', preg_replace('/(?:\r\n|\n|\r)[ \t]/', '', $text)));
        // Without its last line the file was cut off, and missing events would open nights that are taken.
        if (strcasecmp($lines[0], 'BEGIN:VCALENDAR') !== 0 || strcasecmp(end($lines), 'END:VCALENDAR') !== 0) {
            throw new CalendarUnreadableException(CalendarFeedError::Invalid);
        }

        $events = [];
        $complete = true;
        $open = [];
        $event = [];
        foreach ($lines as $line) {
            if (! preg_match('/^([A-Z0-9-]+)((?:;(?:"[^"]*"|[^:;"]++)*+)*+):(.*)$/i', $line, $match)) {
                continue;
            }
            [, $name, $parameters, $value] = $match;
            $name = strtoupper($name);
            if ($name === 'BEGIN') {
                $open[] = strtoupper($value);
                $event = end($open) === 'VEVENT' ? [] : $event;
            } elseif ($name === 'END') {
                if (array_pop($open) === 'VEVENT' && strcasecmp($event['STATUS'][1] ?? '', 'CANCELLED') !== 0) {
                    $nights = self::nights($event, $timezone);
                    // Only the first of a repeating event is used.
                    $complete = $complete && $nights !== null && ! isset($event['RRULE']) && ! isset($event['RDATE']);
                    if ($nights !== null) {
                        $uid = trim($event['UID'][1] ?? '') ?: implode('/', $nights);
                        // One changed day of a repeating event has the same uid.
                        $uid = isset($events[$uid]) ? $uid.'#'.implode('/', $nights) : $uid;
                        $events[$uid] = [...$nights, 'uid' => mb_strlen($uid) > 255 ? hash('sha256', $uid) : $uid, 'summary' => $event['SUMMARY'][1] ?? ''];
                    }
                }
            } elseif (end($open) === 'VEVENT') {
                $event[$name] = [$parameters, $value];
            }
        }
        if (count($events) > self::MAX_EVENTS) {
            throw new CalendarUnreadableException(CalendarFeedError::Invalid);
        }

        return ['events' => array_values($events), 'complete' => $complete];
    }

    /**
     * Never says who stays or which booking it is, because other sites show this text.
     *
     * @param  iterable<UnitOccupancy>  $ranges
     */
    public static function render(iterable $ranges): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//KoriStay//Calendar//EN', 'CALSCALE:GREGORIAN'];
        foreach ($ranges as $range) {
            array_push($lines,
                'BEGIN:VEVENT',
                'UID:'.$range->ulid.'@koristay.com',
                'DTSTAMP:'.$range->updated_at->utc()->format('Ymd\THis\Z'),
                'DTSTART;VALUE=DATE:'.$range->starts_on->format('Ymd'),
                'DTEND;VALUE=DATE:'.$range->ends_on->format('Ymd'),
                'SUMMARY:'.($range->kind === OccupancyKind::Booking ? 'KoriStay (Reserved)' : 'KoriStay (Not available)'),
                'END:VEVENT');
        }

        return implode("\r\n", [...$lines, 'END:VCALENDAR', '']);
    }

    /**
     * @param  array<string, array{string, string}>  $event
     * @return array{start: string, end: string}|null
     */
    private static function nights(array $event, string $timezone): ?array
    {
        $start = isset($event['DTSTART']) ? self::moment($event['DTSTART'], $timezone) : null;
        try {
            $end = match (true) {
                $start === null => null,
                isset($event['DTEND']) => self::moment($event['DTEND'], $timezone),
                isset($event['DURATION']) => $start->add(new DateInterval($event['DURATION'][1])),
                default => $start,
            };
        } catch (Throwable) {
            return null;
        }
        if ($end === null || $end < $start) {
            return null;
        }
        // Something within one day still closes that night.
        $end = max($end->toDateString(), $start->addDay()->toDateString());

        return ['start' => $start->toDateString(), 'end' => $end];
    }

    /**
     * The local date and time at the property.
     *
     * @param  array{string, string}  $property
     */
    private static function moment(array $property, string $timezone): ?CarbonImmutable
    {
        [$parameters, $value] = $property;
        if (! preg_match('/^(20\d\d)(\d\d)(\d\d)(?:T([01]\d|2[0-3])([0-5]\d)[0-5]\d(Z?))?$/', trim($value), $match) || ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return null;
        }
        // A named zone that PHP does not know is read as the time on the wall.
        preg_match('/;TZID="?([^;"]+)/i', $parameters, $zone);
        $from = match (true) {
            ($match[6] ?? '') === 'Z' => 'UTC',
            isset($zone[1], $match[4]) && in_array($zone[1], timezone_identifiers_list(), true) => $zone[1],
            default => $timezone,
        };

        return CarbonImmutable::create((int) $match[1], (int) $match[2], (int) $match[3], (int) ($match[4] ?? 0), (int) ($match[5] ?? 0), 0, $from)->setTimezone($timezone);
    }
}
