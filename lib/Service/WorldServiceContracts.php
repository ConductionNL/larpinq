<?php

/**
 * Kernel contracts that the worlds component implements
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * @spec exclude Structural contract wiring, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\DemoDataServiceInterface;
use OCA\Larpinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Larpinq\Kernel\Contracts\WorldCopyServiceInterface;

/**
 * The Kernel contracts implemented by the worlds (settings, demo data, world copies) component.
 *
 * The component owns this list, so the app's central wiring only knows the
 * component, not each of its services. ServiceContractRegistrar binds them.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec exclude Structural contract wiring, no functional requirement.
 */
final class WorldServiceContracts {

	/**
	 * Kernel contract => the Service class that implements it.
	 *
	 * @var array<class-string, class-string>
	 */
	public const ALIASES = [
		DemoDataServiceInterface::class => DemoDataService::class,
		SettingsServiceInterface::class => SettingsService::class,
		WorldCopyServiceInterface::class => WorldCopyService::class,
	];
}//end class
