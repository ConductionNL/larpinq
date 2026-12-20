<?php

/**
 * The contacts leaf and the player's Nextcloud account are separate (events-players).
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Settings
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/events-players/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The contacts leaf only links a player to a contact; `userUid` is the player's own stored field.
 */
class PlayerContactsLeafFragmentTest extends TestCase {

	/**
	 * A register file, decoded.
	 *
	 * @param string $relative Path under lib/Settings.
	 *
	 * @return array<string,mixed>
	 */
	private function register(string $relative): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/' . $relative;
		$this->assertFileExists(filename: $path);

		return json_decode((string)file_get_contents($path), true);
	}//end register()

	/**
	 * The leaf adds a link and nothing else, and userUid is a plain stored field that no
	 * calculation or hook derives from the contact: setting or removing one leaves the other.
	 *
	 * @spec openspec/specs/events-players/spec.md#scenario-useruid-is-independent-of-the-contacts-leaf
	 *
	 * @return void
	 */
	public function testUserUidAndTheContactsLeafAreIndependent(): void {
		$this->assertSame(
			expected: ['components' => ['schemas' => ['player' => ['configuration' => ['linkedTypes' => ['contacts']]]]]],
			actual: $this->register(relative: 'register.d/player-to-contacts-leaf.json')
		);

		$player = $this->register(relative: 'larpinq_register.json')['components']['schemas']['player'];
		$this->assertSame(expected: 'string', actual: $player['properties']['userUid']['type']);
		$this->assertArrayNotHasKey(key: 'userUid', array: (array)($player['x-openregister-calculations'] ?? []));

		$fragments = glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json');
		foreach ($fragments as $file) {
			$schema = json_decode((string)file_get_contents($file), true)['components']['schemas']['player'] ?? [];
			$this->assertArrayNotHasKey(
				key: 'userUid',
				array: (array)($schema['x-openregister-calculations'] ?? []),
				message: basename($file) . ' derives userUid'
			);
			$this->assertStringNotContainsString(
				needle: 'contacts',
				haystack: (string)json_encode($schema['properties']['userUid'] ?? []),
				message: basename($file) . ' ties userUid to the contacts leaf'
			);
		}
	}//end testUserUidAndTheContactsLeafAreIndependent()
}//end class
