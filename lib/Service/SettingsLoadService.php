<?php

/**
 * Larpinq SettingsLoadService.
 *
 * Service for loading and importing Larpinq configuration from JSON into OpenRegister.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2024 Ruben Linde
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://larpingapp.com
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-27
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-28
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-29
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-30
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-31
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-32
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Support\AppIdentity;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Service for loading and importing Larpinq configuration.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @psalm-suppress UnusedProperty Container used in getConfigurationService().
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-27
 */
class SettingsLoadService {

	/**
	 * Map of Larpinq object type to its OpenRegister schema slug.
	 *
	 * The object type is Larpinq's internal key — it drives the
	 * `{type}_schema` / `{type}_register` IAppConfig keys read at runtime by
	 * RegisterObjectFetcher AND the frontend object-type used by the SPA. The
	 * schema slug is what OpenRegister stores and resolves by.
	 *
	 * Most types map identity (type === slug). Two are deliberately namespaced:
	 * `item` and `event` are extremely common slugs that OpenRegister matches
	 * GLOBALLY (ImportHandler::importSchema looks up an existing schema by slug
	 * with `_multitenancy: false` and no application scope). On a shared
	 * instance another app's `item`/`event` schema is created first, so the
	 * bare-slug import bound Larpinq's `item_schema` to a foreign schema
	 * (e.g. Scholiq's QTI "Item", which hard-fails RPG item creation with a
	 * 400). Namespacing the slug to `larping_item` / `larping_event` makes
	 * Larpinq own its schema regardless of import order or instance state,
	 * while the `item` / `event` object-type keys (and `item_schema` /
	 * `event_schema` config keys) stay unchanged for the runtime + frontend.
	 * Closes the item-schema-collision bug.
	 *
	 * @var array<string, string>
	 */
	private const OBJECT_TYPE_SCHEMA_SLUGS = [
		'character' => 'character',
		'player' => 'player',
		'ability' => 'ability',
		'skill' => 'larping_skill',
		'item' => 'larping_item',
		'condition' => 'condition',
		'effect' => 'effect',
		'event' => 'larping_event',
		'setting' => 'setting',
		'attendance' => 'larping_attendance',
		'staffinvite' => 'larping_staff_invite',
		'lorepage' => 'larping_lore_page',
		'characterfield' => 'larping_character_field',
		'faction' => 'larping_faction',
		'factionmember' => 'larping_faction_member',
		'relationship' => 'larping_relationship',
		'characterbuild' => 'larping_character_build',
		'xpaward' => 'xpAward',
		'castingpreference' => 'larping_casting_preference',
		'crewrole' => 'larping_crew_role',
		'crewassignment' => 'larping_crew_assignment',
		'registration' => 'larping_registration',
		'tickettype' => 'larping_ticket_type',
		'registrationoption' => 'larping_registration_option',
		'accesscode' => 'larping_access_code',
		'skilllist' => 'larping_skill_list',
		'eventcarerecord' => 'larping_event_care_record',
		'eventmessage' => 'larping_event_message',
		'helpquestion' => 'larping_help_question',
		'helpmessage' => 'larping_help_message',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param IAppManager $appManager The app manager.
	 * @param ContainerInterface $container The container.
	 * @param SettingsMapBuilder $mapBuilder The map builder.
	 * @param ConfigFileLoaderService $fileLoader The file loader.
	 *
	 * @return void
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IAppManager $appManager,
		// @psalm-suppress UnusedProperty Used in getConfigurationService().
		private readonly ContainerInterface $container,
		private readonly SettingsMapBuilder $mapBuilder,
		private readonly ConfigFileLoaderService $fileLoader,
	) {

	}//end __construct()

	/**
	 * Load settings by importing the register JSON via ConfigurationService.
	 *
	 * Version-gated: OpenRegister skips the import when the recorded version
	 * already matches. Use reloadSettings() to re-import unconditionally.
	 *
	 * @return array The import result.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-27
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-28
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-29
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-30
	 */
	public function loadSettings(): array {
		return $this->importRegister(force: false);
	}//end loadSettings()

	/**
	 * Re-import the register JSON unconditionally, bypassing the version gate.
	 *
	 * @return array The import result.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-27
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-28
	 */
	public function reloadSettings(): array {
		return $this->importRegister(force: true);
	}//end reloadSettings()

	/**
	 * Import the register JSON via OpenRegister's ConfigurationService.
	 *
	 * Shared implementation behind loadSettings()/reloadSettings(); $force has
	 * no default, so it is always an explicit decision at the call site.
	 *
	 * @param bool $force Whether to bypass the version gate and re-import.
	 *
	 * @return array The import result.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-29
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-30
	 */
	private function importRegister(bool $force): array {
		$data = $this->fileLoader->loadConfigurationFile();
		$data = $this->fileLoader->ensureSourceType(data: $data);

		$configurationService = $this->getConfigurationService();
		$currentAppVersion = $this->importVersion();

		// @psalm-suppress MixedMethodCall ConfigurationService is from OpenRegister.
		// @var array $result
		$result = (new OpenRegisterAppImport())->run(
			importer: $configurationService,
			import: ['appId' => AppIdentity::APP_ID, 'data' => $data, 'version' => $currentAppVersion, 'force' => $force]
		);

		$this->updateObjectTypeConfiguration(importResult: $result);

		return $result;
	}//end importRegister()

	/**
	 * Update IAppConfig with imported register and schema IDs.
	 *
	 * @param array $importResult The import result from ConfigurationService.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-31
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-32
	 */
	private function updateObjectTypeConfiguration(array $importResult): void {
		// @var array $schemas
		$schemas = $importResult['schemas'] ?? [];
		$schemaMap = $this->mapBuilder->buildSchemaSlugMap(
			schemas: $schemas
		);

		// @var array $registers
		$registers = $importResult['registers'] ?? [];

		// @var string|int|null $registerId
		$registerId = $this->mapBuilder->findRegisterIdBySlug(
			registers: $registers
		);

		if ($registerId !== null) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, 'register', (string)$registerId);
		}

		$this->pointObjectTypes(schemaMap: $schemaMap, registerId: $registerId);

	}//end updateObjectTypeConfiguration()

	/**
	 * The version the register is imported under.
	 *
	 * ADR-037: fold the merged register-fragment signature into the import
	 * version so OpenRegister's version-gated import re-runs whenever any
	 * lib/Settings/register.d/*.json fragment changes.
	 *
	 * @return string The app version, with the fragment signature when there are fragments.
	 */
	private function importVersion(): string {
		$version = $this->appManager->getAppVersion(AppIdentity::APP_ID);
		$fragmentSignature = $this->fileLoader->getFragmentSignature();
		if ($fragmentSignature !== '') {
			$version .= '+frag.' . $fragmentSignature;
		}

		return $version;
	}//end importVersion()

	/**
	 * Point every object type whose schema was imported at that schema and register.
	 *
	 * @param array<string, mixed> $schemaMap  The imported schema ids by slug.
	 * @param string|int|null      $registerId The imported register's id, or null.
	 *
	 * @return void
	 */
	private function pointObjectTypes(array $schemaMap, string|int|null $registerId): void {
		foreach (self::OBJECT_TYPE_SCHEMA_SLUGS as $objectType => $schemaSlug) {
			// `isset()` is already false for null — the `!== null` this
			// replaces was unreachable.
			if (isset($schemaMap[$schemaSlug]) === true) {
				$this->appConfig->setValueString(AppIdentity::APP_ID, "{$objectType}_schema", (string)$schemaMap[$schemaSlug]);
				$this->appConfig->setValueString(AppIdentity::APP_ID, "{$objectType}_source", 'openregister');
				if ($registerId !== null) {
					$this->appConfig->setValueString(AppIdentity::APP_ID, "{$objectType}_register", (string)$registerId);
				}
			}
		}

	}//end pointObjectTypes()

	/**
	 * Get the OpenRegister ConfigurationService via the container.
	 *
	 * Mirrors the OR-availability guard in SettingsController::getConfigurationService
	 * so that a missing openregister app produces a clean RuntimeException rather
	 * than an opaque container-not-found error. Closes #214.
	 *
	 * @return object The configuration service.
	 *
	 * @throws \RuntimeException If OpenRegister is not installed.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-27
	 */
	private function getConfigurationService(): object {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === false) {
			throw new RuntimeException('Configuration service is not available.');
		}

		// @var object $service
		$service = $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
		return $service;
	}//end getConfigurationService()
}//end class
