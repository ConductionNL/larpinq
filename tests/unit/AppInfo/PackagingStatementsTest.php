<?php

/**
 * What the release says about its licence, its source and its dependency.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\AppInfo
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/platform-baseline/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

/**
 * Tests the packaging files an organiser reads before installing larpinq.
 */
class PackagingStatementsTest extends TestCase {

	/**
	 * The contents of a file in the app root.
	 *
	 * @param string $path The path relative to the app root.
	 *
	 * @return string The contents.
	 */
	private function read(string $path): string {
		return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
	}//end read()

	/**
	 * Info.xml, publiccode.yml and LICENSE all name EUPL-1.2.
	 *
	 * @return void
	 */
	public function testEveryLicenceStatementNamesEupl12(): void {
		self::assertStringContainsString(needle: '<licence>EUPL-1.2</licence>', haystack: $this->read(path: 'appinfo/info.xml'));
		self::assertMatchesRegularExpression(pattern: '/^\s*license:\s*EUPL-1\.2\s*$/m', string: $this->read(path: 'publiccode.yml'));
		self::assertStringContainsString(needle: 'EUROPEAN UNION PUBLIC LICENCE v. 1.2', haystack: $this->read(path: 'LICENSE'));
	}

	/**
	 * The repository link in info.xml points at the public source.
	 *
	 * @return void
	 */
	public function testTheRepositoryLinkPointsAtThePublicSource(): void {
		$info = simplexml_load_string($this->read(path: 'appinfo/info.xml'));

		self::assertSame(expected: 'https://github.com/ConductionNL/larpinq', actual: (string)$info->repository);
		self::assertSame(expected: 'git', actual: (string)$info->repository['type']);
		self::assertSame(expected: 'https://github.com/ConductionNL/larpinq/issues', actual: (string)$info->bugs);
	}

	/**
	 * The manifest declares OpenRegister as a dependency.
	 *
	 * @return void
	 */
	public function testTheManifestDeclaresTheOpenRegisterDependency(): void {
		$manifest = json_decode($this->read(path: 'src/manifest.json'), true);

		self::assertContains(needle: 'openregister', haystack: $manifest['dependencies']);
	}
}
