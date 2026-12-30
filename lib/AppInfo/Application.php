<?php

/**
 * Larpinq application class.
 *
 * @category  Application
 * @package   OCA\Larpinq\AppInfo
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2024 Ruben Linde
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-1
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-2
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-3
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-4
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-5
 *
 * @phpversion 8.2
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\AppInfo;

use OCA\Larpinq\Middleware\ApiContractMiddleware;
use OCA\Larpinq\Notification\Notifier;
use OCA\Larpinq\Service\EventServiceContracts;
use OCA\Larpinq\Service\ServiceContractRegistrar;
use OCA\Larpinq\Support\AppIdentity;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Main application class for Larpinq
 *
 * @category Application
 * @package  OCA\Larpinq\AppInfo
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-1
 */
class Application extends App implements IBootstrap {
	/**
	 * Application ID
	 */
	public const APP_ID = AppIdentity::APP_ID;

	/**
	 * The Nextcloud group of game masters (ADR-002 decision 1). The register's
	 * authorization rules name the same group.
	 *
	 * @spec openspec/specs/setting-management/spec.md
	 */
	public const GM_GROUP = AppIdentity::GM_GROUP;

	/**
	 * The staff role groups (admin-staff-roles-and-invites D1). Each is a
	 * Nextcloud group next to the game masters; none of them is a second
	 * game master group (ADR-002).
	 *
	 * @spec openspec/changes/admin-staff-roles-and-invites/specs/staff-roles/spec.md#requirement-four-staff-roles-exist-next-to-the-game-masters-req-asr-001
	 */
	public const ROLE_WRITERS = AppIdentity::ROLE_WRITERS;

	/**
	 * Rules marshals.
	 *
	 * @spec openspec/changes/admin-staff-roles-and-invites/specs/staff-roles/spec.md#requirement-four-staff-roles-exist-next-to-the-game-masters-req-asr-001
	 */
	public const ROLE_RULES = AppIdentity::ROLE_RULES;

	/**
	 * Treasurers.
	 *
	 * @spec openspec/changes/admin-staff-roles-and-invites/specs/staff-roles/spec.md#requirement-four-staff-roles-exist-next-to-the-game-masters-req-asr-001
	 */
	public const ROLE_TREASURERS = AppIdentity::ROLE_TREASURERS;

	/**
	 * Stewards.
	 *
	 * @spec openspec/changes/admin-staff-roles-and-invites/specs/staff-roles/spec.md#requirement-four-staff-roles-exist-next-to-the-game-masters-req-asr-001
	 */
	public const ROLE_STEWARDS = AppIdentity::ROLE_STEWARDS;

	/**
	 * Constructor for the application
	 *
	 * @param array<string,mixed> $urlParams URL parameters
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated by the Nextcloud framework.
	 */
	public function __construct(array $urlParams = []) {
		parent::__construct(appName: self::APP_ID, urlParams: $urlParams);
	}//end __construct()

	/**
	 * Register application services
	 *
	 * @param IRegistrationContext $context Registration context.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppInfo\OpenRegisterAutoloader is
	 * the ADR-040 load-order prelude and cannot be injected: this method IS the
	 * composition root, so there is no container to resolve an adapter from
	 * yet, and the prelude must run before any OCA\OpenRegister\ name is
	 * resolved — which is the very thing an injected dependency would do too
	 * early.
	 *
	 * @spec openspec/specs/apphost-autoload-prelude/spec.md
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-1
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-2
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-3
	 */
	#[\Override]
	public function register(IRegistrationContext $context): void {
		// ADR-040 load-order prelude — MUST come before every class_exists()
		// probe below.
		//
		// Nextcloud registers apps in sorted order: OC_App::getEnabledApps()
		// does sort($apps) and Coordinator::registerApps() walks THAT sorted
		// list registering each app's autoloader and then calling
		// $app->register() for one app at a time. `larpinq` sorts before
		// `openregister`, so OCA\OpenRegister\ is NOT autoloadable at this
		// point on a perfectly healthy instance with OpenRegister enabled.
		//
		// Without this call every probe below answers FALSE — not "not loaded
		// yet", just FALSE, indistinguishable from OpenRegister being absent —
		// and Larpinq registers NO listeners at all: no deep links, and no
		// server-authoritative skill-requirement / XP-budget enforcement on
		// character writes. The app stays enabled and keeps serving, and
		// nothing reports the gap.
		//
		// The prelude touches only the autoloader, uses public API only
		// (Nextcloud 35 removed OC_App::registerAutoloading()) and is idempotent.
		// IAppManager::loadApp() would NOT be correct: it marks OpenRegister
		// loaded and calls Coordinator::bootApp(), booting it before its own
		// register() has run. The prelude swallows every Throwable rather than
		// letting one escape, so when OpenRegister genuinely is absent the
		// guards below still do their job.
		OpenRegisterAutoloader::register();

		$this->registerAppHostGenerics(context: $context);

		// Post-event feedback (events-post-event-survey): the notifier renders the
		// invitation and reminder; who answered is read from Forms' submissions,
		// and is unknown (every invitee reminded) when Forms cannot tell (design D3).
		$context->registerNotifierService(Notifier::class);
		foreach (EventServiceContracts::OWN_ALIASES as $interface => $implementation) {
			$context->registerServiceAlias($interface, $implementation);
		}

		// API-Version header and problem details on the JSON API (spec api-contract).
		$context->registerMiddleware(ApiContractMiddleware::class);

		(new ServiceContractRegistrar())->register(context: $context);
		(new ObjectListenerRegistrar())->register(context: $context);
	}//end register()

	/**
	 * Register the AppHost generic controllers this app relies on.
	 *
	 * Extracted from register() because phpmd's ExcessiveMethodLength fires at
	 * 100 lines and adding this inline hit it exactly — the same decomposition
	 * pressure that moved procest's AppHost call into its own registrar.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerAppHostGenerics(IRegistrationContext $context): void {
		// Make the AppHost generics this app RELIES ON explicit.
		//
		// appinfo/routes.php builds its table with
		// \OCA\OpenRegister\AppHost\Routes::standard(), which supplies
		// /api/health and /api/metrics — but larpinq ships no health or metrics
		// controller of its own, so those two routes resolve only because the
		// AppHost's generic controllers stand in under larpinq's conventional
		// class names. Nothing in this repository said so, and gate-14
		// (route-reachability) reported both as `controller-class-not-found`:
		// it accepts a Routes::standard() route ONLY when the app shows, in its
		// own code, that it adopts the generic behind it. The gate was right —
		// the dependency was real and invisible.
		//
		// Registered rather than adopted wholesale via Bootstrap::register(),
		// which would also alias dashboard, settings, preferences, repair steps
		// and sections onto generics that do NOT match larpinq's own
		// controllers. Same reasoning, and the same shape, as shillinq.
		if (class_exists('OCA\OpenRegister\AppHost\Controller\GenericHealthController') === true) {
			$context->registerService(
				'OCA\Larpinq\Controller\HealthController',
				fn (ContainerInterface $c): object => $this->healthController(container: $c)
			);
		}

		$this->registerMetricsController(context: $context);
		$this->registerStoreController(context: $context);
	}//end registerAppHostGenerics()

	/**
	 * Build the generic health controller from OpenRegister under this app's id.
	 *
	 * @param ContainerInterface $container The service container.
	 *
	 * @return object The controller.
	 *
	 * @psalm-suppress UndefinedClass The class ships with OpenRegister, an optional dependency.
	 */
	private function healthController(ContainerInterface $container): object {
		$class = 'OCA\OpenRegister\AppHost\Controller\GenericHealthController';
		return new $class(
			appName: self::APP_ID,
			request: $container->get('OCP\IRequest'),
			manifestLoader: $container->get('OCA\OpenRegister\AppHost\Observability\ManifestLoader'),
			executor: $container->get('OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor')
		);
	}//end healthController()

	/**
	 * Register the generic metrics controller under this app's conventional class name.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerMetricsController(IRegistrationContext $context): void {
		if (class_exists('OCA\OpenRegister\AppHost\Controller\GenericMetricsController') === true) {
			$context->registerService(
				'OCA\Larpinq\Controller\MetricsController',
				fn (ContainerInterface $c): object => $this->metricsController(container: $c)
			);
		}
	}//end registerMetricsController()

	/**
	 * Build the generic metrics controller from OpenRegister under this app's id.
	 *
	 * @param ContainerInterface $container The service container.
	 *
	 * @return object The controller.
	 *
	 * @psalm-suppress UndefinedClass The class ships with OpenRegister, an optional dependency.
	 */
	private function metricsController(ContainerInterface $container): object {
		$class = 'OCA\OpenRegister\AppHost\Controller\GenericMetricsController';
		return new $class(
			appName: self::APP_ID,
			request: $container->get('OCP\IRequest'),
			manifestLoader: $container->get('OCA\OpenRegister\AppHost\Observability\ManifestLoader'),
			engine: $container->get('OCA\OpenRegister\AppHost\Observability\MetricsEngine'),
			// Without the guard the controller refuses every caller
			// (403), the admin included: it fails closed by design.
			accessGuard: $container->get('OCA\OpenRegister\AppHost\Observability\MetricsAccessGuard')
		);
	}//end metricsController()

	/**
	 * Alias OpenRegister's generic store controller under this app's class name.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerStoreController(IRegistrationContext $context): void {
		// Routes::standard() also supplies /api/store/items. larpinq ships no
		// store controller, so the route resolves only through OpenRegister's
		// GenericStoreController aliased under larpinq's class name.
		if (class_exists('OCA\OpenRegister\AppHost\Bootstrap') === true) {
			$bootstrap = 'OCA\OpenRegister\AppHost\Bootstrap';
			try {
				$bootstrap::aliasStoreController(
					context: $context,
					appId: self::APP_ID,
					controllerNs: 'OCA\Larpinq\Controller'
				);
			} catch (\Throwable) {
				// An OpenRegister older than the helper leaves the store route
				// unbound; every other registration still runs.
			}
		}
	}//end registerStoreController()


	/**
	 * Boot the application.
	 *
	 * Register/schema initialization has been moved to InitializeRegister repair step
	 * (lib/Repair/InitializeRegister.php), which runs once on install and upgrade instead
	 * of on every HTTP request. Closes the per-request overhead regression.
	 *
	 * @param IBootContext $context Boot context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $context is mandated by
	 * OCP\AppFramework\Bootstrap\IBootstrap::boot(IBootContext $context) and
	 * cannot be dropped from the signature. This app does no boot-time work —
	 * register/schema initialisation moved to the InitializeRegister repair
	 * step — so the parameter is genuinely unused. External constraint.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-4
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-5
	 */
	#[\Override]
	public function boot(IBootContext $context): void {
		// Register/schema initialization is handled by the repair step.
		// See lib/Repair/InitializeRegister.php.
	}//end boot()
}//end class
