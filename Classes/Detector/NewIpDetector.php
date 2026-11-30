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

use Doctrine\DBAL\Exception;
use MoveElevator\Typo3LoginWarning\Configuration;
use MoveElevator\Typo3LoginWarning\Domain\Repository\IpLogRepository;
use MoveElevator\Typo3LoginWarning\Service\GeolocationServiceInterface;
use MoveElevator\Typo3LoginWarning\Utility\{DeviceInfoParser, IpAddressMatcher};
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use TYPO3\CMS\Core\Http\NormalizedParams;

use function array_key_exists;
use function is_array;

/**
 * NewIpDetector.
 *
 * @author Konrad Michalik <km@move-elevator.de>
 * @license GPL-2.0-or-later
 */
class NewIpDetector extends AbstractDetector
{
    public function __construct(
        private readonly IpLogRepository $ipLogRepository,
        private readonly ?GeolocationServiceInterface $geolocationService,
    ) {}

    /**
     * @param array<string, mixed> $userArray
     * @param array<string, mixed> $configuration
     *
     * @throws Exception
     */
    public function detect(array $userArray, array $configuration = [], ?ServerRequestInterface $request = null): bool
    {
        $rawIpAddress = $this->resolveRemoteAddress($request);

        if ('' === $rawIpAddress) {
            return false;
        }

        if (
            array_key_exists('whitelist', $configuration)
            && is_array($configuration['whitelist'])
            && IpAddressMatcher::isWhitelisted($rawIpAddress, $configuration['whitelist'])
        ) {
            return false;
        }

        $userId = (int) ($userArray['uid'] ?? 0);
        $identifierHash = $this->generateIdentifierHash($userId, $rawIpAddress);

        if ($this->ipLogRepository->registerIdentifier($identifierHash)) {
            $this->collectAdditionalData($configuration, $rawIpAddress, $request);

            return true;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function collectAdditionalData(array $configuration, string $rawIpAddress, ?ServerRequestInterface $request): void
    {
        if ($this->shouldFetchGeolocation($configuration, $rawIpAddress)) {
            $this->additionalData['locationData'] = $this->geolocationService?->getLocationData($rawIpAddress);
        }

        if (($configuration['includeDeviceInfo'] ?? true) === true) {
            $deviceInfo = DeviceInfoParser::parseFromRequest($request);
            if (null !== $deviceInfo) {
                $this->additionalData['deviceInfo'] = $deviceInfo;
            }
        }
    }

    private function resolveRemoteAddress(?ServerRequestInterface $request): string
    {
        if (null === $request) {
            return '';
        }

        $normalizedParams = $request->getAttribute('normalizedParams');
        if ($normalizedParams instanceof NormalizedParams) {
            return $normalizedParams->getRemoteAddress();
        }

        $serverParams = $request->getServerParams();

        return (string) ($serverParams['REMOTE_ADDR'] ?? '');
    }

    private function generateIdentifierHash(int $userId, string $ipAddress): string
    {
        // The IP is HMAC-hashed on its own before being combined with the user id.
        // This double-HMAC scheme must be kept for compatibility with identifier
        // hashes stored by previous versions.
        $hashedIp = hash_hmac('sha256', $this->reduceIpv6ToPrefix($ipAddress), $this->getHmacKey());

        return hash_hmac('sha256', $userId.':'.$hashedIp, $this->getHmacKey());
    }

    /**
     * IPv6 privacy extensions rotate the interface identifier regularly, so only the /64 prefix
     * identifies a client network. IPv4 and IPv4-mapped addresses stay unchanged.
     */
    private function reduceIpv6ToPrefix(string $ipAddress): string
    {
        if (false === filter_var($ipAddress, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)) {
            return $ipAddress;
        }

        $binary = inet_pton($ipAddress);
        if (false === $binary || str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
            return $ipAddress;
        }

        $prefix = inet_ntop(substr($binary, 0, 8).str_repeat("\0", 8));

        return false === $prefix ? $ipAddress : $prefix;
    }

    private function getHmacKey(): string
    {
        $key = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF'][Configuration::EXT_KEY]['hmacKey'] ?? '';

        if ('' === $key) {
            $key = $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? '';
        }

        if ('' === $key) {
            throw new RuntimeException('No HMAC key configured for login warning extension. Please set $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'typo3_login_warning\'][\'hmacKey\'] or ensure $GLOBALS[\'TYPO3_CONF_VARS\'][\'SYS\'][\'encryptionKey\'] is set.', 1764700001);
        }

        return $key;
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function shouldFetchGeolocation(array $configuration, string $rawIp): bool
    {
        if (($configuration['fetchGeolocation'] ?? false) !== true || null === $this->geolocationService) {
            return false;
        }

        // Only for public, non-reserved IPs
        return false !== filter_var(
            $rawIp,
            \FILTER_VALIDATE_IP,
            \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE,
        );
    }
}
