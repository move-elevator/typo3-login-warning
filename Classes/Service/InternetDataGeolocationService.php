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

namespace MoveElevator\Typo3LoginWarning\Service;

use JsonException;
use MoveElevator\Typo3LoginWarning\Configuration;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\{LoggerAwareInterface, LoggerAwareTrait};
use Throwable;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;

use function is_array;
use function is_string;

/**
 * InternetDataGeolocationService.
 *
 * Looks up the country over HTTPS, with no key needed. An API key on a paid plan adds the city.
 *
 * @license GPL-2.0-or-later
 * @author Konrad Michalik <km@move-elevator.de>
 */
class InternetDataGeolocationService implements GeolocationServiceInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const API_URL = 'https://api.internetdata.io/';
    private const TIMEOUT = 3;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly ExtensionConfiguration $extConfiguration,
    ) {}

    public function getLocationData(string $ipAddress): ?array
    {
        if ('' === $ipAddress || false === filter_var($ipAddress, \FILTER_VALIDATE_IP)) {
            return null;
        }

        $headers = ['User-Agent' => 'TYPO3 Login Warning Extension'];
        $apiKey = $this->getApiKey();
        if ('' !== $apiKey) {
            $headers['X-Api-Key'] = $apiKey;
        }

        try {
            $response = $this->requestFactory->request(
                self::API_URL.$ipAddress,
                'GET',
                [
                    'timeout' => self::TIMEOUT,
                    'headers' => $headers,
                    'http_errors' => false,
                ],
            );

            if (200 !== $response->getStatusCode()) {
                $this->logger?->warning('IP geolocation API returned non-200 status', [
                    'statusCode' => $response->getStatusCode(),
                ]);

                return null;
            }

            return $this->parseLocation(json_decode($response->getBody()->getContents(), true, 512, \JSON_THROW_ON_ERROR));
        } catch (ClientExceptionInterface $e) {
            $this->logger?->warning('Failed to fetch IP geolocation data', [
                'exception' => str_replace($ipAddress, '[redacted]', $e->getMessage()),
            ]);

            return null;
        } catch (JsonException $e) {
            $this->logger?->warning('Failed to decode IP geolocation response', [
                'exception' => $e->getMessage(),
            ]);

            return null;
        } catch (Throwable $e) {
            $this->logger?->error('Unexpected error during IP geolocation lookup', [
                'exception' => str_replace($ipAddress, '[redacted]', $e->getMessage()),
            ]);

            return null;
        }
    }

    /**
     * @return array{city: string, country: string}|null
     */
    private function parseLocation(mixed $data): ?array
    {
        $location = is_array($data) ? ($data['location'] ?? null) : null;

        if (!is_array($location) || !is_string($location['country_name'] ?? null) || '' === $location['country_name']) {
            $this->logger?->info('IP geolocation API returned no country for the address');

            return null;
        }

        return [
            'city' => is_string($location['city'] ?? null) ? $location['city'] : '',
            'country' => $location['country_name'],
        ];
    }

    private function getApiKey(): string
    {
        try {
            $key = $this->extConfiguration->get(Configuration::EXT_KEY, 'newIp/internetDataApiKey');
        } catch (Throwable) {
            return '';
        }

        return is_string($key) ? trim($key) : '';
    }
}
