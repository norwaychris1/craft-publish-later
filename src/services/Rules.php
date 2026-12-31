<?php

namespace urgesta\publishlater\services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** The plain rules: which times are allowed, which states exist. No Craft in here, so it is easy to test. */
class Rules
{
    public const PENDING = 'pending';
    public const DONE = 'done';
    public const SKIPPED = 'skipped';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    public const STATUSES = [self::PENDING, self::DONE, self::SKIPPED, self::FAILED, self::CANCELLED];

    /** Shortest wait from now, so a click cannot schedule "right now" by accident. */
    public const MIN_LEAD_SECONDS = 60;
    /** Longest wait: five years. */
    public const MAX_LEAD_DAYS = 1826;

    /**
     * Reads a date and time that carries its own offset (the browser sends UTC with a Z) and returns it in UTC.
     * A value with no offset is refused, because it would silently mean the server's time zone.
     */
    public static function parseRunAt(string $value, DateTimeImmutable $now): DateTimeImmutable
    {
        $value = trim($value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value)) {
            throw new InvalidArgumentException('Give the date and time with its time zone, for example 2027-01-05T09:30:00Z.');
        }
        try {
            $at = (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
        } catch (\Exception) {
            throw new InvalidArgumentException('That is not a date and time.');
        }
        $now = $now->setTimezone(new DateTimeZone('UTC'));
        if ($at->getTimestamp() < $now->getTimestamp() + self::MIN_LEAD_SECONDS) {
            throw new InvalidArgumentException('Pick a time at least a minute from now.');
        }
        if ($at->getTimestamp() > $now->getTimestamp() + self::MAX_LEAD_DAYS * 86400) {
            throw new InvalidArgumentException('Pick a time within five years.');
        }
        return $at->setTime((int)$at->format('H'), (int)$at->format('i'), 0);
    }

    /** True when a queued job should act: the row is still waiting, for the same time the job was made for, and that time has come. */
    public static function shouldRun(string $status, int $rowRunAt, int $jobRunAt, int $now): bool
    {
        return $status === self::PENDING && $rowRunAt === $jobRunAt && $now >= $rowRunAt;
    }

    /** Seconds the queue should wait before the job: never negative. */
    public static function delaySeconds(int $runAt, int $now): int
    {
        return max(0, $runAt - $now);
    }

    public static function label(string $status): string
    {
        return match ($status) {
            self::PENDING => 'Scheduled',
            self::DONE => 'Applied',
            self::SKIPPED => 'Skipped',
            self::FAILED => 'Failed',
            self::CANCELLED => 'Cancelled',
            default => $status,
        };
    }

    /** Cuts a message to what the table column holds, without splitting a character. */
    public static function shortMessage(string $message, int $max = 400): string
    {
        $message = trim(preg_replace('/\s+/u', ' ', $message) ?? '');
        return mb_strlen($message) > $max ? mb_substr($message, 0, $max - 1) . '…' : $message;
    }
}
