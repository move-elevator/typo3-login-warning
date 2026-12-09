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

use MoveElevator\Typo3LoginWarning\Configuration;
use Throwable;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * GeolocationServiceFactory.
 *
 * Returns the geolocation service the extension configuration selects in `newIp.geolocationService`.
 *
 * @license GPL-2.0-or-later
 * @author Konrad Michalik <km@move-elevator.de>
 */
class GeolocationServiceFactory
{
    public function __construct(
        private readonly IpApiGeolocationService $ipApiGeolocationService,
        private readonly InternetDataGeolocationService $internetDataGeolocationService,
        private readonly ExtensionConfiguration $extConfiguration,
    ) {}

    public function create(): GeolocationServiceInterface
    {
        try {
            $service = $this->extConfiguration->get(Configuration::EXT_KEY, 'newIp/geolocationService');
        } catch (Throwable) {
            $service = '';
        }

        return 'internetdata' === $service ? $this->internetDataGeolocationService : $this->ipApiGeolocationService;
    }
}
