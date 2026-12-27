<?php

/**
 * Tests for the bundled register file: what the import reads is well formed and complete.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-config-json/spec.md#scenario-bundled-register-file-defines-all-schemas
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

class BundledRegisterFileTest extends TestCase {
	/**
	 * The nine entity types the register file has to define.
	 */
	private const ENTITY_TYPES = ['character', 'player', 'ability', 'skill', 'item', 'condition', 'effect', 'event', 'setting'];

	/**
	 * Read the bundled register file the import loads.
	 *
	 * @return array<string, mixed> The decoded file.
	 */
	private function bundledFile(): array {
		$path = dirname(path: __DIR__, levels: 3) . '/lib/Settings/larpinq_register.json';
		$this->assertFileExists(filename: $path);

		$decoded = json_decode(json: (string)file_get_contents(filename: $path), associative: true);
		$this->assertIsArray(actual: $decoded, message: 'The bundled register file must be a JSON object.');

		return $decoded;
	}//end bundledFile()

	/**
	 * The file is OpenAPI 3.0.0 with the x-openregister extension block.
	 *
	 * @spec openspec/specs/register-config-json/spec.md#scenario-bundled-register-file-defines-all-schemas
	 *
	 * @return void
	 */
	public function testTheFileIsOpenApiWithTheOpenRegisterExtension(): void {
		$file = $this->bundledFile();

		$this->assertSame(expected: '3.0.0', actual: $file['openapi']);
		$this->assertArrayHasKey(key: 'x-openregister', array: $file);
		$this->assertIsArray(actual: $file['x-openregister']);
	}//end testTheFileIsOpenApiWithTheOpenRegisterExtension()

	/**
	 * Every one of the nine entity types has a schema with properties.
	 *
	 * @spec openspec/specs/register-config-json/spec.md#scenario-bundled-register-file-defines-all-schemas
	 *
	 * @return void
	 */
	public function testEveryEntityTypeHasASchemaWithProperties(): void {
		$schemas = $this->bundledFile()['components']['schemas'] ?? [];

		foreach (self::ENTITY_TYPES as $type) {
			$this->assertArrayHasKey(key: $type, array: $schemas, message: "The register file defines no schema for '{$type}'.");
			$this->assertNotEmpty(actual: $schemas[$type]['properties'] ?? [], message: "The '{$type}' schema has no properties.");
		}
	}//end testEveryEntityTypeHasASchemaWithProperties()
}//end class
