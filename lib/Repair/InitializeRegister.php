<?php

/**
 * Larpinq Initialize Register Repair Step.
 *
 * Repair step that initializes the Larpinq register and schemas on install/upgrade.
 * Migrated from Application::boot() to avoid running the import on every HTTP request.
 *
 * @category  Repair
 * @package   OCA\Larpinq\Repair
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2024 Ruben Linde
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Repair;

use OCA\Larpinq\Kernel\Contracts\SettingsServiceInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Repair step that initializes Larpinq configuration via SettingsService.
 *
 * This step runs once on install and on each upgrade, ensuring the register
 * and schemas are imported into OpenRegister without burdening every HTTP request.
 *
 * @category Repair
 * @package  OCA\Larpinq\Repair
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @psalm-suppress UnusedClass Instantiated by Nextcloud repair step runner.
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-4
 */
class InitializeRegister implements IRepairStep {
	/**
	 * Constructor for InitializeRegister.
	 *
	 * @param SettingsServiceInterface $settingsService The settings service.
	 * @param LoggerInterface          $logger          The logger interface.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-4
	 */
	#[\Override]
	public function getName(): string {
		return 'Initialize Larpinq register and schemas via ConfigurationService';
	}//end getName()

	/**
	 * Run the repair step to initialize Larpinq configuration.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-4
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$output->info('Initializing Larpinq configuration...');

		try {
			$this->settingsService->loadSettings();
			$output->info('Larpinq configuration imported successfully.');
		} catch (\RuntimeException $e) {
			$this->skipWithoutOpenRegister(output: $output, exception: $e);
		} catch (\Throwable $e) {
			$this->reportFailure(output: $output, exception: $e);
		}

	}//end run()

	/**
	 * Skip the configuration when OpenRegister is not available.
	 *
	 * @param IOutput           $output    The output interface for progress reporting.
	 * @param \RuntimeException $exception Why OpenRegister could not be used.
	 *
	 * @return void
	 */
	private function skipWithoutOpenRegister(IOutput $output, \RuntimeException $exception): void {
		$output->warning('OpenRegister is not installed or enabled. Skipping auto-configuration.');
		$this->logger->warning(
			'Larpinq: OpenRegister not available, skipping register initialization',
			['exception' => $exception->getMessage()]
		);
	}//end skipWithoutOpenRegister()

	/**
	 * Report a configuration that failed for any other reason.
	 *
	 * @param IOutput    $output    The output interface for progress reporting.
	 * @param \Throwable $exception What went wrong.
	 *
	 * @return void
	 */
	private function reportFailure(IOutput $output, \Throwable $exception): void {
		$output->warning('Could not auto-configure Larpinq: ' . $exception->getMessage());
		$this->logger->error(
			'Larpinq initialization failed',
			['exception' => $exception->getMessage()]
		);
	}//end reportFailure()
}//end class
