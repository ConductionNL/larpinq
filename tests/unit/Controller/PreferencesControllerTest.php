<?php

/**
 * Tests for the per-user preferences controller.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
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

namespace OCA\Larpinq\Tests\Unit\Controller;

use OCA\Larpinq\Controller\PreferencesController;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PreferencesControllerTest extends TestCase {

	private IConfig&MockObject $config;

	protected function setUp(): void {
		$this->config = $this->createMock(IConfig::class);
	}

	private function controller(?string $uid): PreferencesController {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new PreferencesController($this->createMock(IRequest::class), $this->config, $session);
	}

	/**
	 * @spec openspec/specs/preferences-api/spec.md#scenario-unauthenticated-read-rejected
	 */
	public function testWithoutASessionTheReadIsRefusedAndNothingIsConsulted(): void {
		$this->config->expects(self::never())->method('getUserValue');

		$response = $this->controller(null)->getPreference('seen');

		self::assertSame(401, $response->getStatus());
		self::assertSame(['message' => 'Not logged in'], $response->getData());
	}

	public function testWithoutASessionTheWriteIsRefusedAndNothingIsStored(): void {
		$this->config->expects(self::never())->method('setUserValue');
		$this->config->expects(self::never())->method('deleteUserValue');

		self::assertSame(401, $this->controller(null)->setPreference('seen', 'yes')->getStatus());
	}

	/**
	 * @spec openspec/specs/preferences-api/spec.md#scenario-key-is-sanitized
	 */
	public function testAnUnsafeKeyIsReducedToItsSafeCharactersInThePrefNamespace(): void {
		$this->config->expects(self::once())->method('getUserValue')
			->with('anna', 'larpinq', 'pref_supportdialog-seen', '')
			->willReturn('yes');

		$response = $this->controller('anna')->getPreference('../Support_Dialog-Seen!');

		self::assertSame(200, $response->getStatus());
		self::assertSame(['value' => 'yes'], $response->getData());
	}

	public function testAKeyWithNothingSafeLeftIsRefused(): void {
		$this->config->expects(self::never())->method('getUserValue');
		$this->config->expects(self::never())->method('setUserValue');

		self::assertSame(400, $this->controller('anna')->getPreference('_!/.')->getStatus());
		self::assertSame(400, $this->controller('anna')->setPreference('___', 'x')->getStatus());
	}

	public function testAKeyIsCutAtFiftyNineCharacters(): void {
		$this->config->expects(self::once())->method('getUserValue')
			->with('anna', 'larpinq', 'pref_' . str_repeat('a', 59), '')
			->willReturn('');

		$this->controller('anna')->getPreference(str_repeat('a', 80));
	}

	public function testAStoredValueIsReturnedAndNothingStoredReadsNull(): void {
		$this->config->method('getUserValue')->willReturnOnConsecutiveCalls('dark', '');
		$controller = $this->controller('anna');

		self::assertSame(['value' => 'dark'], $controller->getPreference('theme')->getData());
		self::assertSame(['value' => null], $controller->getPreference('theme')->getData());
	}

	public function testAValueIsStoredForTheSignedInUserOnly(): void {
		$this->config->expects(self::once())->method('setUserValue')->with('anna', 'larpinq', 'pref_theme', 'dark');
		$this->config->expects(self::never())->method('deleteUserValue');

		$response = $this->controller('anna')->setPreference('Theme', 'dark');

		self::assertSame(200, $response->getStatus());
		self::assertSame(['value' => 'dark'], $response->getData());
	}

	/**
	 * @spec openspec/specs/preferences-api/spec.md#scenario-empty-value-clears-the-preference
	 */
	public function testAnEmptyValueDeletesThePreferenceAndReturnsNull(): void {
		$this->config->expects(self::once())->method('deleteUserValue')->with('anna', 'larpinq', 'pref_theme');
		$this->config->expects(self::never())->method('setUserValue');

		$response = $this->controller('anna')->setPreference('theme', '');

		self::assertSame(['value' => null], $response->getData());
	}
}
