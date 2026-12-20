<?php

/**
 * Event effects and XP awards in the character stat calculation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/events-players/spec.md
 * @spec openspec/specs/event-xp-awards/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CharacterService;
use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Event effects stack and leave an audit line each; awards come after the
 * effects; an award keeps counting when its event is gone.
 *
 * @covers \OCA\Larpinq\Service\CharacterService
 */
class CharacterStatStagesTest extends TestCase {

	/**
	 * The service over a world of these objects, keyed by schema.
	 *
	 * @param array<string,list<array<string,mixed>>> $world The objects per schema.
	 *
	 * @return CharacterService
	 */
	private function service(array $world): CharacterService {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $type): array => $world[$type] ?? []
		);

		return new CharacterService(
			objectFetcher: $fetcher,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			effectApplier: new EffectApplier()
		);
	}//end service()

	/**
	 * An event's effect raises the ability and leaves an audit line naming the event.
	 *
	 * @spec openspec/specs/events-players/spec.md#scenario-event-effects-applied-during-character-stat-calculation
	 *
	 * @return void
	 */
	public function testAnEventEffectRaisesTheAbilityWithAnAuditLine(): void {
		$stat = $this->service(world: [
			'ability' => [['id' => 'xp', 'name' => 'XP', 'base' => 0]],
			'effect' => [['id' => 'e50', 'name' => '+50 XP', 'modifier' => 50, 'modification' => 'positive', 'abilities' => ['xp']]],
			'event' => [['id' => 'tournament', 'name' => 'Tournament', 'effects' => ['e50']]],
		])->calculateCharacter(['id' => 'fighter', 'events' => ['tournament']])['stats']['xp'];

		self::assertSame(expected: 50, actual: $stat['value']);
		self::assertCount(expectedCount: 1, haystack: $stat['audit']);
		$line = $stat['audit'][0];
		self::assertSame(expected: ['event', 'tournament', 'Tournament'], actual: [$line['source'], $line['sourceId'], $line['sourceName']]);
	}

	/**
	 * Two events' effects on one ability add up, each with its own audit line.
	 *
	 * @spec openspec/specs/events-players/spec.md#scenario-multiple-events-stacking-effects
	 *
	 * @return void
	 */
	public function testEffectsOfTwoEventsStack(): void {
		$stat = $this->service(world: [
			'ability' => [['id' => 'rep', 'name' => 'Reputation', 'base' => 0]],
			'effect' => [
				['id' => 'e10', 'name' => '+10', 'modifier' => 10, 'modification' => 'positive', 'abilities' => ['rep']],
				['id' => 'e5', 'name' => '+5', 'modifier' => 5, 'modification' => 'positive', 'abilities' => ['rep']],
			],
			'event' => [
				['id' => 'helm', 'name' => "Battle of Helm's Deep", 'effects' => ['e10']],
				['id' => 'council', 'name' => 'Council of Elrond', 'effects' => ['e5']],
			],
		])->calculateCharacter(['id' => 'aragorn', 'events' => ['helm', 'council']])['stats']['rep'];

		self::assertSame(expected: 15, actual: $stat['value']);
		self::assertSame(expected: ['helm', 'council'], actual: array_column($stat['audit'], 'sourceId'));
	}

	/**
	 * An event without effects changes no ability and raises nothing.
	 *
	 * @spec openspec/specs/events-players/spec.md#scenario-event-with-no-effects
	 *
	 * @return void
	 */
	public function testAnEventWithoutEffectsChangesNothing(): void {
		$service = $this->service(world: [
			'ability' => [['id' => 'cha', 'name' => 'Charisma', 'base' => 7]],
			'event' => [
				['id' => 'social', 'name' => 'Social Gathering', 'effects' => []],
				['id' => 'picnic', 'name' => 'Picnic'],
			],
		]);

		$stat = $service->calculateCharacter(['id' => 'bard', 'events' => ['social', 'picnic']])['stats']['cha'];

		self::assertSame(expected: 7, actual: $stat['value']);
		self::assertSame(expected: [], actual: $stat['audit']);
	}

	/**
	 * Skill effect, then event effect, then the award: in that order, on that sum.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-awards-and-effects-combine-in-deterministic-order
	 *
	 * @return void
	 */
	public function testSkillEffectEventEffectAndAwardCombineInOrder(): void {
		$stat = $this->service(world: [
			'ability' => [['id' => 'xp', 'name' => 'XP', 'base' => 20]],
			'effect' => [
				['id' => 'cost', 'name' => 'XP Cost -10', 'modifier' => 10, 'modification' => 'negative', 'abilities' => ['xp']],
				['id' => 'plus2', 'name' => '+2 XP', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['xp']],
			],
			'skill' => [['id' => 'veteran-skill', 'name' => 'Old Scars', 'effects' => ['cost']]],
			'event' => [['id' => 'muster', 'name' => 'Muster', 'effects' => ['plus2']]],
			'xpAward' => [['id' => 'a1', 'character' => 'veteran', 'event' => 'muster', 'amount' => 5, 'reason' => 'attendance']],
		])->calculateCharacter(['id' => 'veteran', 'skills' => ['veteran-skill'], 'events' => ['muster']])['stats']['xp'];

		self::assertSame(expected: 17, actual: $stat['value'], message: '20 - 10 + 2 + 5');
		self::assertSame(expected: ['effect', 'effect', 'xpAward'], actual: array_column($stat['audit'], 'type'));
		self::assertSame(expected: ['skill', 'event'], actual: [$stat['audit'][0]['source'], $stat['audit'][1]['source']]);
		self::assertSame(expected: [20, 10, 12], actual: array_column($stat['audit'], 'old'));
		self::assertSame(expected: [10, 12, 17], actual: array_column($stat['audit'], 'new'));
	}

	/**
	 * An award whose event is gone still counts; one for a character that is gone touches no one.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-dangling-award-references-are-skipped-gracefully
	 *
	 * @return void
	 */
	public function testDanglingAwardReferencesAreHandledWithoutError(): void {
		$service = $this->service(world: [
			'ability' => [['id' => 'xp', 'name' => 'XP', 'base' => 0]],
			'xpAward' => [
				['id' => 'a1', 'character' => 'hero', 'event' => 'deleted-event', 'amount' => 4],
				['id' => 'a2', 'character' => 'deleted-character', 'event' => 'muster', 'amount' => 9],
			],
		]);

		$stat = $service->calculateCharacter(['id' => 'hero'])['stats']['xp'];

		self::assertSame(expected: 4, actual: $stat['value']);
		self::assertSame(expected: ['a1'], actual: array_map(static fn (array $line): string => $line['award']['id'], $stat['audit']));
	}

	/**
	 * A null in a skill's effect list is skipped and the effects around it still apply.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-null-effect-in-entitys-effects-array
	 *
	 * @return void
	 */
	public function testANullEffectIsSkippedAndTheOthersApply(): void {
		$stat = $this->service(world: [
			'ability' => [['id' => 'str', 'name' => 'Strength', 'base' => 10]],
			'effect' => [
				['id' => 'valid', 'name' => '+2', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['str']],
				['id' => 'another', 'name' => '+3', 'modifier' => 3, 'modification' => 'positive', 'abilities' => ['str']],
			],
			'skill' => [['id' => 'drill', 'name' => 'Drill', 'effects' => ['valid', null, 'another']]],
		])->calculateCharacter(['id' => 'squire', 'skills' => ['drill']])['stats']['str'];

		self::assertSame(expected: 15, actual: $stat['value']);
		self::assertCount(expectedCount: 2, haystack: $stat['audit']);
	}

	/**
	 * A legacy effect with both abilities[] and a different stat_id changes both abilities.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-effect-with-both-abilities-and-stat_id
	 *
	 * @return void
	 */
	public function testAnEffectWithAbilitiesAndAStatIdChangesBoth(): void {
		$stats = $this->service(world: [
			'ability' => [['id' => 'str', 'name' => 'Strength', 'base' => 10], ['id' => 'dex', 'name' => 'Dexterity', 'base' => 8]],
			'effect' => [
				['id' => 'boost', 'name' => 'Legacy Boost', 'modifier' => 1, 'modification' => 'positive', 'abilities' => ['str'], 'stat_id' => 'dex'],
			],
			'skill' => [['id' => 'old', 'name' => 'Old Skill', 'effects' => ['boost']]],
		])->calculateCharacter(['id' => 'veteran', 'skills' => ['old']])['stats'];

		self::assertSame(expected: [11, 9], actual: [$stats['str']['value'], $stats['dex']['value']]);
	}

	/**
	 * Skills, items and conditions stored in OpenRegister all feed one stat, in that order, each with its audit line.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-rpg-system-in-openregister-mode
	 *
	 * @return void
	 */
	public function testSkillItemAndConditionEffectsChainOnOneStat(): void {
		$stat = $this->service(world: [
			'ability' => [['id' => 'hp', 'name' => 'Hit Points', 'base' => 20]],
			'effect' => [
				['id' => 'tough', 'name' => 'Tough +5', 'modifier' => 5, 'modification' => 'positive', 'abilities' => ['hp']],
				['id' => 'mail', 'name' => 'Mail +3', 'modifier' => 3, 'modification' => 'positive', 'abilities' => ['hp']],
				['id' => 'wound', 'name' => 'Wounded -2', 'modifier' => 2, 'modification' => 'negative', 'abilities' => ['hp']],
			],
			'skill' => [['id' => 'endurance', 'name' => 'Endurance', 'effects' => ['tough']]],
			'item' => [['id' => 'excalibur-mail', 'name' => 'Chain Mail', 'unique' => true, 'effects' => ['mail']]],
			'condition' => [['id' => 'bleeding', 'name' => 'Bleeding', 'effects' => ['wound']]],
		])->calculateCharacter([
			'id' => 'lancelot',
			'skills' => ['endurance'],
			'items' => ['excalibur-mail'],
			'conditions' => ['bleeding'],
		])['stats']['hp'];

		self::assertSame(expected: 26, actual: $stat['value'], message: '20 + 5 + 3 - 2');
		self::assertSame(expected: ['skill', 'item', 'condition'], actual: array_column($stat['audit'], 'source'));
		self::assertSame(expected: [20, 25, 28], actual: array_column($stat['audit'], 'old'));
		self::assertSame(expected: [25, 28, 26], actual: array_column($stat['audit'], 'new'));
	}//end testSkillItemAndConditionEffectsChainOnOneStat()
}//end class
