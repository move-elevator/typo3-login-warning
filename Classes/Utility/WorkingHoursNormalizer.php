<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_login_warning" TYPO3 CMS extension.
 *
 * (c) 2025-2026 Konrad Michalik <km@move-elevator.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace MoveElevator\Typo3LoginWarning\Utility;

use Psr\Log\LoggerInterface;

use function count;
use function is_array;
use function is_string;
use function sprintf;

/**
 * WorkingHoursNormalizer.
 *
 * Working hours are compared as strings, so every time must be in the zero padded H:i format.
 *
 * @author Konrad Michalik <km@move-elevator.de>
 * @license GPL-2.0-or-later
 */
final class WorkingHoursNormalizer
{
    /**
     * A day with an invalid time is dropped, which makes every login on that day count as outside working hours.
     *
     * @param array<string, mixed> $workingHours
     *
     * @return array<string, array<int, string>|array<int, array<int, string>>>
     */
    public static function normalize(array $workingHours, ?LoggerInterface $logger = null): array
    {
        $normalized = [];

        foreach ($workingHours as $day => $hours) {
            $hasMultipleRanges = is_array($hours) && is_array($hours[0] ?? null);
            $ranges = self::normalizeRanges($hasMultipleRanges ? $hours : [$hours]);

            if (null === $ranges) {
                $logger?->warning('Working hours of "{day}" contain an invalid time range and are ignored', ['day' => $day]);
                continue;
            }

            $normalized[$day] = $hasMultipleRanges ? $ranges : $ranges[0];
        }

        return $normalized;
    }

    /**
     * @param array<int, mixed> $ranges
     *
     * @return array<int, array<int, string>>|null
     */
    private static function normalizeRanges(array $ranges): ?array
    {
        $normalized = [];

        foreach ($ranges as $range) {
            if (!is_array($range) || 2 !== count($range)) {
                return null;
            }

            $start = self::normalizeTime($range[0]);
            $end = self::normalizeTime($range[1]);
            if (null === $start || null === $end) {
                return null;
            }

            $normalized[] = [$start, $end];
        }

        return $normalized;
    }

    private static function normalizeTime(mixed $time): ?string
    {
        if (!is_string($time) || 1 !== preg_match('/^(\d{1,2}):(\d{2})$/', trim($time), $matches)) {
            return null;
        }

        if ((int) $matches[1] > 23 || (int) $matches[2] > 59) {
            return null;
        }

        return sprintf('%02d:%s', (int) $matches[1], $matches[2]);
    }
}
