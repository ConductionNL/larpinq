<?php

/**
 * SettingReferencesRestrictDeleteTest.
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Settings
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/setting-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Every property that points at a world restricts the world's deletion, so
 * OpenRegister refuses (409) to delete a world that still has rows, and
 * offers only active worlds in its picker, so an archived world leaves the
 * picker defaults.
 *
 * @spec openspec/specs/setting-management/spec.md
 */
class SettingReferencesRestrictDeleteTest extends TestCase {

	/**
	 * Every register file in lib/Settings, the main one and the fragments.
	 *
	 * @return array<int, string> The paths.
	 */
	private function registerFiles(): array {
		$root = dirname(path: __DIR__, levels: 3) . '/lib/Settings';

		$fragments = glob(pattern: $root . '/register.d/*.json');
		if ($fragments === false) {
			$fragments = [];
		}

		return array_merge([$root . '/larpinq_register.json'], $fragments);
	}//end registerFiles()

	/**
	 * Collect every `$ref: setting` property that does not restrict, or
	 * whose picker offers archived worlds.
	 *
	 * @param mixed  $node   The decoded JSON node.
	 * @param string $path   Where the node sits.
	 * @param int    $found  The references seen, by reference.
	 * @param array<int, string> $loose The unrestricted references, by reference.
	 *
	 * @return void
	 */
	private function walk(mixed $node, string $path, int &$found, array &$loose): void {
		if (is_array($node) === false) {
			return;
		}

		if (($node['$ref'] ?? null) === 'setting') {
			$found++;
			if (($node['onDelete'] ?? null) !== 'RESTRICT') {
				$loose[] = $path;
			}

			if (($node['x-relation-filter']['status'] ?? null) !== 'active') {
				$loose[] = $path . ' (picker)';
			}
		}

		foreach ($node as $key => $child) {
			$this->walk(node: $child, path: $path . '/' . $key, found: $found, loose: $loose);
		}
	}//end walk()

	/**
	 * No `setting` reference may lack the restrict or the active-world picker.
	 *
	 * @return void
	 */
	public function testEveryWorldReferenceRestrictsTheWorldsDeletion(): void {
		$found = 0;
		$loose = [];
		foreach ($this->registerFiles() as $file) {
			$this->walk(node: json_decode((string)file_get_contents(filename: $file), true), path: basename($file), found: $found, loose: $loose);
		}

		$this->assertGreaterThanOrEqual(expected: 7, actual: $found);
		$this->assertSame(expected: [], actual: $loose);
	}//end testEveryWorldReferenceRestrictsTheWorldsDeletion()
}//end class
