<?php

/**
 * StampingListener for Larpinq
 *
 * Base of the listeners that stamp a record with the acting user.
 *
 * @category  Listener
 * @package   OCA\Larpinq\Listener
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Listener;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserSession;

/**
 * Holds the user session and the app config a stamping listener reads.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
abstract class StampingListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession The user session.
	 * @param IAppConfig   $config      Config (the schema id the listener acts on).
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function __construct(
		protected readonly IUserSession $userSession,
		protected readonly IAppConfig $config,
	) {
	}//end __construct()
}//end class
