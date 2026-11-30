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

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Result;
use KonradMichalik\Ttt\Attribute\FreezeTime;
use MoveElevator\Typo3LoginWarning\Domain\Repository\IpLogRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Database\{Connection, ConnectionPool};
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

use function is_int;

/**
 * IpLogRepositoryTest.
 *
 * @author Konrad Michalik <km@move-elevator.de>
 * @license GPL-2.0-or-later
 */
#[FreezeTime('now')]
final class IpLogRepositoryTest extends TestCase
{
    private Connection&MockObject $connection;
    private QueryBuilder&MockObject $queryBuilder;
    private ExpressionBuilder&MockObject $expressionBuilder;
    private IpLogRepository $subject;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(Connection::class);
        $this->queryBuilder = $this->createMock(QueryBuilder::class);
        $this->expressionBuilder = $this->createMock(ExpressionBuilder::class);

        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool
            ->method('getConnectionForTable')
            ->with('tx_typo3loginwarning_iplog')
            ->willReturn($this->connection);
        $connectionPool
            ->method('getQueryBuilderForTable')
            ->with('tx_typo3loginwarning_iplog')
            ->willReturn($this->queryBuilder);

        $this->queryBuilder
            ->method('expr')
            ->willReturn($this->expressionBuilder);

        $this->subject = new IpLogRepository($connectionPool);
    }

    public function testRegisterIdentifierReturnsFalseAndUpdatesTimestampForKnownIdentifier(): void
    {
        $identifierHash = 'abc123def456';

        $this->connection->expects(self::once())
            ->method('update')
            ->with(
                'tx_typo3loginwarning_iplog',
                self::callback(static fn (array $data): bool => is_int($data['tstamp']) && $data['tstamp'] > 0),
                ['identifier_hash' => $identifierHash],
            )
            ->willReturn(1);

        $this->connection->expects(self::never())->method('insert');

        self::assertFalse($this->subject->registerIdentifier($identifierHash));
    }

    public function testRegisterIdentifierInsertsAndReturnsTrueForNewIdentifier(): void
    {
        $identifierHash = 'abc123def456';

        $this->connection->expects(self::once())
            ->method('update')
            ->willReturn(0);

        $this->connection->expects(self::once())
            ->method('insert')
            ->with(
                'tx_typo3loginwarning_iplog',
                self::callback(static fn (array $data): bool => $data['identifier_hash'] === $identifierHash
                    && is_int($data['tstamp'])
                    && $data['tstamp'] > 0),
            )
            ->willReturn(1);

        self::assertTrue($this->subject->registerIdentifier($identifierHash));
    }

    public function testRegisterIdentifierReturnsFalseWhenConcurrentLoginInsertedFirst(): void
    {
        $identifierHash = 'abc123def456';

        $this->connection->expects(self::once())
            ->method('update')
            ->willReturn(0);

        $this->connection->expects(self::once())
            ->method('insert')
            ->willThrowException($this->createMock(UniqueConstraintViolationException::class));

        self::assertFalse($this->subject->registerIdentifier($identifierHash));
    }

    public function testCountEntriesLastSeenBeforeExcludesEntriesWithoutTimestamp(): void
    {
        $this->queryBuilder->expects(self::once())
            ->method('count')
            ->with('uid')
            ->willReturnSelf();
        $this->queryBuilder->method('from')->willReturnSelf();
        $this->queryBuilder->method('createNamedParameter')
            ->willReturnCallback(static fn (int $value): string => ':param'.$value);
        $this->expressionBuilder->expects(self::once())
            ->method('lt')
            ->with('tstamp', ':param12345')
            ->willReturn('tstamp < :param12345');
        $this->expressionBuilder->expects(self::once())
            ->method('gt')
            ->with('tstamp', ':param0')
            ->willReturn('tstamp > :param0');
        $this->queryBuilder->method('where')->willReturnSelf();

        $result = $this->createMock(Result::class);
        $result->expects(self::once())
            ->method('fetchOne')
            ->willReturn('3');

        $this->queryBuilder->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        self::assertSame(3, $this->subject->countEntriesLastSeenBefore(12345));
    }

    public function testDeleteEntriesLastSeenBeforeExcludesEntriesWithoutTimestamp(): void
    {
        $this->queryBuilder->expects(self::once())
            ->method('delete')
            ->with('tx_typo3loginwarning_iplog')
            ->willReturnSelf();
        $this->queryBuilder->method('createNamedParameter')
            ->willReturnCallback(static fn (int $value): string => ':param'.$value);
        $this->expressionBuilder->expects(self::once())
            ->method('lt')
            ->with('tstamp', ':param12345')
            ->willReturn('tstamp < :param12345');
        $this->expressionBuilder->expects(self::once())
            ->method('gt')
            ->with('tstamp', ':param0')
            ->willReturn('tstamp > :param0');
        $this->queryBuilder->method('where')->willReturnSelf();

        $this->queryBuilder->expects(self::once())
            ->method('executeStatement')
            ->willReturn(7);

        self::assertSame(7, $this->subject->deleteEntriesLastSeenBefore(12345));
    }

    public function testCountEntriesWithMissingTimestamp(): void
    {
        $this->queryBuilder->expects(self::once())
            ->method('count')
            ->with('uid')
            ->willReturnSelf();
        $this->queryBuilder->method('from')->willReturnSelf();
        $this->queryBuilder->expects(self::once())
            ->method('createNamedParameter')
            ->with(0, Connection::PARAM_INT)
            ->willReturn(':zero');
        $this->expressionBuilder->method('eq')
            ->with('tstamp', ':zero')
            ->willReturn('tstamp = :zero');
        $this->queryBuilder->method('where')->willReturnSelf();

        $result = $this->createMock(Result::class);
        $result->expects(self::once())
            ->method('fetchOne')
            ->willReturn('4');

        $this->queryBuilder->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        self::assertSame(4, $this->subject->countEntriesWithMissingTimestamp());
    }

    public function testInitializeMissingTimestampsSetsCurrentTimeAndReturnsAffectedRows(): void
    {
        $this->connection->expects(self::once())
            ->method('update')
            ->with(
                'tx_typo3loginwarning_iplog',
                self::callback(static fn (array $data): bool => is_int($data['tstamp']) && $data['tstamp'] > 0),
                ['tstamp' => 0],
            )
            ->willReturn(4);

        self::assertSame(4, $this->subject->initializeMissingTimestamps());
    }
}
