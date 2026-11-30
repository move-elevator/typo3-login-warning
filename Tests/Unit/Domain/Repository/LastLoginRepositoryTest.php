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

namespace MoveElevator\Typo3LoginWarning\Tests\Unit\Domain\Repository;

use DateTime;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Result;
use KonradMichalik\Ttt\Attribute\FreezeTime;
use MoveElevator\Typo3LoginWarning\Domain\Repository\LastLoginRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Database\{Connection, ConnectionPool};

use function is_int;

/**
 * LastLoginRepositoryTest.
 *
 * @author Konrad Michalik <km@move-elevator.de>
 * @license GPL-2.0-or-later
 */
#[FreezeTime('now')]
final class LastLoginRepositoryTest extends TestCase
{
    private Connection&MockObject $connection;
    private LastLoginRepository $subject;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(Connection::class);

        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool
            ->method('getConnectionForTable')
            ->with('tx_typo3loginwarning_lastlogin')
            ->willReturn($this->connection);

        $this->subject = new LastLoginRepository($connectionPool);
    }

    public function testFindLastLoginReturnsDateTimeForKnownUser(): void
    {
        $result = $this->createMock(Result::class);
        $result->method('fetchOne')->willReturn('1700000000');
        $this->connection->expects(self::once())
            ->method('select')
            ->with(['tstamp'], 'tx_typo3loginwarning_lastlogin', ['user_uid' => 5])
            ->willReturn($result);

        $lastLogin = $this->subject->findLastLogin(5);

        self::assertInstanceOf(DateTime::class, $lastLogin);
        self::assertSame(1700000000, $lastLogin->getTimestamp());
    }

    public function testFindLastLoginReturnsNullForUnknownUser(): void
    {
        $result = $this->createMock(Result::class);
        $result->method('fetchOne')->willReturn(false);
        $this->connection->method('select')->willReturn($result);

        self::assertNull($this->subject->findLastLogin(5));
    }

    public function testRegisterLoginUpdatesExistingRow(): void
    {
        $this->connection->expects(self::once())
            ->method('update')
            ->with(
                'tx_typo3loginwarning_lastlogin',
                self::callback(static fn (array $data): bool => is_int($data['tstamp']) && $data['tstamp'] > 0),
                ['user_uid' => 5],
            )
            ->willReturn(1);
        $this->connection->expects(self::never())->method('insert');

        $this->subject->registerLogin(5);
    }

    public function testRegisterLoginInsertsWhenNoRowExists(): void
    {
        $this->connection->method('update')->willReturn(0);
        $this->connection->expects(self::once())
            ->method('insert')
            ->with(
                'tx_typo3loginwarning_lastlogin',
                self::callback(static fn (array $data): bool => 5 === $data['user_uid']
                    && is_int($data['tstamp'])
                    && $data['tstamp'] > 0),
            )
            ->willReturn(1);

        $this->subject->registerLogin(5);
    }

    public function testRegisterLoginIgnoresConcurrentInsert(): void
    {
        $this->connection->method('update')->willReturn(0);
        $this->connection->method('insert')
            ->willThrowException($this->createMock(UniqueConstraintViolationException::class));

        $this->subject->registerLogin(5);
        $this->addToAssertionCount(1);
    }
}
