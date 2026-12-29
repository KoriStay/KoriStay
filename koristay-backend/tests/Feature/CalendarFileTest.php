<?php

use App\Enums\CalendarFeedError;
use App\Exceptions\CalendarUnreadableException;
use App\Support\CalendarFile;

/** @return array{0: list<array{string, string}>, 1: bool} */
function parsedNights(string ...$lines): array
{
    $calendar = CalendarFile::parse(implode("\r\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', ...$lines, 'END:VCALENDAR']), 'Asia/Makassar');

    return [array_map(fn (array $event) => [$event['start'], $event['end']], $calendar['events']), $calendar['complete']];
}

it('reads the nights that an event closes', function (array $lines, array $nights) {
    expect(parsedNights('BEGIN:VEVENT', 'UID:a', ...[...$lines, 'END:VEVENT']))->toBe([[$nights], true]);
})->with([
    'whole days' => [['DTSTART;VALUE=DATE:20261210', 'DTEND;VALUE=DATE:20261213'], ['2026-12-10', '2026-12-13']],
    'without VALUE' => [['DTSTART:20261210', 'DTEND:20261213'], ['2026-12-10', '2026-12-13']],
    'local check-in and check-out times' => [['DTSTART:20261210T140000', 'DTEND:20261213T110000'], ['2026-12-10', '2026-12-13']],
    'UTC, which is the next day in Bali' => [['DTSTART:20261209T170000Z', 'DTEND:20261212T200000Z'], ['2026-12-10', '2026-12-13']],
    'another time zone' => [['DTSTART;TZID=America/New_York:20261209T140000', 'DTEND;TZID="America/New_York":20261212T140000'], ['2026-12-10', '2026-12-13']],
    'a time zone PHP does not know' => [['DTSTART;TZID=Bali Time:20261210T140000', 'DTEND;TZID=Bali Time:20261213T110000'], ['2026-12-10', '2026-12-13']],
    'duration in days' => [['DTSTART;VALUE=DATE:20261210', 'DURATION:P3D'], ['2026-12-10', '2026-12-13']],
    'duration in weeks' => [['DTSTART;VALUE=DATE:20261210', 'DURATION:P1W'], ['2026-12-10', '2026-12-17']],
    'no end' => [['DTSTART;VALUE=DATE:20261210'], ['2026-12-10', '2026-12-11']],
    'end on the same day' => [['DTSTART;VALUE=DATE:20261210', 'DTEND;VALUE=DATE:20261210'], ['2026-12-10', '2026-12-11']],
    'two hours' => [['DTSTART:20261210T100000', 'DTEND:20261210T120000'], ['2026-12-10', '2026-12-11']],
    'lower case' => [['dtstart;value=date:20261210', 'dtend;value=date:20261213'], ['2026-12-10', '2026-12-13']],
    'folded lines' => [["DTSTART;VALUE=DA\r\n TE:20261210", "DTEND;VALUE=DATE:2026\r\n\t1213"], ['2026-12-10', '2026-12-13']],
    'details that look like dates' => [['DTSTART;VALUE=DATE:20261210', 'DTEND;VALUE=DATE:20261213', 'DESCRIPTION:DTEND:20270101', 'BEGIN:VALARM', 'UID:alarm', 'DTSTART:20270101', 'END:VALARM'], ['2026-12-10', '2026-12-13']],
]);

it('says when it had to leave something out', function (array $lines, array $nights) {
    expect(parsedNights('BEGIN:VEVENT', 'UID:a', ...[...$lines, 'END:VEVENT']))->toBe([$nights, false]);
})->with([
    'repeats' => [['DTSTART;VALUE=DATE:20261210', 'RRULE:FREQ=WEEKLY'], [['2026-12-10', '2026-12-11']]],
    'no start' => [['DTEND;VALUE=DATE:20261213'], []],
    'not a date' => [['DTSTART;VALUE=DATE:20261310'], []],
    'ends before it starts' => [['DTSTART;VALUE=DATE:20261210', 'DTEND;VALUE=DATE:20261201'], []],
    'broken duration' => [['DTSTART;VALUE=DATE:20261210', 'DURATION:three days'], []],
]);

it('ignores cancelled events and accepts a calendar without events', function () {
    expect(parsedNights('BEGIN:VEVENT', 'UID:a', 'STATUS:CANCELLED', 'DTSTART;VALUE=DATE:20261210', 'END:VEVENT'))->toBe([[], true])
        ->and(parsedNights())->toBe([[], true]);
});

it('gives every event its own uid', function () {
    $event = fn (string $day, string ...$lines) => ['BEGIN:VEVENT', ...$lines, "DTSTART;VALUE=DATE:{$day}", 'SUMMARY:Reserved', 'END:VEVENT'];
    $calendar = CalendarFile::parse(implode("\n", ['BEGIN:VCALENDAR', ...$event('20261210', 'UID:a'), ...$event('20261212', 'UID:a'), ...$event('20261214'), ...$event('20261216', 'UID:'.str_repeat('x', 300)), 'END:VCALENDAR', '']), 'UTC');

    expect(array_column($calendar['events'], 'uid'))->toBe(['a', 'a#2026-12-12/2026-12-13', '2026-12-14/2026-12-15', hash('sha256', str_repeat('x', 300))])
        ->and(array_unique(array_column($calendar['events'], 'summary')))->toBe(['Reserved']);
});

it('refuses anything that is not a whole calendar', function (string $text) {
    expect(fn () => CalendarFile::parse($text, 'UTC'))->toThrow(fn (CalendarUnreadableException $exception) => expect($exception->error)->toBe(CalendarFeedError::Invalid));
})->with([
    'empty' => [''],
    'web page' => ['<!DOCTYPE html><html><body>Log in</body></html>'],
    'cut off' => ["BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:a\r\nDTSTART;VALUE=DATE:20261210"],
    'too many events' => ["BEGIN:VCALENDAR\n".implode("\n", array_map(fn (int $i) => "BEGIN:VEVENT\nUID:{$i}\nDTSTART:20261210\nEND:VEVENT", range(1, 2001)))."\nEND:VCALENDAR"],
]);

it('reads a big calendar with broken text quickly', function () {
    $text = "\u{FEFF}BEGIN:VCALENDAR\nBEGIN:VEVENT\nUID:a\xFF\0b\nDTSTART:20261210\nDESCRIPTION;X=".str_repeat('a;b="c";', 60000).':'.str_repeat("é\x85", 300000)."\nEND:VEVENT\nEND:VCALENDAR\n\n";
    $start = microtime(true);
    expect(CalendarFile::parse($text, 'UTC')['events'])->toHaveCount(1)
        ->and(microtime(true) - $start)->toBeLessThan(2);
});
