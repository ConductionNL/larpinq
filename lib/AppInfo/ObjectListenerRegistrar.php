<?php

/**
 * Larpinq object listener registrar
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category AppInfo
 * @package  OCA\Larpinq\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/rpg-system/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\AppInfo;

use OCA\Larpinq\Listener\CastingListeners;
use OCA\Larpinq\Listener\CharacterListeners;
use OCA\Larpinq\Listener\EventListeners;
use OCA\Larpinq\Listener\HelpMessageListener;
use OCA\Larpinq\Listener\ObjectEvents;
use OCA\Larpinq\Listener\PortalProfileListener;
use OCA\Larpinq\Listener\RegistrationListeners;
use OCA\Larpinq\Listener\XpListeners;
use OCA\Larpinq\Mcp\LarpinqScannableServices;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The listeners on OpenRegister's object events that keep larpinq's records
 * whole, registered from Application::register().
 *
 * Each functional component owns the list of its listeners (CharacterListeners,
 * CastingListeners, XpListeners, EventListeners, RegistrationListeners), so this
 * registrar only knows the components. It registers them in an order that keeps
 * the order within each schema: the characters component's listeners run before
 * the portal profile on a character, and the registration component comes last,
 * so a registration's payment is asked for once its place is settled. The portal
 * profile and help desk listeners serve the whole app and are listed here, as is
 * the curated MCP tool listing.
 *
 * @category AppInfo
 * @package  OCA\Larpinq\AppInfo
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/rpg-system/spec.md
 */
class ObjectListenerRegistrar {

	/**
	 * The app-wide listeners, between the feature components and the registration component.
	 *
	 * @var list<array{0: string, 1: class-string}>
	 */
	private const APP_LISTENERS = [
		// A portal profile asks portaliq for its claim once it exists (players-self-signup).
		[ObjectEvents::CREATING, PortalProfileListener::class],
		// The help desk thread (communication-help-desk, REQ-CHD-002, REQ-CHD-003).
		[ObjectEvents::CREATING, HelpMessageListener::class],
		[ObjectEvents::CREATED, PortalProfileListener::class],
		[ObjectEvents::CREATED, HelpMessageListener::class],
	];

	/**
	 * Register every larpinq listener on OpenRegister's events, and the MCP tool listing.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rpg-system/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		if (interface_exists('OCA\OpenRegister\Mcp\IMcpScannableServices') === true) {
			$context->registerServiceAlias(
				'OCA\OpenRegister\Mcp\IMcpScannableServices::' . Application::APP_ID,
				LarpinqScannableServices::class
			);
		}

		foreach (self::listenerPairs() as [$event, $listener]) {
			if (class_exists($event) === true) {
				$context->registerEventListener($event, $listener);
			}
		}
	}//end register()

	/**
	 * Every listener pair of the feature components and the app, in registration order.
	 *
	 * @return list<array{0: string, 1: class-string}>
	 */
	private static function listenerPairs(): array {
		return array_merge(
			CharacterListeners::LISTENERS,
			CastingListeners::LISTENERS,
			XpListeners::LISTENERS,
			EventListeners::LISTENERS,
			self::APP_LISTENERS,
			RegistrationListeners::LISTENERS
		);
	}//end listenerPairs()
}//end class
