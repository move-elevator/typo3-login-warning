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

namespace MoveElevator\Typo3LoginWarning\Configuration;

use Exception;
use JsonException;
use MoveElevator\Typo3LoginWarning\Configuration;
use MoveElevator\Typo3LoginWarning\Detector\{LongTimeNoSeeDetector, NewIpDetector, OutOfOfficeDetector};
use MoveElevator\Typo3LoginWarning\Utility\WorkingHoursNormalizer;
use Psr\Log\{LoggerAwareInterface, LoggerAwareTrait};
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

use function is_array;
use function is_string;

/**
 * DetectorConfigurationBuilder.
 *
 * @author Konrad Michalik <km@move-elevator.de>
 * @license GPL-2.0-or-later
 */
class DetectorConfigurationBuilder implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @var array<string, mixed>
     */
    private array $extensionConfiguration = [];

    public function __construct(
        private readonly ExtensionConfiguration $extConfiguration,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getExtensionConfiguration(): array
    {
        if ([] !== $this->extensionConfiguration) {
            return $this->extensionConfiguration;
        }

        try {
            $this->extensionConfiguration = $this->extConfiguration->get(Configuration::EXT_KEY);
        } catch (Exception $e) {
            $this->logger?->warning('Could not load extension configuration: {message}', [
                'message' => $e->getMessage(),
            ]);
            $this->extensionConfiguration = [];
        }

        return $this->extensionConfiguration;
    }

    public function isActive(string $detectorClass): bool
    {
        $prefix = $this->getConfigPrefix($detectorClass);

        // A detector without a config prefix is a custom one, registered via its DI tag as an explicit opt-in.
        if ('' === $prefix) {
            return true;
        }

        $extensionConfiguration = $this->getExtensionConfiguration();

        return (bool) ($extensionConfiguration[$prefix]['active'] ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function build(string $detectorClass): array
    {
        $extensionConfiguration = $this->getExtensionConfiguration();
        $prefix = $this->getConfigPrefix($detectorClass);
        $config = $this->extractConfigForPrefix($prefix, $extensionConfiguration);

        return match ($detectorClass) {
            NewIpDetector::class => $this->buildNewIpConfig($config),
            LongTimeNoSeeDetector::class => $this->buildLongTimeNoSeeConfig($config),
            OutOfOfficeDetector::class => $this->buildOutOfOfficeConfig($config),
            default => $config,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function buildNotificationConfig(): array
    {
        $extensionConfiguration = $this->getExtensionConfiguration();

        return [
            'recipient' => $extensionConfiguration['notificationRecipients'] ?? $GLOBALS['TYPO3_CONF_VARS']['BE']['warning_email_addr'] ?? '',
        ];
    }

    public function getConfigPrefix(string $detectorClass): string
    {
        return match ($detectorClass) {
            NewIpDetector::class => 'newIp',
            LongTimeNoSeeDetector::class => 'longTimeNoSee',
            OutOfOfficeDetector::class => 'outOfOffice',
            default => '',
        };
    }

    /**
     * @param array<string, mixed> $extensionConfiguration
     *
     * @return array<string, mixed>
     */
    private function extractConfigForPrefix(string $prefix, array $extensionConfiguration): array
    {
        if (!isset($extensionConfiguration[$prefix]) || !is_array($extensionConfiguration[$prefix])) {
            return [];
        }

        $config = $extensionConfiguration[$prefix];

        // Remove 'active' key as it's handled separately
        unset($config['active']);

        return $config;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function buildNewIpConfig(array $config): array
    {
        return [
            'fetchGeolocation' => (bool) ($config['fetchGeolocation'] ?? false),
            'includeDeviceInfo' => (bool) ($config['includeDeviceInfo'] ?? true),
            'affectedUsers' => $config['affectedUsers'] ?? 'all',
            'notificationReceiver' => $config['notificationReceiver'] ?? 'recipients',
            'whitelist' => $this->parseCommaSeparatedList($config['whitelist'] ?? '127.0.0.1'),
        ];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function buildLongTimeNoSeeConfig(array $config): array
    {
        return [
            'thresholdDays' => (int) ($config['thresholdDays'] ?? 365),
            'affectedUsers' => $config['affectedUsers'] ?? 'all',
            'notificationReceiver' => $config['notificationReceiver'] ?? 'recipients',
        ];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function buildOutOfOfficeConfig(array $config): array
    {
        $result = [
            'timezone' => $this->resolveTimezone($config),
            'affectedUsers' => $config['affectedUsers'] ?? 'all',
            'notificationReceiver' => $config['notificationReceiver'] ?? 'recipients',
        ];

        $result['workingHours'] = $this->parseWorkingHours($config);
        $result['blockedPeriods'] = $this->parseBlockedPeriods($config);

        return $result;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function resolveTimezone(array $config): string
    {
        foreach ([$config['timezone'] ?? null, $GLOBALS['TYPO3_CONF_VARS']['SYS']['phpTimeZone'] ?? null] as $timezone) {
            if (is_string($timezone) && '' !== $timezone) {
                return $timezone;
            }
        }

        return 'UTC';
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, array<int, string>|array<int, array<int, string>>>
     */
    private function parseWorkingHours(array $config): array
    {
        if (isset($config['workingHours']) && is_string($config['workingHours']) && '' !== $config['workingHours']) {
            try {
                $workingHours = json_decode($config['workingHours'], true, 512, \JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                $workingHours = null;
                $this->logger?->warning('Working hours are not valid JSON, using default hours: {message}', [
                    'message' => $exception->getMessage(),
                ]);
            }
            if (is_array($workingHours)) {
                $normalized = WorkingHoursNormalizer::normalize($this->expandWorkingHoursShortcuts($workingHours), $this->logger);
                // An empty result would disable the working hours check, so fall back to the defaults instead.
                if ([] !== $normalized || [] === $workingHours) {
                    return $normalized;
                }
            }
        }

        return [
            'monday' => ['06:00', '20:00'],
            'tuesday' => ['06:00', '20:00'],
            'wednesday' => ['06:00', '20:00'],
            'thursday' => ['06:00', '20:00'],
            'friday' => ['06:00', '20:00'],
        ];
    }

    /**
     * @param array<string, mixed> $workingHours
     *
     * @return array<string, array<int, string>|array<int, array<int, string>>>
     */
    private function expandWorkingHoursShortcuts(array $workingHours): array
    {
        $expanded = [];

        foreach ($workingHours as $key => $value) {
            if ('workday' === $key) {
                $expanded['monday'] = $value;
                $expanded['tuesday'] = $value;
                $expanded['wednesday'] = $value;
                $expanded['thursday'] = $value;
                $expanded['friday'] = $value;
            } elseif ('weekend' === $key) {
                $expanded['saturday'] = $value;
                $expanded['sunday'] = $value;
            }
        }

        foreach ($workingHours as $key => $value) {
            if ('workday' !== $key && 'weekend' !== $key) {
                $expanded[$key] = $value;
            }
        }

        return $expanded;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<int, array<int, string>>
     */
    private function parseBlockedPeriods(array $config): array
    {
        if (!isset($config['blockedPeriods']) || !is_string($config['blockedPeriods']) || '' === $config['blockedPeriods']) {
            return [];
        }

        $blockedPeriods = [];
        $periods = explode(',', $config['blockedPeriods']);

        foreach ($periods as $period) {
            $period = trim($period);
            if ('' === $period) {
                continue;
            }

            $blockedPeriods[] = str_contains($period, ':')
                ? explode(':', $period, 2)
                : [$period];
        }

        return $blockedPeriods;
    }

    /**
     * @return array<int, string>
     */
    private function parseCommaSeparatedList(string $value): array
    {
        if ('' === $value) {
            return [];
        }

        return array_map(trim(...), explode(',', $value));
    }
}
