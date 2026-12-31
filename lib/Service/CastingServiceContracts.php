<?php

/**
 * Kernel contracts that the casting component implements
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

use OCA\Larpinq\Kernel\Contracts\CharacterConnectionGuardInterface;

/**
 * The Kernel contracts implemented by the casting (character connections) component.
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
final class CastingServiceContracts {

	/**
	 * Kernel contract => the Service class that implements it.
	 *
	 * @var array<class-string, class-string>
	 */
	public const ALIASES = [
		CharacterConnectionGuardInterface::class => CharacterConnectionGuard::class,
	];
}//end class
