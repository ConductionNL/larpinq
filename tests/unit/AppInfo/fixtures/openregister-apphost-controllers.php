<?php

/**
 * Minimal stand-ins for OpenRegister's AppHost generic health and metrics
 * controllers, holding only the constructor Application::register() wires.
 *
 * Each records the named arguments it was built with, so a test can check
 * that larpinq's factory hands every dependency to the right parameter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Controller;

if (class_exists(\OCA\OpenRegister\AppHost\Controller\GenericHealthController::class, false) === false) {
	/**
	 * Stand-in for OpenRegister's generic health controller.
	 */
	class GenericHealthController {

		/**
		 * The arguments the controller was built with, by parameter name.
		 *
		 * @var array<string, mixed>
		 */
		public array $args;

		/**
		 * Record the constructor arguments.
		 *
		 * @param string $appName        Leaf app id.
		 * @param object $request        The request.
		 * @param object $manifestLoader The manifest loader.
		 * @param object $executor       The health-check executor.
		 */
		public function __construct(string $appName, object $request, object $manifestLoader, object $executor) {
			$this->args = ['appName' => $appName, 'request' => $request, 'manifestLoader' => $manifestLoader, 'executor' => $executor];
		}//end __construct()
	}//end class
}//end if

if (class_exists(\OCA\OpenRegister\AppHost\Controller\GenericMetricsController::class, false) === false) {
	/**
	 * Stand-in for OpenRegister's generic metrics controller.
	 */
	class GenericMetricsController {

		/**
		 * The arguments the controller was built with, by parameter name.
		 *
		 * @var array<string, mixed>
		 */
		public array $args;

		/**
		 * Record the constructor arguments.
		 *
		 * @param string $appName        Leaf app id.
		 * @param object $request        The request.
		 * @param object $manifestLoader The manifest loader.
		 * @param object $engine         The metrics engine.
		 * @param object $accessGuard    The metrics access guard.
		 */
		public function __construct(string $appName, object $request, object $manifestLoader, object $engine, object $accessGuard) {
			$this->args = ['appName' => $appName, 'request' => $request, 'manifestLoader' => $manifestLoader, 'engine' => $engine, 'accessGuard' => $accessGuard];
		}//end __construct()
	}//end class
}//end if
