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

namespace MoveElevator\Typo3LoginWarning\Detector;

use DateTime;
use Doctrine\DBAL\Exception;
use MoveElevator\Typo3LoginWarning\Domain\Repository\LastLoginRepository;
use Psr\Http\Message\ServerRequestInterface;

/**
 * LongTimeNoSeeDetector.
 *
 * @author Konrad Michalik <km@move-elevator.de>
 * @license GPL-2.0-or-later
 */
class LongTimeNoSeeDetector extends AbstractDetector
{
    private const DEFAULT_THRESHOLD_DAYS = 365;

    public function __construct(
        private readonly LastLoginRepository $lastLoginRepository,
    ) {}

    /**
     * @param array<string, mixed> $userArray
     * @param array<string, mixed> $configuration
     *
     * @throws Exception
     */
    public function detect(array $userArray, array $configuration = [], ?ServerRequestInterface $request = null): bool
    {
        $lastLogin = $this->lastLoginRepository->findLastLogin((int) ($userArray['uid'] ?? 0));

        if (!$lastLogin instanceof DateTime) {
            return false;
        }

        $currentDate = new DateTime();

        $days = $lastLogin->diff($currentDate)->days;
        $thresholdDays = (int) ($configuration['thresholdDays'] ?? self::DEFAULT_THRESHOLD_DAYS);

        if ($days <= $thresholdDays) {
            return false;
        }

        $this->additionalData = [
            'daysSinceLastLogin' => $days,
        ];

        return true;
    }
}
