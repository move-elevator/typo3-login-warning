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

namespace MoveElevator\Typo3LoginWarning\Domain\Repository;

use DateTime;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * LastLoginRepository.
 *
 * Keeps its own record of the last completed backend login per user, because
 * be_users.lastlogin is overwritten as soon as the password step succeeded,
 * which is before the multi-factor step finishes the login.
 *
 * @author Konrad Michalik <km@move-elevator.de>
 * @license GPL-2.0-or-later
 */
class LastLoginRepository
{
    private const TABLE_NAME = 'tx_typo3loginwarning_lastlogin';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly Context $context = new Context(),
    ) {}

    /**
     * @throws Exception
     */
    public function findLastLogin(int $userId): ?DateTime
    {
        $timestamp = $this->connectionPool
            ->getConnectionForTable(self::TABLE_NAME)
            ->select(['tstamp'], self::TABLE_NAME, ['user_uid' => $userId])
            ->fetchOne();

        if (false === $timestamp) {
            return null;
        }

        return (new DateTime())->setTimestamp((int) $timestamp);
    }

    /**
     * Updates first and inserts only when no row was touched, so concurrent
     * logins of the same user cannot fail on the unique user_uid constraint.
     *
     * @throws Exception
     */
    public function registerLogin(int $userId): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $now = $this->context->getAspect('date')->getDateTime()->getTimestamp();

        $affectedRows = $connection->update(
            self::TABLE_NAME,
            ['tstamp' => $now],
            ['user_uid' => $userId],
        );

        if ($affectedRows > 0) {
            return;
        }

        try {
            $connection->insert(self::TABLE_NAME, [
                'user_uid' => $userId,
                'tstamp' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent login registered the user in the meantime.
        }
    }
}
