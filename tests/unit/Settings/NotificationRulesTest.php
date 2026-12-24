<?php

/**
 * The notification rules the register declares for characters and events.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests who is notified, when, and with which subject, as the register declares it.
 *
 * Notifications are dispatched by OpenRegister's engine from these rules, so the
 * rules are the behaviour larpinq owns.
 */
class NotificationRulesTest extends TestCase {

	/**
	 * A schema of the shipped register.
	 *
	 * @param string $name The schema key.
	 *
	 * @return array<string,mixed> The schema.
	 */
	private function schema(string $name): array {
		$register = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/larpinq_register.json'), true);

		return $register['components']['schemas'][$name];
	}//end schema()

	/**
	 * A submitted character notifies the game masters, in both languages.
	 *
	 * @return void
	 */
	public function testANewCharacterNotifiesTheGameMasters(): void {
		$rule = $this->schema(name: 'character')['x-openregister-notifications']['character-submitted'];

		self::assertTrue(condition: $rule['enabled']);
		self::assertSame(expected: ['type' => 'created'], actual: $rule['trigger']);
		self::assertSame(expected: ['nc-notification'], actual: $rule['channels']);
		self::assertSame(expected: [['kind' => 'groups', 'groups' => ['gamemasters']]], actual: $rule['recipients']);
		self::assertSame(expected: ['nl', 'en'], actual: array_keys($rule['subject']));
		self::assertStringContainsString(needle: '{{name}}', haystack: $rule['subject']['nl']);
		self::assertStringContainsString(needle: '{{name}}', haystack: $rule['subject']['en']);
	}

	/**
	 * Approval fires on the move to approved and reaches the owning player's uid,
	 * the character's manage-ACL holders and the gamemasters group.
	 *
	 * @return void
	 */
	public function testApprovalNotifiesThePlayerTheManagersAndTheGameMasters(): void {
		$rule = $this->schema(name: 'character')['x-openregister-notifications']['character-approved'];

		self::assertSame(expected: 'updated', actual: $rule['trigger']['type']);
		self::assertSame(expected: 'approved', actual: $rule['trigger']['condition']['value']);
		self::assertSame(
			expected: [
				['kind' => 'field', 'field' => 'ownerUid'],
				['kind' => 'object-acl', 'permission' => 'manage'],
				['kind' => 'groups', 'groups' => ['gamemasters']],
			],
			actual: $rule['recipients']
		);
		self::assertStringContainsString(needle: '{{name}}', haystack: $rule['subject']['en']);
		self::assertStringContainsString(needle: '{{name}}', haystack: $rule['subject']['nl']);
	}

	/**
	 * The owner uid is materialised at save time from the linked player, and a
	 * free-text ocName never serves as a recipient.
	 *
	 * @return void
	 */
	public function testOwnerUidIsMaterialisedFromTheLinkedPlayer(): void {
		$character = $this->schema(name: 'character');
		$calculation = $character['x-openregister-calculations']['ownerUid'];

		self::assertTrue(condition: $calculation['materialise']);
		self::assertSame(expected: ['prop' => '@ref.player.userUid'], actual: $calculation['expression']);
		self::assertSame(expected: 'ocName', actual: $character['x-openregister-references']['player']['field']);
		self::assertTrue(condition: $character['properties']['ownerUid']['readOnly']);

		foreach ($character['x-openregister-notifications'] as $rule) {
			foreach ($rule['recipients'] as $recipient) {
				self::assertNotSame(expected: 'ocName', actual: $recipient['field'] ?? null);
			}
		}
	}

	/**
	 * The event reminder goes to the players one day ahead, naming event and start date.
	 *
	 * @return void
	 */
	public function testTheEventReminderGoesToThePlayers(): void {
		$rule = $this->schema(name: 'event')['x-openregister-notifications']['event-reminder'];

		self::assertSame(expected: 'scheduled', actual: $rule['trigger']['type']);
		self::assertSame(expected: ['operator' => 'withinNext', 'value' => 'P1D'], actual: $rule['trigger']['filter']['startDate']);
		self::assertSame(expected: [['kind' => 'groups', 'groups' => ['players']]], actual: $rule['recipients']);
		foreach (['nl', 'en'] as $language) {
			self::assertStringContainsString(needle: '{{name}}', haystack: $rule['subject'][$language]);
			self::assertStringContainsString(needle: '{{startDate}}', haystack: $rule['subject'][$language]);
		}
	}

	/**
	 * A character whose ocName is a legacy free-text value has no player to read, so
	 * ownerUid stays empty and approval still reaches the manage-ACL holders and the game masters.
	 *
	 * @return void
	 */
	public function testAnUnlinkedCharacterHasNoPlayerRecipient(): void {
		$character = $this->schema(name: 'character');
		$ownerUid = $character['properties']['ownerUid'];

		self::assertArrayNotHasKey(key: 'default', array: $ownerUid);
		self::assertNotContains(needle: 'ownerUid', haystack: $character['required'] ?? []);
		self::assertSame(expected: ['prop' => '@ref.player.userUid'], actual: $character['x-openregister-calculations']['ownerUid']['expression']);

		$kinds = array_column($character['x-openregister-notifications']['character-approved']['recipients'], 'kind');
		self::assertContains(needle: 'object-acl', haystack: $kinds);
		self::assertContains(needle: 'groups', haystack: $kinds);
	}
}
