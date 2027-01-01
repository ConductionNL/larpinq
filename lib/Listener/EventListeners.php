<?php

/**
 * The object listeners of the events component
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
 * The object listeners of the events component: attendance stamps, player review and care details, and Forms submissions.
 *
 * The component owns this list, so the app's central wiring only knows the
 * component, not each of its listeners. ObjectListenerRegistrar registers the
 * pairs in this order, each only when its event class exists.
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec exclude Structural listener wiring, no functional requirement.
 */
final class EventListeners {

	/**
	 * (event class, listener class) pairs, in registration order.
	 *
	 * @var list<array{0: string, 1: class-string}>
	 */
	public const LISTENERS = [
		[ObjectEvents::CREATING, AttendanceStampListener::class],
		[ObjectEvents::UPDATING, AttendanceStampListener::class],
		[ObjectEvents::UPDATING, PlayerReviewListener::class],
		[ObjectEvents::UPDATED, PlayerCareListener::class],
		[FormSubmissionListener::SUBMITTED_EVENT, FormSubmissionListener::class],
	];
}//end class
