<?php

/**
 * The OpenRegister event classes larpinq's listeners subscribe to
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * @spec exclude Structural listener wiring, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Larpinq\Listener;

/**
 * The OpenRegister event class names, as strings.
 *
 * Strings, not `::class`: OpenRegister may be absent, and the registrar checks
 * that each class exists before it registers a listener on it.
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec exclude Structural listener wiring, no functional requirement.
 */
final class ObjectEvents {

	public const CREATING = 'OCA\OpenRegister\Event\ObjectCreatingEvent';

	public const CREATED = 'OCA\OpenRegister\Event\ObjectCreatedEvent';

	public const UPDATING = 'OCA\OpenRegister\Event\ObjectUpdatingEvent';

	public const UPDATED = 'OCA\OpenRegister\Event\ObjectUpdatedEvent';

	public const DEEP_LINK_REGISTRATION = 'OCA\OpenRegister\Event\DeepLinkRegistrationEvent';
}//end class
