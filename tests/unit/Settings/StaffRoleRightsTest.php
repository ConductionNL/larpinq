<?php

/**
 * What each staff role may do, read from the merged register.
 *
 * Runs the real ConfigFileLoaderService fragment merge over the real monolith and every
 * real register.d fragment, the same path the import takes, and checks the schema-level
 * authorization blocks that give story writers, rules marshals, treasurers and stewards
 * their rights.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Settings
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/staff-roles/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use OCA\Larpinq\Service\ConfigFileLoaderService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * REQ-ASR-002 of staff-roles: each role gets the rights of its work.
 */
class StaffRoleRightsTest extends TestCase {

	private const WRITERS = 'larpinq-writers';

	private const RULES = 'larpinq-rules';

	private const TREASURERS = 'larpinq-treasurers';

	private const STEWARDS = 'larpinq-stewards';

	/**
	 * The schemas of the register as OpenRegister imports it: monolith plus every fragment.
	 *
	 * @return array<string, array<string, mixed>> The merged schemas by key.
	 */
	private function schemas(): array {
		$appPath = dirname(__DIR__, 3);
		$monolith = json_decode((string)file_get_contents($appPath . '/lib/Settings/larpinq_register.json'), true);
		$this->assertIsArray(actual: $monolith);

		$reflection = new ReflectionClass(ConfigFileLoaderService::class);
		$loader = $reflection->newInstanceWithoutConstructor();
		$merge = $reflection->getMethod('mergeRegisterFragments');
		$merge->setAccessible(true);

		// @var array<string, mixed> $merged
		$merged = $merge->invoke($loader, $monolith, $appPath);
		return $merged['components']['schemas'];
	}//end schemas()

	/**
	 * The plain group names a schema grants one action to.
	 *
	 * @param string $schema The schema key.
	 * @param string $action The action: read, create, update or delete.
	 *
	 * @return array<int, string> The groups, without matched rules.
	 */
	private function groupsFor(string $schema, string $action): array {
		$rules = $this->schemas()[$schema]['authorization'][$action] ?? [];

		return array_values(array_filter($rules, 'is_string'));
	}//end groupsFor()

	/**
	 * A story writer saves lore pages, plots and plot parts, and cannot change the rules.
	 *
	 * @return void
	 */
	public function testAWriterWritesLoreAndPlotsButNotTheRules(): void {
		foreach (['lorePage', 'plot', 'plotPart'] as $schema) {
			$this->assertContains(needle: self::WRITERS, haystack: $this->groupsFor(schema: $schema, action: 'create'), message: $schema);
			$this->assertContains(needle: self::WRITERS, haystack: $this->groupsFor(schema: $schema, action: 'update'), message: $schema);
		}

		foreach (['ability', 'skill', 'item', 'condition', 'effect'] as $schema) {
			$this->assertNotContains(needle: self::WRITERS, haystack: $this->groupsFor(schema: $schema, action: 'create'), message: $schema);
			$this->assertNotContains(needle: self::WRITERS, haystack: $this->groupsFor(schema: $schema, action: 'update'), message: $schema);
		}
	}//end testAWriterWritesLoreAndPlotsButNotTheRules()

	/**
	 * A rules marshal writes the rules schemas and nothing of the story or the money.
	 *
	 * @return void
	 */
	public function testARulesMarshalWritesTheRulesSchemasOnly(): void {
		foreach (['ability', 'skill', 'item', 'condition', 'effect'] as $schema) {
			$this->assertContains(needle: self::RULES, haystack: $this->groupsFor(schema: $schema, action: 'create'), message: $schema);
			$this->assertContains(needle: self::RULES, haystack: $this->groupsFor(schema: $schema, action: 'update'), message: $schema);
		}

		foreach (['lorePage', 'plot', 'plotPart', 'registration'] as $schema) {
			$this->assertNotContains(needle: self::RULES, haystack: $this->groupsFor(schema: $schema, action: 'update'), message: $schema);
		}
	}//end testARulesMarshalWritesTheRulesSchemasOnly()

	/**
	 * A treasurer reads registrations and a steward reads them too, and only the treasurer edits them.
	 *
	 * @return void
	 */
	public function testATreasurerReadsAndEditsRegistrations(): void {
		$this->assertContains(needle: self::TREASURERS, haystack: $this->groupsFor(schema: 'registration', action: 'read'));
		$this->assertContains(needle: self::STEWARDS, haystack: $this->groupsFor(schema: 'registration', action: 'read'));
		$this->assertContains(needle: self::TREASURERS, haystack: $this->groupsFor(schema: 'registration', action: 'update'));
		$this->assertNotContains(needle: self::STEWARDS, haystack: $this->groupsFor(schema: 'registration', action: 'update'));
	}//end testATreasurerReadsAndEditsRegistrations()

	/**
	 * No staff role is named in a delete rule of any schema, so none can delete characters, XP awards or registrations.
	 *
	 * @return void
	 */
	public function testNoStaffRoleCanDeleteAnything(): void {
		$staff = [self::WRITERS, self::RULES, self::TREASURERS, self::STEWARDS];

		foreach ($this->schemas() as $key => $schema) {
			$delete = $schema['authorization']['delete'] ?? [];
			foreach ($staff as $group) {
				$this->assertNotContains(needle: $group, haystack: $delete, message: "schema {$key} lets {$group} delete");
			}
		}
	}//end testNoStaffRoleCanDeleteAnything()

	/**
	 * A steward reads characters but never changes them.
	 *
	 * @return void
	 */
	public function testAStewardReadsCharactersButNeverChangesThem(): void {
		$this->assertContains(needle: self::STEWARDS, haystack: $this->groupsFor(schema: 'character', action: 'read'));
		$this->assertNotContains(needle: self::STEWARDS, haystack: $this->groupsFor(schema: 'character', action: 'update'));
	}//end testAStewardReadsCharactersButNeverChangesThem()
}//end class
