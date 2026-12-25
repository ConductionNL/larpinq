<?php

/**
 * A request larpinq refuses with an HTTP status.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 * @spec openspec/specs/rpg-system/spec.md
 * @spec openspec/specs/character-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use RuntimeException;

/**
 * Raised when larpinq refuses a request; the message is the untranslated
 * reason, the status the HTTP status it answers with. Each refusal names its
 * own subclass, so a caller catches only the refusals it can answer.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @spec openspec/specs/event-registration/spec.md
 */
abstract class StatusRefusedException extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string $message The untranslated reason.
	 * @param int    $status  The HTTP status to answer with.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public function __construct(string $message, private readonly int $status) {
		parent::__construct(message: $message);
	}//end __construct()

	/**
	 * The HTTP status to answer with.
	 *
	 * @return int The status.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public function getStatus(): int {
		return $this->status;
	}//end getStatus()
}//end class
