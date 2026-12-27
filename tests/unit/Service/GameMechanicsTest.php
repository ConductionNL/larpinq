<?php

/**
 * Per-mechanic unit tests for the Larpinq game-mechanics engine.
 *
 * Larpinq stores every game entity (Ability, Effect, Skill, Item,
 * Condition) as an OpenRegister object — an associative array — rather than a
 * local PHP entity class. These tests therefore exercise each mechanic at the
 * level it actually exists: the data shape each mechanic carries and how that
 * shape is consumed and derived by {@see CharacterService}. One test class
 * groups one focused test per mechanic, satisfying TEST-030 of the
 * game-mechanics spec ("all entity classes must be tested for serialization")
 * against the real OR-object model.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CharacterService;
use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for each individual game mechanic over the OpenRegister object model.
 *
 * @spec openspec/changes/game-mechanics/tasks.md
 */
class GameMechanicsTest extends TestCase {

	/**
	 * Build a CharacterService whose object fetcher returns the supplied
	 * per-type entity collections.
	 *
	 * @param array $abilities Ability objects.
	 * @param array $effects Effect objects.
	 * @param array $skills Skill objects.
	 * @param array $items Item objects.
	 * @param array $conditions Condition objects.
	 * @param array $events Event objects.
	 *
	 * @return CharacterService The configured service.
	 */
	private function serviceWith(
		array $abilities = [],
		array $effects = [],
		array $skills = [],
		array $items = [],
		array $conditions = [],
		array $events = [],
	): CharacterService {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')
			->willReturnCallback(
				static function (string $type) use ($abilities, $effects, $skills, $items, $conditions, $events): array {
					return match ($type) {
						'ability' => $abilities,
						'effect' => $effects,
						'skill' => $skills,
						'item' => $items,
						'condition' => $conditions,
						'event' => $events,
						default => [],
					};
				}
			);

		return new CharacterService(
			objectFetcher: $fetcher,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			effectApplier: new EffectApplier()
		);
	}//end serviceWith()

	/**
	 * Ability mechanic: an Ability object's identity, base score and audit
	 * skeleton are preserved verbatim into the derived stats block, so the
	 * Ability serialises through stat derivation without losing its scalar
	 * shape.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-ability-mechanic-serialises-into-derived-stats
	 *
	 * @return void
	 */
	public function testAbilityMechanicSerialisesIntoStats(): void {
		$ability = [
			'id' => 'abil-str',
			'name' => 'Strength',
			'base' => 12,
		];

		$service = $this->serviceWith(abilities: [$ability]);
		$result = $service->calculateCharacter(['id' => 'char-1']);

		self::assertArrayHasKey(key: 'abil-str', array: $result['stats']);
		$stat = $result['stats']['abil-str'];
		self::assertSame(expected: 'Strength', actual: $stat['name']);
		self::assertSame(expected: 12, actual: $stat['base']);
		self::assertSame(expected: 12, actual: $stat['value']);
		self::assertSame(expected: [], actual: $stat['audit']);
	}//end testAbilityMechanicSerialisesIntoStats()

	/**
	 * Effect mechanic: a directly-applied Effect object (positive modification)
	 * adds its modifier to the targeted ability and records a faithful audit
	 * entry carrying the effect's identity and the before/after delta.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-mechanic-applies-its-modifier-and-records-an-audit-entry
	 *
	 * @return void
	 */
	public function testEffectMechanicAppliesModifierAndAudits(): void {
		$ability = ['id' => 'abil-1', 'name' => 'Power', 'base' => 4];
		$effect = [
			'id' => 'eff-1',
			'name' => 'Empower',
			'modifier' => 6,
			'modification' => 'positive',
			'abilities' => ['abil-1'],
		];
		// Attach the effect via a skill so the chain entry point is exercised.
		$skill = ['id' => 'skill-1', 'effects' => ['eff-1']];

		$service = $this->serviceWith(abilities: [$ability], effects: [$effect], skills: [$skill]);
		$result = $service->calculateCharacter(['id' => 'char-1', 'skills' => ['skill-1']]);

		self::assertSame(expected: 10, actual: $result['stats']['abil-1']['value']);
		$audit = $result['stats']['abil-1']['audit'][0];
		self::assertSame(expected: 'effect', actual: $audit['type']);
		self::assertSame(expected: 'eff-1', actual: $audit['effectId']);
		self::assertSame(expected: 'Empower', actual: $audit['effectName']);
		self::assertSame(expected: 4, actual: $audit['old']);
		self::assertSame(expected: 10, actual: $audit['new']);
	}//end testEffectMechanicAppliesModifierAndAudits()

	/**
	 * Skill mechanic: a Skill object carrying an effects list routes those
	 * effects into stat derivation. A skill with no resolvable effects is a
	 * no-op (its serialised shape contributes nothing).
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-skill-mechanic-routes-its-linked-effects
	 *
	 * @return void
	 */
	public function testSkillMechanicRoutesItsEffects(): void {
		$ability = ['id' => 'abil-1', 'name' => 'Agility', 'base' => 5];
		$effect = [
			'id' => 'eff-fast',
			'name' => 'Fleet',
			'modifier' => 3,
			'modification' => 'positive',
			'abilities' => ['abil-1'],
		];
		$skills = [
			['id' => 'skill-active', 'name' => 'Acrobatics', 'effects' => ['eff-fast']],
			['id' => 'skill-inert',  'name' => 'Cooking',    'effects' => []],
		];

		$service = $this->serviceWith(abilities: [$ability], effects: [$effect], skills: $skills);

		// Active skill applies; inert skill contributes nothing.
		$withSkill = $service->calculateCharacter(['id' => 'c', 'skills' => ['skill-active']]);
		self::assertSame(expected: 8, actual: $withSkill['stats']['abil-1']['value']);

		$inertOnly = $this->serviceWith(abilities: [$ability], effects: [$effect], skills: $skills)
			->calculateCharacter(['id' => 'c', 'skills' => ['skill-inert']]);
		self::assertSame(expected: 5, actual: $inertOnly['stats']['abil-1']['value']);
	}//end testSkillMechanicRoutesItsEffects()

	/**
	 * Item mechanic: an Item object's effects apply to a character that carries
	 * the item, independently of the skill route.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-item-mechanic-applies-worn-effects
	 *
	 * @return void
	 */
	public function testItemMechanicAppliesWornEffects(): void {
		$ability = ['id' => 'abil-def', 'name' => 'Defence', 'base' => 0];
		$effect = [
			'id' => 'eff-armour',
			'name' => 'Plate Armour',
			'modifier' => 8,
			'modification' => 'positive',
			'abilities' => ['abil-def'],
		];
		$item = ['id' => 'item-plate', 'name' => 'Plate Mail', 'effects' => ['eff-armour']];

		$service = $this->serviceWith(abilities: [$ability], effects: [$effect], items: [$item]);
		$result = $service->calculateCharacter(['id' => 'char-1', 'items' => ['item-plate']]);

		self::assertSame(expected: 8, actual: $result['stats']['abil-def']['value']);
		self::assertSame(expected: 'eff-armour', actual: $result['stats']['abil-def']['audit'][0]['effectId']);
	}//end testItemMechanicAppliesWornEffects()

	/**
	 * Condition mechanic: a Condition object applies a negative modification,
	 * subtracting from the targeted ability — the canonical debuff path.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-condition-mechanic-applies-a-negative-modifier
	 *
	 * @return void
	 */
	public function testConditionMechanicAppliesNegativeModifier(): void {
		$ability = ['id' => 'abil-hp', 'name' => 'Health', 'base' => 30];
		$effect = [
			'id' => 'eff-bleed',
			'name' => 'Bleeding',
			'modifier' => 7,
			'modification' => 'negative',
			'abilities' => ['abil-hp'],
		];
		$condition = ['id' => 'cond-wound', 'name' => 'Wounded', 'effects' => ['eff-bleed']];

		$service = $this->serviceWith(abilities: [$ability], effects: [$effect], conditions: [$condition]);
		$result = $service->calculateCharacter(['id' => 'char-1', 'conditions' => ['cond-wound']]);

		self::assertSame(expected: 23, actual: $result['stats']['abil-hp']['value']);
		self::assertSame(expected: 30, actual: $result['stats']['abil-hp']['audit'][0]['old']);
		self::assertSame(expected: 23, actual: $result['stats']['abil-hp']['audit'][0]['new']);
	}//end testConditionMechanicAppliesNegativeModifier()
}//end class
