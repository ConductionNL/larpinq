<?php

/**
 * The portal-identity register fragment: the owner domain reference of a character.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * Both scenarios of the portal-identity capability, asserted on the shipped files.
 *
 * @covers \OCA\Larpinq\Service\ConfigFileLoaderService
 */
class PortalIdentityFragmentTest extends TestCase {

	private const APP_ROOT = __DIR__.'/../../..';

	/**
	 * The register as the loader merges it from the real monolith and fragments.
	 *
	 * @return array<string,mixed> The merged configuration.
	 */
	private function mergedRegister(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(realpath(self::APP_ROOT));

		return (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
	}//end mergedRegister()

	/**
	 * Decode one of the shipped JSON files.
	 *
	 * @param string $relativePath The path below the app root.
	 *
	 * @return array<string,mixed> The decoded file.
	 */
	private function shipped(string $relativePath): array {
		$decoded = json_decode(json: (string)file_get_contents(filename: self::APP_ROOT.'/'.$relativePath), associative: true);
		self::assertIsArray(actual: $decoded, message: $relativePath);

		return $decoded;
	}//end shipped()

	/**
	 * Scenario: ownerRef is added as an optional uuid domain ref alongside ownerUid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-identity/spec.md#requirement-character-owner-domain-reference
	 */
	public function testOwnerRefIsAnOptionalUuidReferenceAlongsideOwnerUid(): void {
		$merged = $this->mergedRegister()['components']['schemas']['character'];
		$base = $this->shipped(relativePath: 'lib/Settings/larpinq_register.json')['components']['schemas']['character'];

		// Other fragments may add to ownerUid (its authorization); none may change what the monolith declares.
		foreach ($base['properties']['ownerUid'] as $key => $value) {
			self::assertSame(expected: $value, actual: ($merged['properties']['ownerUid'][$key] ?? null), message: 'ownerUid keeps '.$key);
		}

		$ownerRef = $merged['properties']['ownerRef'] ?? null;
		self::assertIsArray(actual: $ownerRef, message: 'ownerRef is merged in');
		self::assertSame(expected: 'string', actual: $ownerRef['type']);
		self::assertSame(expected: 'uuid', actual: $ownerRef['format']);
		self::assertNotSame(expected: '', actual: trim((string)($ownerRef['title'] ?? '')), message: 'ownerRef has a title');

		self::assertNotContains(needle: 'ownerRef', haystack: $merged['required']);
		self::assertSame(expected: ['name', 'ocName'], actual: $merged['required']);
	}//end testOwnerRefIsAnOptionalUuidReferenceAlongsideOwnerUid()

	/**
	 * Scenario: the fragment introduces no live objects.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-identity/spec.md#requirement-character-owner-domain-reference
	 */
	public function testTheFragmentContributesOnlyTheCharacterSchemaDefinition(): void {
		$fragment = $this->shipped(relativePath: 'lib/Settings/register.d/portal-identity.json');

		self::assertSame(expected: ['components'], actual: array_keys($fragment));
		self::assertSame(expected: ['schemas'], actual: array_keys($fragment['components']));
		self::assertSame(expected: ['character'], actual: array_keys($fragment['components']['schemas']));

		$character = $fragment['components']['schemas']['character'];
		self::assertSame(expected: ['ownerRef'], actual: array_keys($character['properties']));
		self::assertArrayHasKey(key: 'version', array: $character);
		self::assertSame(expected: [], actual: array_diff(array_keys($character), ['_note', 'version', 'properties']));
	}//end testTheFragmentContributesOnlyTheCharacterSchemaDefinition()
}//end class
