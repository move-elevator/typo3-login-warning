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

namespace MoveElevator\Typo3LoginWarning\Tests\Unit\Security;

use MoveElevator\Typo3LoginWarning\Domain\Repository\LastLoginRepository;
use MoveElevator\Typo3LoginWarning\Security\LastLoginTracker;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use TYPO3\CMS\Core\Authentication\{AbstractUserAuthentication, BackendUserAuthentication};
use TYPO3\CMS\Core\Authentication\Event\AfterUserLoggedInEvent;

/**
 * LastLoginTrackerTest.
 *
 * @author Konrad Michalik <km@move-elevator.de>
 * @license GPL-2.0-or-later
 */
final class LastLoginTrackerTest extends TestCase
{
    private LastLoginRepository&MockObject $repository;
    private LastLoginTracker $subject;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(LastLoginRepository::class);
        $this->subject = new LastLoginTracker($this->repository);
    }

    public function testRegistersLoginOfBackendUser(): void
    {
        $user = $this->createMock(BackendUserAuthentication::class);
        $user->user = ['uid' => 123];

        $this->repository->expects(self::once())->method('registerLogin')->with(123);

        ($this->subject)(new AfterUserLoggedInEvent($user, $this->createMock(ServerRequestInterface::class)));
    }

    public function testIgnoresNonBackendUsers(): void
    {
        $user = $this->createMock(AbstractUserAuthentication::class);

        $this->repository->expects(self::never())->method('registerLogin');

        ($this->subject)(new AfterUserLoggedInEvent($user, $this->createMock(ServerRequestInterface::class)));
    }

    public function testIgnoresUserWithoutUid(): void
    {
        $user = $this->createMock(BackendUserAuthentication::class);
        $user->user = ['username' => 'foo'];

        $this->repository->expects(self::never())->method('registerLogin');

        ($this->subject)(new AfterUserLoggedInEvent($user, $this->createMock(ServerRequestInterface::class)));
    }

    public function testRepositoryFailureDoesNotBreakLogin(): void
    {
        $user = $this->createMock(BackendUserAuthentication::class);
        $user->user = ['uid' => 123];
        $this->repository->method('registerLogin')->willThrowException(new RuntimeException('db down'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $this->subject->setLogger($logger);

        ($this->subject)(new AfterUserLoggedInEvent($user, $this->createMock(ServerRequestInterface::class)));
    }
}
