<?php

/**
 * Larpinq Daily Job
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category BackgroundJob
 * @package  OCA\Larpinq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\BackgroundJob;

use DateTimeImmutable;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * A job that runs once a day: the subclass gives the round for a moment.
 *
 * @spec openspec/specs/event-registration/spec.md
 */
abstract class DailyJob extends TimedJob {

	/**
	 * Seconds between runs.
	 *
	 * @var int
	 */
	private const INTERVAL = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The clock.
	 */
	public function __construct(ITimeFactory $time) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL);
	}//end __construct()

	/**
	 * Run the daily round at the clock's now.
	 *
	 * @param mixed $argument Unused: a TimedJob is scheduled without one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		unset($argument);
		$this->daily(now: $this->time->now());
	}//end run()

	/**
	 * The daily round.
	 *
	 * @param DateTimeImmutable $now The moment of the run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	abstract protected function daily(DateTimeImmutable $now): void;
}//end class
