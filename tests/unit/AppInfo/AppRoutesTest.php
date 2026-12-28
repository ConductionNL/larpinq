<?php

/**
 * Tests for the route table: the dashboard page, the PDF download, and the absence of generic object routes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-service/spec.md#scenario-route-resolution-for-dashboard
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

class AppRoutesTest extends TestCase {
	/**
	 * The route entries, as Nextcloud registers them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $routes = [];

	/**
	 * Evaluate the real route table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$table = include __DIR__ . '/../../../appinfo/routes.php';
		self::assertIsArray(actual: $table);
		$this->routes = $table['routes'];
	}//end setUp()

	/**
	 * The routes with this name and verb, their urls with the leading slash removed.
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
				$urls[] = ltrim((string)$route['url'], '/');
			}
		}

		return $urls;
	}//end urlsOf()

	/**
	 * A GET of the app's root is handled by DashboardController::page().
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-route-resolution-for-dashboard
	 *
	 * @return void
	 */
	public function testTheAppRootIsTheDashboardPage(): void {
		$this->assertSame(expected: [''], actual: $this->urlsOf(name: 'dashboard#page', verb: 'GET'));
	}//end testTheAppRootIsTheDashboardPage()

	/**
	 * The PDF download takes the character id and the template id from the url.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-route-resolution-for-pdf-download
	 *
	 * @return void
	 */
	public function testThePdfDownloadTakesTheCharacterAndTheTemplateFromTheUrl(): void {
		$this->assertSame(
			expected: ['characters/{id}/download/{template}'],
			actual: $this->urlsOf(name: 'characters#downloadPdf', verb: 'GET')
		);
	}//end testThePdfDownloadTakesTheCharacterAndTheTemplateFromTheUrl()

	/**
	 * No route of the app answers /api/objects: object CRUD belongs to OpenRegister.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-no-generic-object-routes
	 *
	 * @return void
	 */
	public function testNoRouteAnswersTheGenericObjectUrls(): void {
		$this->assertNotEmpty(actual: $this->routes);

		foreach ($this->routes as $route) {
			$url = ltrim((string)($route['url'] ?? ''), '/');
			$this->assertStringStartsNotWith(
				prefix: 'api/objects',
				string: $url,
				message: sprintf('Route %s answers %s, a generic object URL.', (string)($route['name'] ?? '?'), $url)
			);
		}
	}//end testNoRouteAnswersTheGenericObjectUrls()
}//end class
