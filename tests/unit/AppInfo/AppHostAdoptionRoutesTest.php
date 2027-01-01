<?php

/**
 * Tests for the route scenarios of apphost-adoption: the fallback table without OpenRegister
 * and the routes that keep resolving to Larpinq's own controllers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/apphost-adoption/spec.md#scenario-without-openregister-the-endpoints-are-not-advertised
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

class AppHostAdoptionRoutesTest extends TestCase {
	/**
	 * The route entries, as Nextcloud registers them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $routes = [];

	/**
	 * Evaluate the real route table. OpenRegister is not loaded in the unit suite, so this is
	 * the local fallback table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->assertFalse(
			condition: class_exists(class: 'OCA\OpenRegister\AppHost\Routes'),
			message: 'The fallback table is only built without OpenRegister.'
		);
		$table = include __DIR__ . '/../../../appinfo/routes.php';
		self::assertIsArray(actual: $table);
		$this->routes = $table['routes'];
	}//end setUp()

	/**
	 * The urls of the routes with this name and verb, without the leading slash.
	 *
	 * @param string $name The route name, `controller#method`.
	 * @param string $verb The HTTP verb.
	 *
	 * @return array<int, string> The urls.
	 */
	private function urlsOf(string $name, string $verb): array {
		$urls = [];
		foreach ($this->routes as $route) {
			if (($route['name'] ?? null) === $name && ($route['verb'] ?? null) === $verb) {
				$urls[] = ltrim(string: (string)$route['url'], characters: '/');
			}
		}

		return $urls;
	}//end urlsOf()

	/**
	 * Without OpenRegister the table advertises no health or metrics route, because no class would answer them.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#scenario-without-openregister-the-endpoints-are-not-advertised
	 *
	 * @return void
	 */
	public function testTheFallbackTableDoesNotAdvertiseHealthOrMetrics(): void {
		foreach ($this->routes as $route) {
			$text = (string)($route['name'] ?? '') . ' ' . (string)($route['url'] ?? '');
			$this->assertStringNotContainsString(needle: 'health', haystack: $text);
			$this->assertStringNotContainsString(needle: 'metrics', haystack: $text);
		}
	}//end testTheFallbackTableDoesNotAdvertiseHealthOrMetrics()

	/**
	 * Every other route still resolves, and the SPA catch-all comes last.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#scenario-without-openregister-the-endpoints-are-not-advertised
	 *
	 * @return void
	 */
	public function testTheFallbackTableKeepsTheOtherRoutesAndEndsWithTheCatchAll(): void {
		$this->assertNotSame(expected: [], actual: $this->urlsOf(name: 'characters#requirementReport', verb: 'GET'));
		$this->assertNotSame(expected: [], actual: $this->urlsOf(name: 'staffInvites#create', verb: 'POST'));

		$last = end(array: $this->routes);
		$this->assertSame(expected: 'dashboard#catchAll', actual: $last['name']);
		$this->assertSame(expected: '/{path}', actual: $last['url']);
		$this->assertSame(expected: '(?!api/).+', actual: $last['requirements']['path']);
	}//end testTheFallbackTableKeepsTheOtherRoutesAndEndsWithTheCatchAll()

	/**
	 * The dashboard page, settings, preferences and the PDF download keep their own controllers, URLs and verbs.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#scenario-existing-routes-keep-resolving-to-larpinqs-own-controllers
	 *
	 * @return void
	 */
	public function testExistingRoutesKeepTheirControllersUrlsAndVerbs(): void {
		$expected = [
			['dashboard#page', 'GET', '/'],
			['settings#index', 'GET', 'api/settings'],
			['settings#create', 'POST', 'api/settings'],
			['settings#update', 'PUT', 'api/settings'],
			['settings#reimport', 'POST', 'api/settings/reimport'],
			['preferences#getPreference', 'GET', '/api/preferences/{key}'],
			['preferences#setPreference', 'PUT', '/api/preferences/{key}'],
			['characters#downloadPdf', 'GET', '/characters/{id}/download/{template}'],
		];

		foreach ($expected as [$name, $verb, $url]) {
			$urls = $this->urlsOf(name: $name, verb: $verb);
			$this->assertContains(needle: ltrim(string: $url, characters: '/'), haystack: $urls, message: $name . ' ' . $verb . ' does not keep ' . $url);
		}
	}//end testExistingRoutesKeepTheirControllersUrlsAndVerbs()

	/**
	 * The Larpinq route overrides the canonical one of the same name, so no name, verb and url is declared twice.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#scenario-existing-routes-keep-resolving-to-larpinqs-own-controllers
	 *
	 * @return void
	 */
	public function testNoRouteNameAndVerbIsDeclaredTwice(): void {
		$seen = [];
		foreach ($this->routes as $route) {
			$key = $route['name'] . ' ' . $route['verb'] . ' ' . $route['url'];
			$this->assertArrayNotHasKey(key: $key, array: $seen, message: $key . ' is declared twice');
			$seen[$key] = true;
		}
	}//end testNoRouteNameAndVerbIsDeclaredTwice()
}//end class
