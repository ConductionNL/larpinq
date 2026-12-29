<?php

/**
 * Bindings of the Kernel contracts to their Service implementations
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

use OCA\Larpinq\Kernel\Contracts\DocuDeskPdfRendererInterface;
use OCA\Larpinq\Kernel\Contracts\IdListNormaliserInterface;
use OCA\Larpinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Larpinq\Kernel\Contracts\RegisterObjectFetcherInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Nextcloud autowires concrete classes but not interfaces, so every contract
 * in OCA\Larpinq\Kernel\Contracts that a caller type-hints needs an alias to
 * the class that implements it. An alias resolves to the same shared instance
 * as the implementation itself.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec exclude Structural contract wiring, no functional requirement.
 */
final class ServiceContractRegistrar {

	/**
	 * Contracts that the shared Kernel services implement. Each feature component
	 * keeps its own list (see FEATURE_ALIASES), so this class does not know the
	 * feature services one by one.
	 *
	 * @var array<class-string, class-string>
	 */
	private const KERNEL_ALIASES = [
		DocuDeskPdfRendererInterface::class => DocuDeskPdfRenderer::class,
		IdListNormaliserInterface::class => IdListNormaliser::class,
		PortalAssertionVerifierInterface::class => PortalAssertionVerifier::class,
		RegisterObjectFetcherInterface::class => RegisterObjectFetcher::class,
	];

	/**
	 * The contract lists of the feature components.
	 *
	 * @var list<array<class-string, class-string>>
	 */
	private const FEATURE_ALIASES = [
		CastingServiceContracts::ALIASES,
		CharacterServiceContracts::ALIASES,
		EventServiceContracts::ALIASES,
		RegistrationServiceContracts::ALIASES,
		WorldServiceContracts::ALIASES,
		XpServiceContracts::ALIASES,
	];

	/**
	 * Alias every contract to its implementation.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Structural contract wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		$aliases = array_merge(self::KERNEL_ALIASES, ...self::FEATURE_ALIASES);
		foreach ($aliases as $interface => $implementation) {
			$context->registerServiceAlias($interface, $implementation);
		}
	}//end register()
}//end class
