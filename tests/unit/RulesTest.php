<?php

namespace urgesta\publishlater\tests\unit;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use urgesta\publishlater\services\Rules;

class RulesTest extends TestCase
{
    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-25 12:00:00', new DateTimeZone('UTC'));
    }

    public function testAZuluTimeIsReadAsUtc(): void
    {
        $at = Rules::parseRunAt('2027-01-05T09:30:00Z', $this->now());
        $this->assertSame('2027-01-05 09:30:00', $at->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $at->getTimezone()->getName());
    }

    public function testAnOffsetIsConvertedToUtc(): void
    {
        $at = Rules::parseRunAt('2027-01-05T10:30:00+01:00', $this->now());
        $this->assertSame('2027-01-05 09:30:00', $at->format('Y-m-d H:i:s'));
        $at = Rules::parseRunAt('2027-01-05T04:30:00-0500', $this->now());
        $this->assertSame('2027-01-05 09:30:00', $at->format('Y-m-d H:i:s'));
    }

    public function testBrowserMillisecondsAreAccepted(): void
    {
        $at = Rules::parseRunAt('2027-01-05T09:30:00.000Z', $this->now());
        $this->assertSame('09:30:00', $at->format('H:i:s'));
    }

    public function testSecondsAreDroppedSoTheTimeIsToTheMinute(): void
    {
        $at = Rules::parseRunAt('2027-01-05T09:30:45Z', $this->now());
        $this->assertSame('09:30:00', $at->format('H:i:s'));
    }

    #[DataProvider('badValues')]
    public function testBadValuesAreRefused(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        Rules::parseRunAt($value, $this->now());
    }

    public static function badValues(): array
    {
        return [
            'no zone' => ['2027-01-05T09:30:00'],
            'words' => ['next tuesday'],
            'empty' => [''],
            'date only' => ['2027-01-05'],
            'month 13' => ['2027-13-05T09:30:00Z'],
            'sql injection' => ["2027-01-05T09:30:00Z'; DROP TABLE x;--"],
            'in the past' => ['2026-12-01T09:30:00Z'],
            'half a minute away' => ['2026-12-25T12:00:30Z'],
            'six years away' => ['2032-12-25T12:00:00Z'],
        ];
    }

    public function testJustOverAMinuteAwayIsAllowed(): void
    {
        $at = Rules::parseRunAt('2026-12-25T12:01:30Z', $this->now());
        $this->assertSame('12:01:00', $at->format('H:i:s'));
    }

    public function testAJobActsOnlyForAWaitingRowAtItsOwnTimeOnceDue(): void
    {
        $t = 1800000000;
        $this->assertTrue(Rules::shouldRun('pending', $t, $t, $t));
        $this->assertTrue(Rules::shouldRun('pending', $t, $t, $t + 500));
        $this->assertFalse(Rules::shouldRun('pending', $t, $t, $t - 1), 'not yet due');
        $this->assertFalse(Rules::shouldRun('pending', $t + 3600, $t, $t + 7200), 'the row was moved to a new time');
        foreach (['done', 'skipped', 'failed', 'cancelled'] as $s) {
            $this->assertFalse(Rules::shouldRun($s, $t, $t, $t + 10), $s);
        }
    }

    public function testDelayIsNeverNegative(): void
    {
        $this->assertSame(0, Rules::delaySeconds(100, 500));
        $this->assertSame(400, Rules::delaySeconds(500, 100));
    }

    public function testEveryStatusHasALabel(): void
    {
        foreach (Rules::STATUSES as $s) {
            $this->assertNotSame($s, Rules::label($s));
        }
    }

    public function testMessagesAreCutToTheColumn(): void
    {
        $this->assertSame('a b c', Rules::shortMessage("  a\n b\t c "));
        $long = Rules::shortMessage(str_repeat('å', 1000));
        $this->assertSame(400, mb_strlen($long));
        $this->assertStringEndsWith('…', $long);
    }
}
