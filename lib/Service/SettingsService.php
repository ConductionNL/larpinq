<?php

/**
 * Larpinq SettingsService.
 *
 * Service for managing Larpinq application settings and configuration.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2024 Ruben Linde
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://larpingapp.com
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-4
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-23
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-24
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Larpinq\Support\AppIdentity;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Service for managing Larpinq settings.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-23
 */
class SettingsService implements SettingsServiceInterface {

	/**
	 * Configuration keys that the settings UI reads and writes.
	 *
	 * Must match the full set written by SettingsLoadService::updateObjectTypeConfiguration
	 * AND read at runtime by RegisterObjectFetcher::getMapper (i.e. {slug}_register and
	 * {slug}_schema for every object type). Without this alignment, the settings UI only
	 * persists a subset of keys, leaving {slug}_register stale after a UI edit. Closes #210.
	 *
	 * @var string[]
	 */
	private const CONFIG_KEYS = [
		'register',
		'character_schema',
		'character_register',
		'character_source',
		'player_schema',
		'player_register',
		'player_source',
		'ability_schema',
		'ability_register',
		'ability_source',
		'skill_schema',
		'skill_register',
		'skill_source',
		'item_schema',
		'item_register',
		'item_source',
		'condition_schema',
		'condition_register',
		'condition_source',
		'effect_schema',
		'effect_register',
		'effect_source',
		'event_schema',
		'event_register',
		'event_source',
		'setting_schema',
		'setting_register',
		'setting_source',
		'attendance_schema',
		'attendance_register',
		'attendance_source',
		'staffinvite_schema',
		'staffinvite_register',
		'staffinvite_source',
		'lorepage_schema',
		'lorepage_register',
		'lorepage_source',
		'characterfield_schema',
		'characterfield_register',
		'characterfield_source',
		'faction_schema',
		'faction_register',
		'faction_source',
		'factionmember_schema',
		'factionmember_register',
		'factionmember_source',
		'relationship_schema',
		'relationship_register',
		'relationship_source',
		'characterbuild_schema',
		'characterbuild_register',
		'characterbuild_source',
		'xpaward_schema',
		'xpaward_register',
		'xpaward_source',
		'registration_schema',
		'registration_register',
		'registration_source',
		'tickettype_schema',
		'tickettype_register',
		'tickettype_source',
		'registrationoption_schema',
		'registrationoption_register',
		'registrationoption_source',
		'accesscode_schema',
		'accesscode_register',
		'accesscode_source',
		'castingpreference_schema',
		'castingpreference_register',
		'castingpreference_source',
		'crewrole_schema',
		'crewrole_register',
		'crewrole_source',
		'crewassignment_schema',
		'crewassignment_register',
		'crewassignment_source',
		'eventcarerecord_schema',
		'eventcarerecord_register',
		'eventcarerecord_source',
		'eventmessage_schema',
		'eventmessage_register',
		'eventmessage_source',
		'helpquestion_schema',
		'helpquestion_register',
		'helpquestion_source',
		'helpmessage_schema',
		'helpmessage_register',
		'helpmessage_source',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param SettingsLoadService $settingsLoadService The settings load service.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly SettingsLoadService $settingsLoadService,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Get all Larpinq settings.
	 *
	 * @return array The settings as key-value pairs.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-23
	 */
	#[\Override]
	public function getSettings(): array {
		$config = [];
		foreach (self::CONFIG_KEYS as $key) {
			$config[$key] = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
		}

		return $config;
	}//end getSettings()

	/**
	 * Update Larpinq settings with the given data.
	 *
	 * @param array $data The settings data to update.
	 *
	 * @return array The updated settings.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-24
	 */
	#[\Override]
	public function updateSettings(array $data): array {
		foreach (self::CONFIG_KEYS as $key) {
			if (isset($data[$key]) === true
				&& (is_string($data[$key]) === true || is_int($data[$key]) === true)
			) {
				$this->appConfig->setValueString(AppIdentity::APP_ID, $key, (string)$data[$key]);
			}
		}

		$this->logger->info('Larpinq settings updated', ['keys' => array_keys($data)]);

		return $this->getSettings();
	}//end updateSettings()

	/**
	 * Load settings by importing the register JSON via ConfigurationService.
	 * Delegates to SettingsLoadService.
	 *
	 * Version-gated: the import is skipped when the recorded version already
	 * matches. Use reloadSettings() to re-import unconditionally.
	 *
	 * @return array The import result.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-4
	 */
	#[\Override]
	public function loadSettings(): array {
		return $this->settingsLoadService->loadSettings();
	}//end loadSettings()

	/**
	 * Re-import the register JSON unconditionally, bypassing the version gate.
	 * Delegates to SettingsLoadService.
	 *
	 * @return array The import result.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-4
	 */
	#[\Override]
	public function reloadSettings(): array {
		return $this->settingsLoadService->reloadSettings();
	}//end reloadSettings()

	/**
	 * Get a config value by key.
	 *
	 * @param string $key The config key.
	 * @param string $default The default value.
	 *
	 * @return string The config value.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Public API for reading individual config values.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-23
	 */
	public function getConfigValue(string $key, string $default = ''): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, $key, $default);
	}//end getConfigValue()

	/**
	 * Set a config value by key.
	 *
	 * @param string $key The config key.
	 * @param string $value The config value.
	 *
	 * @return void
	 *
	 * @psalm-suppress PossiblyUnusedMethod Public API for writing individual config values.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-23
	 */
	public function setConfigValue(string $key, string $value): void {
		$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $value);

	}//end setConfigValue()
}//end class
