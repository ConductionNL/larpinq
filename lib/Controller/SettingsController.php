<?php

/**
 * Larpinq SettingsController.
 *
 * Controller for managing Larpinq application settings.
 *
 * @category  Controller
 * @package   OCA\Larpinq\Controller
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2024 Ruben Linde
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://larpingapp.com
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-20
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-21
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-22
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-23
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-24
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-25
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-26
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Controller;

use OCA\Larpinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Larpinq\Support\AppIdentity;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Controller for Larpinq settings.
 *
 * @category Controller
 * @package  OCA\Larpinq\Controller
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @psalm-suppress UnusedClass Instantiated by Nextcloud routing (appinfo/routes.php).
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-20
 */
class SettingsController extends Controller {

	/**
	 * The OpenRegister object service.
	 *
	 * @var object|null The OpenRegister object service.
	 */
	private ?object $objectService = null;

	/**
	 * The object types the settings page configures a register and schema for.
	 *
	 * @var string[]
	 */
	private const OBJECT_TYPES = [
		'ability',
		'character',
		'condition',
		'effect',
		'event',
		'item',
		'player',
		'setting',
		'skill',
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ContainerInterface $container The container.
	 * @param IAppManager $appManager The app manager.
	 * @param SettingsServiceInterface $settingsService The settings service.
	 * @param CallerAccess $callerAccess The signed-in caller and the admin check.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly SettingsServiceInterface $settingsService,
		private readonly CallerAccess $callerAccess,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Attempts to retrieve the OpenRegister service from the container.
	 *
	 * @return object|null The OpenRegister service if available, null otherwise.
	 * @throws RuntimeException If the service is not available.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-22
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-38
	 */
	public function getObjectService(): ?object {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			// @var object $service
			$service = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$this->objectService = $service;
			return $this->objectService;
		}

		throw new RuntimeException('OpenRegister service is not available.');
	}//end getObjectService()

	/**
	 * Attempts to retrieve the Configuration service from the container.
	 *
	 * @return object|null The Configuration service if available, null otherwise.
	 * @throws RuntimeException If the service is not available.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-22
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-38
	 */
	public function getConfigurationService(): ?object {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			// @var object $configurationService
			$configurationService = $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
			return $configurationService;
		}

		throw new RuntimeException('Configuration service is not available.');
	}//end getConfigurationService()

	/**
	 * Attempts to retrieve the OpenRegister RegisterMapper from the container.
	 *
	 * @return object|null The RegisterMapper if available, null otherwise.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-22
	 */
	private function getRegisterMapper(): ?object {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			// @var object $registerMapper
			$registerMapper = $this->container->get('OCA\OpenRegister\Db\RegisterMapper');
			return $registerMapper;
		}

		return null;
	}//end getRegisterMapper()

	/**
	 * Attempts to retrieve the OpenRegister SchemaMapper from the container.
	 *
	 * @return object|null The SchemaMapper if available, null otherwise.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-22
	 */
	private function getSchemaMapper(): ?object {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			// @var object $schemaMapper
			$schemaMapper = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');
			return $schemaMapper;
		}

		return null;
	}//end getSchemaMapper()

	/**
	 * Enrich registers with full schema objects instead of just schema IDs.
	 *
	 * @param array $registers The registers to enrich.
	 * @param object|null $schemaMapper The SchemaMapper, or null.
	 *
	 * @return array Registers serialized as arrays with full schema objects.
	 */
	private function enrichRegistersWithSchemas(array $registers, ?object $schemaMapper): array {
		$result = [];
		foreach ($registers as $register) {
			// @psalm-suppress MixedMethodCall Register entity from OpenRegister.
			$registerArray = $register->jsonSerialize();
			$registerArray['schemas'] = $this->schemasOf(schemaIds: ($registerArray['schemas'] ?? []), schemaMapper: $schemaMapper);
			$result[] = $registerArray;
		}

		return $result;
	}//end enrichRegistersWithSchemas()

	/**
	 * The serialised schemas of a register; an id the mapper cannot find is left out.
	 *
	 * @param mixed       $schemaIds    The register's schema ids.
	 * @param object|null $schemaMapper OpenRegister's SchemaMapper, or null.
	 *
	 * @return array<int, array<string, mixed>> The schemas.
	 */
	private function schemasOf(mixed $schemaIds, object|null $schemaMapper): array {
		if ($schemaMapper === null || empty($schemaIds) === true) {
			return [];
		}

		$schemas = [];
		foreach ($schemaIds as $schemaId) {
			try {
				// @psalm-suppress MixedMethodCall SchemaMapper from OpenRegister.
				$schemas[] = $schemaMapper->find((int)$schemaId)->jsonSerialize();
			} catch (\Exception $e) {
				$this->logger->debug('Schema not found while enriching register', ['schemaId' => $schemaId, 'exception' => $e->getMessage()]);
			}
		}

		return $schemas;
	}//end schemasOf()

	/**
	 * Get current Larpinq settings.
	 *
	 * @return JSONResponse The settings response.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-20
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-21
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-22
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-23
	 */
	public function index(): JSONResponse {
		$isAdmin = $this->callerAccess->currentUserIsAdmin();
		$openRegisters = in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps());

		$data = [
			'openRegisters' => $openRegisters,
			'isAdmin' => $isAdmin,
			'availableRegisters' => $this->availableRegistersFor(isAdmin: $isAdmin, openRegisters: $openRegisters),
			'objectTypes' => self::OBJECT_TYPES,
		];

		if ($isAdmin === true) {
			$data['configuration'] = $this->settingsService->getSettings();
		}

		return new JSONResponse($data);
	}//end index()

	/**
	 * The registers an administrator may pick from; none for anyone else or without OpenRegister.
	 *
	 * @param bool $isAdmin       Whether the caller is an administrator.
	 * @param bool $openRegisters Whether OpenRegister is installed.
	 *
	 * @return array<int, array<string, mixed>> The registers with their schemas.
	 */
	private function availableRegistersFor(bool $isAdmin, bool $openRegisters): array {
		if ($isAdmin === false || $openRegisters === false) {
			return [];
		}

		return $this->loadRegisters();
	}//end availableRegistersFor()

	/**
	 * Every register with its schemas, read past RBAC and multitenancy; none when the read fails.
	 *
	 * @return array<int, array<string, mixed>> The registers with their schemas.
	 */
	private function loadRegisters(): array {
		try {
			$registerMapper = $this->getRegisterMapper();
			$schemaMapper = $this->getSchemaMapper();
			if ($registerMapper === null) {
				return [];
			}

			// @psalm-suppress MixedMethodCall RegisterMapper from OpenRegister.
			$registers = $registerMapper->findAll(_multitenancy: false);
			return $this->enrichRegistersWithSchemas(registers: $registers, schemaMapper: $schemaMapper);
		} catch (\Exception $e) {
			$this->logger->warning('Failed to load available registers for settings', ['exception' => $e->getMessage()]);
			return [];
		}
	}//end loadRegisters()

	/**
	 * Update Larpinq settings — the canonical write.
	 *
	 * This is the `settings#update` half of OpenRegister's canonical AppHost
	 * settings dialect ({@see \OCA\OpenRegister\AppHost\Controller\GenericSettingsControllerBase::update()}),
	 * reached over `PUT /api/settings`. Larpinq ships its own
	 * SettingsController, so `AppHost\Bootstrap::aliasControllerUnlessLeafDefinesIt()`
	 * never aliases the generic in and this leaf owes the method itself.
	 *
	 * The body is the one that used to live in {@see create()}: it hands the
	 * full request parameter bag to
	 * {@see \OCA\Larpinq\Service\SettingsService::updateSettings()}, which
	 * whitelists it against `SettingsService::CONFIG_KEYS` and writes the
	 * accepted string/int values to `IAppConfig` under the `larpinq` app id,
	 * then returns the re-read settings map. Nothing outside that whitelist is
	 * persisted, so PUT writes exactly what POST wrote.
	 *
	 * CSRF protection is required — this is a state-mutating admin write.
	 *
	 * Auth posture: no auth attribute, deliberately identical to {@see create()}.
	 * Nextcloud's default for an attribute-free controller method is "admin
	 * session required, CSRF token required", which is the posture this
	 * instance-wide configuration write needs. `@NoCSRFRequired` was removed
	 * from the write path to close the CSRF-forgery surface (closes #206) and
	 * is not reintroduced here. Net privilege change of this commit: zero.
	 *
	 * @auth admin-only Writes instance-wide larpinq configuration through
	 *       SettingsService::updateSettings(). Carries no auth attribute
	 *       deliberately: Nextcloud's default for an attribute-free controller
	 *       method is admin session + CSRF token, which is exactly this
	 *       posture. Pinned by SettingsControllerCsrfPostureTest.
	 *
	 * @return JSONResponse The updated settings response.
	 *
	 * @spec openspec/specs/settings-management-ui/spec.md#REQ-003
	 */
	public function update(): JSONResponse {
		try {
			$data = $this->request->getParams();
			$config = $this->settingsService->updateSettings(data: $data);

			return new JSONResponse(
				[
					'success' => true,
					'config' => $config,
				]
			);
		} catch (\Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}//end try

	}//end update()

	/**
	 * Legacy alias for {@see update()} — `POST /api/settings`.
	 *
	 * The canonical AppHost route table still ships `settings#create` for the
	 * pre-ADR-066 `index/create/load` dialect, and Larpinq's own frontend
	 * still POSTs to it (`src/store/modules/settings.js::saveSettings()` and
	 * `src/views/settings/Settings.vue`), so this route must stay reachable and
	 * must keep writing (ADR-029).
	 *
	 * The delegation is one-way and behaviour-preserving: the response payload
	 * is byte-identical to what this method returned before `update()` existed.
	 *
	 * CSRF protection is required — this is a state-mutating admin POST.
	 *
	 * Auth posture: unchanged. This method keeps its own (absent = Nextcloud
	 * default admin + CSRF) posture rather than inheriting anything from
	 * `update()`, because SecurityMiddleware only evaluates attributes on the
	 * DISPATCHED method — delegation in the body is invisible to it.
	 *
	 * The `NoCSRFRequired` annotation was dropped here for #206. It is spelled
	 * mid-sentence on purpose: Nextcloud's ControllerMethodReflector matches
	 * `/^\h+\*\h+@(?P<annotation>[A-Z]\w+)((?P<parameter>.*))?$/m`, so a line
	 * that BEGINS with the tag registers it as present no matter what the rest
	 * of the sentence says — which is how #206 stayed open here for months.
	 *
	 * @auth admin-only Writes instance-wide larpinq configuration through
	 *       SettingsService::updateSettings(). Carries no auth attribute
	 *       deliberately: Nextcloud's default for an attribute-free controller
	 *       method is admin session + CSRF token, which is exactly this
	 *       posture. Pinned by SettingsControllerCsrfPostureTest.
	 *
	 * @return JSONResponse The updated settings response.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-24
	 * @spec openspec/specs/settings-management-ui/spec.md#REQ-003
	 */
	public function create(): JSONResponse {
		return $this->update();
	}//end create()

	/**
	 * Re-import the Larpinq configuration from the JSON file.
	 *
	 * CSRF protection is required — this is a state-mutating admin POST.
	 *
	 * The `NoCSRFRequired` annotation was dropped here for #206, and is spelled
	 * mid-sentence for the reason given on {@see create()}: a docblock line
	 * that begins with the tag re-registers it.
	 *
	 * @auth admin-only Re-imports the whole larpinq register/schema
	 *       configuration from disk. Carries no auth attribute deliberately:
	 *       Nextcloud's default for an attribute-free controller method is
	 *       admin session + CSRF token, which is exactly this posture. Pinned
	 *       by SettingsControllerCsrfPostureTest.
	 *
	 * @return JSONResponse The re-import result.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-25
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-26
	 */
	public function reimport(): JSONResponse {
		try {
			$result = $this->settingsService->reloadSettings();

			return new JSONResponse($this->reimportBody(result: $result));
		} catch (\Exception $e) {
			return new JSONResponse(
				[
					'success' => false,
					'message' => $e->getMessage(),
				],
				500
			);
		}//end try

	}//end reimport()

	/**
	 * The success body of a re-import: the settings and the counts it loaded.
	 *
	 * @param array<string, mixed> $result What the reload returned.
	 *
	 * @return array<string, mixed> The body.
	 */
	private function reimportBody(array $result): array {
		return [
			'success' => true,
			'message' => 'Configuration re-imported successfully',
			'config' => $this->settingsService->getSettings(),
			'result' => [
				'registers' => count((array)($result['registers'] ?? [])),
				'schemas' => count((array)($result['schemas'] ?? [])),
			],
		];
	}//end reimportBody()

	/**
	 * Canonical AppHost alias for {@see reimport()}.
	 *
	 * `OpenRegister\AppHost\Routes::standard()` declares `settings#load`, and the
	 * local fallback in appinfo/routes.php reproduces it, so the route existed
	 * here with no method behind it: every POST to /api/settings/load was a
	 * dispatch-time 500. Pinned by CanonicalSettingsRouteContractTest, which is
	 * what caught it.
	 *
	 * larpinq spells the same operation `reimport()`, so this delegates rather
	 * than duplicating it, the way {@see create()} delegates to {@see update()}.
	 * The four sibling apps that already carry `load()` do the same force
	 * re-import.
	 *
	 * @auth admin-only Same posture as reimport(): no auth attribute, so
	 *       Nextcloud's default of admin session + CSRF token applies. Pinned by
	 *       SettingsControllerCsrfPostureTest.
	 *
	 * @return JSONResponse The re-import result.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-25
	 */
	public function load(): JSONResponse {
		return $this->reimport();
	}//end load()
}//end class
