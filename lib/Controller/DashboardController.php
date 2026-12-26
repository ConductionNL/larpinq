<?php

/**
 * Dashboard controller for Larpinq
 *
 * @category Controller
 * @package  OCA\Larpinq\Controller
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-98
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-99
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-100
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-101
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Controller;

use OCA\Larpinq\Support\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IConfig;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Dashboard controller for Larpinq main page
 *
 * @category  Controller
 * @package   OCA\Larpinq\Controller
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2024 Ruben Linde
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @psalm-suppress UnusedClass Instantiated by Nextcloud routing (appinfo/routes.php).
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-98
 */
class DashboardController extends Controller {

	/**
	 * The walkthrough's `completionConfigKey` in `src/manifest.json`; its progress is this key plus `-progress`.
	 *
	 * @var string
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_completed_version';
	/**
	 * Constructor for DashboardController
	 *
	 * @param IRequest $request HTTP request object
	 * @param IInitialState $initialState The initial state handed to the frontend
	 * @param CallerAccess $callerAccess The signed-in caller and the game master check
	 * @param IConfig       $config       The per-user preferences store
	 * @param ContainerInterface|null $container Resolves the setup controller only when the page renders
	 */
	public function __construct(
		IRequest $request,
		private readonly IInitialState $initialState,
		private readonly CallerAccess $callerAccess,
		private readonly IConfig $config,
		private readonly ?ContainerInterface $container = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * This returns the template of the main app's page
	 * It adds some data to the template (app version)
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return TemplateResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-98
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-99
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-100
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-101
	 * @spec openspec/specs/data-portability/spec.md
	 * @spec openspec/specs/setting-management/spec.md
	 */
	public function page(): TemplateResponse {
		// The frontend offers the imports to game masters too: the larpinq
		// register grants them `manage`, which OpenRegister's import asks for.
		$this->initialState->provideInitialState('isGameMaster', $this->isGameMaster());
		// The world the user last chose, so lists are narrowed before their
		// first fetch; the frontend falls back to all worlds when it is gone.
		$this->initialState->provideInitialState('activeWorld', $this->activeWorld());
		// The two walkthrough preferences the shell reads on every page travel
		// with it, so that boot burst loses two requests (filinq#2644).
		// Speed: an administrator's page carries the setup status, so the shell skips GET /api/setup/status.
		if ($this->container !== null) {
			$this->initialState->provideLazyInitialState('setup_status', fn (): ?array => $this->setupStatusPayload());
		}

		$this->initialState->provideLazyInitialState('walkthrough_preferences', fn (): array => $this->walkthroughPreferences());
		// Every stored preference travels too (`user_preferences`): nextcloud-vue
		// answers the saved-view menu and each list's columns from it.
		$this->initialState->provideLazyInitialState('user_preferences', fn (): ?array => $this->userPreferences());

		return new TemplateResponse(
			AppIdentity::APP_ID,
			'index',
			[]
		);
	}//end page()

	/**
	 * Serve the SPA for deep links (Vue history mode). Delegates to {@see page()}.
	 *
	 * Without this the server has no handler for `/apps/larpinq/<route>`, so a
	 * deep link or a RELOAD on any sub-path 404s before the SPA ever loads —
	 * which is why this app was the one of the seven still unable to move off
	 * hash routing. Measured before this change: /apps/larpinq/characters and
	 * /events both returned 404, while every other hash-mode app answered 200.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return TemplateResponse
	 *
	 * @spec exclude Vue history-mode fallback — delegates to page(); pure framework plumbing, no domain logic.
	 */
	public function catchAll(): TemplateResponse {
		return $this->page();
	}//end catchAll()

	/**
	 * The document `GET /api/setup/status` answers an administrator, or null for anyone else or on failure.
	 *
	 * Only a full administrator gets it; anyone else, a delegated admin included, is left to ask the endpoint,
	 * which decides. Null also means the shell asks, so a page never fails on it.
	 *
	 * @return array<string, mixed>|null The status document, or null.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function setupStatusPayload(): ?array {
		try {
			$user = $this->callerAccess->user();
			if ($user === null || $this->callerAccess->isAdmin(uid: $user->getUID()) !== true) {
				return null;
			}

			$response = $this->container?->get(SetupController::class)->status();
		} catch (Throwable) {
			return null;
		}

		return $this->okPayload(response: $response);
	}//end setupStatusPayload()

	/**
	 * The array body of a 200 response, or null for anything else.
	 *
	 * @param mixed $response The controller response, or null.
	 *
	 * @return array<string, mixed>|null The body, or null.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function okPayload(mixed $response): ?array {
		if ($response === null || $response->getStatus() !== Http::STATUS_OK) {
			return null;
		}

		$data = $response->getData();
		if (is_array($data) === false) {
			return null;
		}

		return $data;
	}//end okPayload()

	/**
	 * The signed-in user's active world, stored by the preferences API under
	 * `active-world`; an empty string means all worlds.
	 *
	 * @return string The world UUID, or ''.
	 *
	 * @spec openspec/specs/setting-management/spec.md
	 */
	private function activeWorld(): string {
		$user = $this->callerAccess->user();
		if ($user === null) {
			return '';
		}

		return (string)$this->config->getUserValue(
			userId: $user->getUID(),
			appName: AppIdentity::APP_ID,
			key: 'pref_active-world',
			default: ''
		);
	}//end activeWorld()

	/**
	 * Whether the signed-in user is a game master (the group, or an admin).
	 *
	 * @return bool True for a game master or admin.
	 *
	 * @spec openspec/specs/data-portability/spec.md
	 */
	private function isGameMaster(): bool {
		$user = $this->callerAccess->user();
		if ($user === null) {
			return false;
		}

		return $this->callerAccess->isGameMasterOrAdmin(uid: $user->getUID());
	}//end isGameMaster()

	/**
	 * The two walkthrough preferences the shell reads on every page, or an empty list without a caller.
	 *
	 * The CnAppRoot of nextcloud-vue reads `walkthrough_preferences` (`{seen,
	 * progress}`, each the stored value or null) before it asks `GET
	 * /api/preferences/{key}` for them. Each is the user value
	 * PreferencesController keeps: `pref_` plus the key in lower case with only
	 * a-z, 0-9 and `-` kept. An empty list is not an object, so the shell asks
	 * the endpoint as before.
	 *
	 * @return array{seen?: string|null, progress?: string|null} The preferences, or an empty list.
	 *
	 * @spec openspec/specs/preferences-api/spec.md
	 */
	private function walkthroughPreferences(): array {
		$user = $this->callerAccess->user();
		if ($user === null) {
			return [];
		}

		return [
			'seen'     => $this->preference(uid: $user->getUID(), key: self::WALKTHROUGH_KEY),
			'progress' => $this->preference(uid: $user->getUID(), key: self::WALKTHROUGH_KEY.'-progress'),
		];
	}//end walkthroughPreferences()

	/**
	 * A user's stored preference, under the key the preferences endpoint stores it.
	 *
	 * @param string $uid The user.
	 * @param string $key The preference key.
	 *
	 * @return string|null The value; null when nothing is stored.
	 */
	private function preference(string $uid, string $key): ?string {
		$safeKey = substr((string)preg_replace(pattern: '/[^a-z0-9-]/', replacement: '', subject: strtolower($key)), offset: 0, length: 59);
		$value   = (string)$this->config->getUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: 'pref_'.$safeKey, default: '');
		if ($value === '') {
			return null;
		}

		return $value;
	}//end preference()

	/**
	 * Every preference the signed-in user stored, as nextcloud-vue reads them from the page, or null without a caller.
	 *
	 * `{values: {<stored key>: <value>}}` with each key as PreferencesController
	 * stores it (`pref_` stripped); a key never set is absent, which reads as
	 * `{value: null}`. `values` is always a JSON object, so the library answers
	 * from it.
	 *
	 * @return array{values: object}|null The carried preferences, or null.
	 *
	 * @spec openspec/specs/preferences-api/spec.md
	 */
	private function userPreferences(): ?array {
		$user = $this->callerAccess->user();
		if ($user === null) {
			return null;
		}

		return ['values' => (object)$this->storedPreferences(uid: $user->getUID())];
	}//end userPreferences()

	/**
	 * The user's set preferences, by key with `pref_` stripped; empty values left out.
	 *
	 * @param string $uid The user id.
	 *
	 * @return array<string, string> The preferences.
	 *
	 * @spec openspec/specs/preferences-api/spec.md
	 */
	private function storedPreferences(string $uid): array {
		$values = [];
		foreach ($this->config->getUserKeys(userId: $uid, appName: AppIdentity::APP_ID) as $stored) {
			$value = (string)$this->config->getUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: $stored, default: '');
			if (str_starts_with($stored, 'pref_') === true && strlen($stored) > 5 && $value !== '') {
				$values[substr($stored, offset: 5)] = $value;
			}
		}

		return $values;
	}//end storedPreferences()
}//end class
