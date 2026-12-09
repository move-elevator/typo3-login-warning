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

namespace MoveElevator\Typo3LoginWarning\Tests\Unit\Service;

use MoveElevator\Typo3LoginWarning\Service\InternetDataGeolocationService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\{ResponseInterface, StreamInterface};
use Psr\Log\NullLogger;
use ReflectionClass;
use RuntimeException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * InternetDataGeolocationServiceTest.
 *
 * @license GPL-2.0-or-later
 * @author Konrad Michalik <km@move-elevator.de>
 */
class InternetDataGeolocationServiceTest extends TestCase
{
    private RequestFactory&MockObject $requestFactory;
    private ExtensionConfiguration&MockObject $extConfiguration;

    protected function setUp(): void
    {
        if (((new ReflectionClass(RequestFactory::class))->isReadOnly() || (new ReflectionClass(ExtensionConfiguration::class))->isReadOnly())
            && version_compare(\PHPUnit\Runner\Version::id(), '11.5.0', '<')
        ) {
            self::markTestSkipped('Mocking readonly TYPO3 classes requires PHPUnit >= 11.5');
        }

        $this->requestFactory = $this->createMock(RequestFactory::class);
        $this->extConfiguration = $this->createMock(ExtensionConfiguration::class);
    }

    public function testGetLocationDataWithInvalidIpReturnsNull(): void
    {
        $this->requestFactory->expects(self::never())->method('request');

        self::assertNull($this->createSubject('')->getLocationData('invalid-ip'));
        self::assertNull($this->createSubject('')->getLocationData(''));
    }

    public function testGetLocationDataWithoutKeyReturnsCountryOnly(): void
    {
        $this->requestFactory
            ->expects(self::once())
            ->method('request')
            ->with(
                'https://api.internetdata.io/8.8.8.8',
                'GET',
                self::callback(static fn (array $options): bool => !isset($options['headers']['X-Api-Key'])),
            )
            ->willReturn($this->createResponse(200, '{"ip":"8.8.8.8","location":{"country":"US","country_name":"United States"}}'));

        $result = $this->createSubject('')->getLocationData('8.8.8.8');

        self::assertSame(['city' => '', 'country' => 'United States'], $result);
    }

    public function testGetLocationDataWithKeySendsItAndReturnsCity(): void
    {
        $this->requestFactory
            ->expects(self::once())
            ->method('request')
            ->with(
                'https://api.internetdata.io/2a00:1450:4001:82f::200e',
                'GET',
                self::callback(static fn (array $options): bool => 'test-key' === ($options['headers']['X-Api-Key'] ?? null)),
            )
            ->willReturn($this->createResponse(200, '{"ip":"2a00:1450:4001:82f::200e","location":{"country":"DE","country_name":"Germany","city":"Frankfurt am Main"}}'));

        $result = $this->createSubject(' test-key ')->getLocationData('2a00:1450:4001:82f::200e');

        self::assertSame(['city' => 'Frankfurt am Main', 'country' => 'Germany'], $result);
    }

    public function testGetLocationDataWithNon200StatusReturnsNull(): void
    {
        $this->requestFactory
            ->expects(self::once())
            ->method('request')
            ->willReturn($this->createResponse(429, '{"error":"quota exceeded"}'));

        self::assertNull($this->createSubject('test-key')->getLocationData('8.8.8.8'));
    }

    public function testGetLocationDataWithoutCountryReturnsNull(): void
    {
        $this->requestFactory
            ->expects(self::once())
            ->method('request')
            ->willReturn($this->createResponse(200, '{"ip":"203.0.113.7","is_bogon":true,"location":{}}'));

        self::assertNull($this->createSubject('')->getLocationData('203.0.113.7'));
    }

    public function testGetLocationDataWithInvalidJsonReturnsNull(): void
    {
        $this->requestFactory
            ->expects(self::once())
            ->method('request')
            ->willReturn($this->createResponse(200, 'not json'));

        self::assertNull($this->createSubject('')->getLocationData('8.8.8.8'));
    }

    public function testGetLocationDataWithClientExceptionReturnsNull(): void
    {
        $exception = new class('Connection to 8.8.8.8 failed') extends RuntimeException implements ClientExceptionInterface {};

        $this->requestFactory
            ->expects(self::once())
            ->method('request')
            ->willThrowException($exception);

        self::assertNull($this->createSubject('')->getLocationData('8.8.8.8'));
    }

    public function testGetLocationDataWithoutKeySettingReturnsCountry(): void
    {
        $this->extConfiguration->method('get')->willThrowException(new RuntimeException('Path does not exist'));
        $this->requestFactory
            ->expects(self::once())
            ->method('request')
            ->willReturn($this->createResponse(200, '{"ip":"8.8.8.8","location":{"country":"US","country_name":"United States"}}'));

        $subject = new InternetDataGeolocationService($this->requestFactory, $this->extConfiguration);
        $subject->setLogger(new NullLogger());

        self::assertSame(['city' => '', 'country' => 'United States'], $subject->getLocationData('8.8.8.8'));
    }

    private function createSubject(string $apiKey): InternetDataGeolocationService
    {
        $this->extConfiguration->method('get')->willReturn($apiKey);

        $subject = new InternetDataGeolocationService($this->requestFactory, $this->extConfiguration);
        $subject->setLogger(new NullLogger());

        return $subject;
    }

    private function createResponse(int $statusCode, string $body): ResponseInterface
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn($body);

        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($statusCode);
        $response->method('getBody')->willReturn($stream);

        return $response;
    }
}
