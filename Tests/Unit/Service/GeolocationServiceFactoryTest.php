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

use MoveElevator\Typo3LoginWarning\Service\{GeolocationServiceFactory, InternetDataGeolocationService, IpApiGeolocationService};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * GeolocationServiceFactoryTest.
 *
 * @license GPL-2.0-or-later
 * @author Konrad Michalik <km@move-elevator.de>
 */
class GeolocationServiceFactoryTest extends TestCase
{
    protected function setUp(): void
    {
        if (((new ReflectionClass(RequestFactory::class))->isReadOnly() || (new ReflectionClass(ExtensionConfiguration::class))->isReadOnly())
            && version_compare(\PHPUnit\Runner\Version::id(), '11.5.0', '<')
        ) {
            self::markTestSkipped('Mocking readonly TYPO3 classes requires PHPUnit >= 11.5');
        }
    }

    /**
     * @return array<string, array{mixed, class-string}>
     */
    public static function serviceSettingDataProvider(): array
    {
        return [
            'internetdata' => ['internetdata', InternetDataGeolocationService::class],
            'ip-api' => ['ip-api', IpApiGeolocationService::class],
            'empty' => ['', IpApiGeolocationService::class],
            'unknown' => ['other', IpApiGeolocationService::class],
        ];
    }

    /**
     * @param class-string $expected
     */
    #[DataProvider('serviceSettingDataProvider')]
    public function testCreateReturnsTheConfiguredService(mixed $setting, string $expected): void
    {
        $extConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extConfiguration->method('get')->willReturn($setting);

        self::assertInstanceOf($expected, $this->createSubject($extConfiguration)->create());
    }

    public function testCreateWithoutSettingReturnsIpApi(): void
    {
        $extConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extConfiguration->method('get')->willThrowException(new RuntimeException('Path does not exist'));

        self::assertInstanceOf(IpApiGeolocationService::class, $this->createSubject($extConfiguration)->create());
    }

    private function createSubject(ExtensionConfiguration $extConfiguration): GeolocationServiceFactory
    {
        $requestFactory = $this->createMock(RequestFactory::class);

        return new GeolocationServiceFactory(
            new IpApiGeolocationService($requestFactory),
            new InternetDataGeolocationService($requestFactory, $extConfiguration),
            $extConfiguration,
        );
    }
}
