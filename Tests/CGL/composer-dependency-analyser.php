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

use Composer\Autoload;
use ShipMonk\ComposerDependencyAnalyser;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$rootPath = dirname(__DIR__, 2);

/** @var Autoload\ClassLoader $loader */
$loader = require $rootPath.'/vendor/autoload.php';
$loader->register();

$configuration = new ComposerDependencyAnalyser\Config\Configuration();
$configuration
    ->addPathToScan($rootPath.'/Configuration', false)
    ->addPathsToExclude([
        $rootPath.'/Tests/CGL',
    ])
    // Optional, only used behind a class_exists() check and listed under suggest
    ->ignoreErrorsOnPackage('mobiledetect/mobiledetectlib', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // Rendered through TYPO3's FluidEmail and the shipped Fluid templates, never referenced by class name
    ->ignoreErrorsOnPackage('typo3fluid/fluid', [ErrorType::UNUSED_DEPENDENCY])
    // The extension only works inside the TYPO3 backend login flow, no class reference is needed
    ->ignoreErrorsOnPackage('typo3/cms-backend', [ErrorType::UNUSED_DEPENDENCY])
    // The upgrade wizard classes live in cms-install on TYPO3 12 and 13, on 14 they moved to cms-core
    ->ignoreErrorsOnPackage('typo3/cms-install', [ErrorType::UNUSED_DEPENDENCY])
;

return $configuration;
