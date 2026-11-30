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

namespace MoveElevator\Typo3LoginWarning\Security;

use MoveElevator\Typo3LoginWarning\Domain\Repository\LastLoginRepository;
use Psr\Log\{LoggerAwareInterface, LoggerAwareTrait};
use Throwable;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\Event\AfterUserLoggedInEvent;

/**
 * LastLoginTracker.
 *
 * Runs after the LoginNotification listener, so detectors still see the
 * previous login when they are evaluated.
 *
 * @author Konrad Michalik <km@move-elevator.de>
 * @license GPL-2.0-or-later
 */
final class LastLoginTracker implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(private readonly LastLoginRepository $lastLoginRepository) {}

    public function __invoke(AfterUserLoggedInEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof BackendUserAuthentication) {
            return;
        }

        $userId = (int) ($user->user['uid'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        try {
            $this->lastLoginRepository->registerLogin($userId);
        } catch (Throwable $exception) {
            // Tracking must never break the backend login itself.
            $this->logger?->error('Last login could not be tracked', [
                'userId' => $userId,
                'exception' => $exception,
            ]);
        }
    }
}
