<?php

/**
 * Larpinq PreferencesController.
 *
 * Generic per-user key/value preferences, backed by Nextcloud IConfig
 * user values. Used by shared @conduction/nextcloud-vue widgets (e.g.
 * CnSupportDialog's "seen" flag) that need to persist a small per-user
 * UI flag cross-device without a bespoke endpoint per feature.
 *
 * @category Controller
 * @package  OCA\Larpinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/larpinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Controller;

use OCA\Larpinq\Support\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Per-user preferences controller.
 *
 * @spec openspec/changes/retrofit-2026-05-26-preferences-api/tasks.md#task-1
 */
class PreferencesController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param IConfig $config The Nextcloud config (user values).
	 * @param IUserSession $userSession The user session.
	 */
	public function __construct(
		IRequest $request,
		private readonly IConfig $config,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Read a per-user preference value.
	 *
	 * @param string $key The preference key (kebab/alphanumeric).
	 *
	 * @return JSONResponse `{value: string|null}`.
	 *
	 * @spec openspec/changes/retrofit-2026-05-26-preferences-api/tasks.md#task-1
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function getPreference(string $key): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return $this->notSignedIn();
		}

		$configKey = $this->configKeyFor(key: $key);
		if ($configKey === '') {
			return $this->invalidKey();
		}

		return new JSONResponse(data: ['value' => $this->storedValue(uid: $uid, configKey: $configKey)]);
	}//end getPreference()

	/**
	 * The value a user stored under a preference key.
	 *
	 * @param string $uid       The user.
	 * @param string $configKey The app config key of the preference.
	 *
	 * @return string|null The value; null when nothing is stored.
	 */
	private function storedValue(string $uid, string $configKey): ?string {
		$value = $this->config->getUserValue(
			userId: $uid,
			appName: AppIdentity::APP_ID,
			key: $configKey,
			default: ''
		);
		if ($value === '') {
			return null;
		}

		return $value;
	}//end storedValue()

	/**
	 * Write a per-user preference value. An empty value clears it.
	 *
	 * CSRF protection is required — this is a state-mutating PUT endpoint.
	 * Note: @NoCSRFRequired removed to close the CSRF-forgery surface (closes #213).
	 *
	 * @param string $key The preference key (kebab/alphanumeric).
	 * @param string $value The value to store (empty string clears it).
	 *
	 * @return JSONResponse `{value: string|null}`.
	 *
	 * @spec openspec/changes/retrofit-2026-05-26-preferences-api/tasks.md#task-2
	 *
	 * @NoAdminRequired
	 */
	public function setPreference(string $key, string $value = ''): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return $this->notSignedIn();
		}

		$configKey = $this->configKeyFor(key: $key);
		if ($configKey === '') {
			return $this->invalidKey();
		}

		return new JSONResponse(data: ['value' => $this->store(uid: $uid, configKey: $configKey, value: $value)]);
	}//end setPreference()

	/**
	 * Store the preference, or clear it for an empty value.
	 *
	 * @param string $uid The signed-in user.
	 * @param string $configKey The sanitised config key.
	 * @param string $value The value; empty clears it.
	 *
	 * @return string|null The stored value, null when cleared.
	 */
	private function store(string $uid, string $configKey, string $value): ?string {
		if ($value === '') {
			$this->config->deleteUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: $configKey);
			return null;
		}

		$this->config->setUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: $configKey, value: $value);
		return $value;
	}//end store()

	/**
	 * The 401 for a request without a signed-in user.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function notSignedIn(): JSONResponse {
		return new JSONResponse(data: ['message' => 'Not logged in'], statusCode: Http::STATUS_UNAUTHORIZED);
	}//end notSignedIn()

	/**
	 * The 400 for a key that sanitises to nothing.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function invalidKey(): JSONResponse {
		return new JSONResponse(data: ['message' => 'Invalid key'], statusCode: Http::STATUS_BAD_REQUEST);
	}//end invalidKey()

	/**
	 * The IConfig key a preference key maps to: `pref_` plus the sanitised key, or '' when nothing safe remains.
	 *
	 * @param string $key The raw preference key.
	 *
	 * @return string The config key, or ''.
	 */
	private function configKeyFor(string $key): string {
		$safeKey = $this->sanitizeKey(key: $key);
		if ($safeKey === '') {
			return '';
		}

		return 'pref_' . $safeKey;
	}//end configKeyFor()

	/**
	 * Restrict keys to a safe charset so callers cannot reach arbitrary
	 * IConfig user values outside the `pref_` namespace.
	 *
	 * @param string $key The raw key.
	 *
	 * @return string The sanitised key, or '' when nothing safe remains.
	 */
	private function sanitizeKey(string $key): string {
		$safe = preg_replace(pattern: '/[^a-z0-9-]/', replacement: '', subject: strtolower($key));
		return substr((string)$safe, offset: 0, length: 59);
	}//end sanitizeKey()
}//end class
