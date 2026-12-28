<?php

/**
 * Larpinq admin settings implementation.
 *
 * @category  Settings
 * @package   OCA\Larpinq\Settings
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2024 Ruben Linde
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://larpingapp.com
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-17
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-19
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Settings;

use OCA\Larpinq\Support\AppIdentity;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\Settings\IDelegatedSettings;

/**
 * Admin settings form for the Larpinq application.
 *
 * Implements IDelegatedSettings so #[AuthorizedAdminSetting(LarpinqAdmin::class)]
 * on the SetupController can gate the first-time setup endpoints to admins
 * (IDelegatedSettings extends ISettings; the attribute requires the delegated
 * interface).
 *
 * @psalm-suppress UnusedClass Registered in appinfo/info.xml as admin settings.
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-17
 */
class LarpinqAdmin implements IDelegatedSettings {
	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param IInitialState $initialState The initial state service.
	 */
	public function __construct(
		private IAppManager $appManager,
		private IInitialState $initialState,
	) {
	}//end __construct()

	/**
	 * Get the admin settings form.
	 *
	 * @return TemplateResponse The settings form template.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-19
	 */
	#[\Override]
	public function getForm(): TemplateResponse {
		$version = $this->appManager->getAppVersion(appId: AppIdentity::APP_ID);

		$this->initialState->provideInitialState('version', $version);

		return new TemplateResponse(
			AppIdentity::APP_ID,
			'settings/admin',
			[]
		);
	}//end getForm()

	/**
	 * Get the settings section ID.
	 *
	 * @return string The section ID.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-17
	 */
	#[\Override]
	public function getSection(): string {
		return AppIdentity::APP_ID;
	}//end getSection()

	/**
	 * Get the settings priority.
	 *
	 * @return int The priority.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-17
	 */
	#[\Override]
	public function getPriority(): int {
		return 10;
	}//end getPriority()

	/**
	 * Human-readable name of the delegated settings section.
	 *
	 * @return string|null The section name, or null to use the section default.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-17
	 */
	#[\Override]
	public function getName(): ?string {
		return null;
	}//end getName()

	/**
	 * App-config keys an authorized (delegated) admin may manage.
	 *
	 * @return array<string, string[]> Map of appId to allowed config keys.
	 *
	 * @spec exclude IDelegatedSettings contract method for the setup-wizard admin gate (ADR-042).
	 */
	#[\Override]
	public function getAuthorizedAppConfig(): array {
		return [];
	}//end getAuthorizedAppConfig()
}//end class
