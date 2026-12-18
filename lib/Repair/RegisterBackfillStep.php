<?php

/**
 * RegisterBackfillStep for Larpinq
 *
 * The base of the repair steps that read objects from the register and write
 * a missing value back.
 *
 * @category  Repair
 * @package   OCA\Larpinq\Repair
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/character-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Repair;

use OCA\Larpinq\Kernel\Contracts\RegisterObjectFetcherInterface;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Holds the register and the logger the backfill steps share.
 *
 * @spec openspec/specs/character-management/spec.md
 */
abstract class RegisterBackfillStep implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcherInterface $objectFetcher Reads and writes objects through OpenRegister.
	 * @param LoggerInterface                $logger        The logger.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		protected readonly RegisterObjectFetcherInterface $objectFetcher,
		protected readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
