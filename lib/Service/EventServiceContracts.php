<?php

/**
 * Kernel contracts that the events component implements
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

use OCA\Larpinq\Kernel\Contracts\CheckinByCodeInterface;
use OCA\Larpinq\Kernel\Contracts\EventCareRecordsInterface;
use OCA\Larpinq\Kernel\Contracts\EventFeedbackServiceInterface;
use OCA\Larpinq\Kernel\Contracts\EventRosterServiceInterface;
use OCA\Larpinq\Kernel\Contracts\PlayerAttendanceServiceInterface;

/**
 * The Kernel contracts implemented by the events (check-in, care records, feedback, attendance) component.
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
final class EventServiceContracts {

	/**
	 * Kernel contract => the Service class that implements it.
	 *
	 * @var array<class-string, class-string>
	 */
	public const ALIASES = [
		CheckinByCodeInterface::class => CheckinByCode::class,
		EventCareRecordsInterface::class => EventCareRecords::class,
		EventFeedbackServiceInterface::class => EventFeedbackService::class,
		EventRosterServiceInterface::class => EventRosterService::class,
		PlayerAttendanceServiceInterface::class => PlayerAttendanceService::class,
	];

	/**
	 * The component's classes with `#[McpTool]` methods, for the MCP listing.
	 *
	 * @var list<class-string>
	 */
	public const MCP_TOOLS = [EventRosterService::class];

	/**
	 * Interfaces of the component itself => the class that implements them.
	 * Only the component's own code type-hints these.
	 *
	 * @var array<class-string, class-string>
	 */
	public const OWN_ALIASES = [
		FeedbackAnswers::class => FormsFeedbackAnswers::class,
	];
}//end class
