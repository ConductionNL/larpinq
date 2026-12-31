<?php

/**
 * Unit tests for the XP-award fifth stage of CharacterService.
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
 * Tests for the XP-award stage (event-xp-award-workflow).
 */
class CharacterServiceXpAwardTest extends TestCase {

	/**
	 * The service over a world with these abilities, effects, skills and awards.
	 *
	 * @param array $abilities The abilities.
	 * @param array $effects The effects.
	 * @param array $skills The skills.
	 * @param array $xpAwards The XP awards.
	 * @param array $events The events.
	 *
	 * @return CharacterService The service over a world with these abilities, effects, skills and awards.
	 */
	private function makeService(
		array $abilities = [],
		array $effects = [],
		array $skills = [],
		array $xpAwards = [],
		array $events = [],
	): CharacterService {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			function (string $type) use ($abilities, $effects, $skills, $xpAwards, $events): array {
				return match ($type) {
					'ability' => $abilities,
					'effect' => $effects,
					'skill' => $skills,
					'xpAward' => $xpAwards,
					'event' => $events,
					default => [],
				};
			}
		);

		return new CharacterService(
			objectFetcher: $fetcher,
			logger: $this->createMock(LoggerInterface::class),
			effectApplier: new EffectApplier()
		);
	}

	/**
	 * Awards sum onto XP ability.
	 *
	 * @return void
	 */
	public function testAwardsSumOntoXpAbility(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 0]];
		$xpAwards = [
			['id' => 'a1', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 5, 'reason' => 'attendance'],
			['id' => 'a2', 'character' => 'char-1', 'event' => 'ev-2', 'amount' => 3, 'reason' => 'plot'],
		];
		$service = $this->makeService(abilities: $abilities, xpAwards: $xpAwards);

		$result = $service->calculateCharacter(['id' => 'char-1', 'name' => 'Hero']);
		self::assertSame(expected: 8, actual: $result['stats']['xpid']['value']);
	}

	/**
	 * Audit entries recorded in order.
	 *
	 * @return void
	 */
	public function testAuditEntriesRecordedInOrder(): void {
		$abilities = [['id' => 'xpid', 'name' => 'Experience', 'base' => 10]];
		$xpAwards = [
			['id' => 'a1', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 4, 'reason' => 'attendance'],
		];
		$service = $this->makeService(abilities: $abilities, xpAwards: $xpAwards);

		$result = $service->calculateCharacter(['id' => 'char-1', 'name' => 'Hero']);
		$audit = $result['stats']['xpid']['audit'];
		self::assertCount(expectedCount: 1, haystack: $audit);
		self::assertSame(expected: 'xpAward', actual: $audit[0]['type']);
		self::assertSame(expected: 10, actual: $audit[0]['old']);
		self::assertSame(expected: 14, actual: $audit[0]['new']);
		self::assertSame(expected: 'a1', actual: $audit[0]['award']['id']);
		self::assertSame(expected: 4, actual: $audit[0]['award']['amount']);
	}

	/**
	 * Awards applied after effects.
	 *
	 * @return void
	 */
	public function testAwardsAppliedAfterEffects(): void {
		// XP base 0, a skill grants +2 XP via effect, then award +5 → 7.
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 0]];
		$effects = [['id' => 'e1', 'name' => 'Bonus', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['xpid']]];
		$skills = [['id' => 's1', 'name' => 'S1', 'effects' => ['e1']]];
		$xpAwards = [['id' => 'a1', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 5]];
		$service = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills, xpAwards: $xpAwards);

		$result = $service->calculateCharacter(['id' => 'char-1', 'skills' => ['s1']]);
		self::assertSame(expected: 7, actual: $result['stats']['xpid']['value']);
		// Audit: effect first, then award.
		$audit = $result['stats']['xpid']['audit'];
		self::assertSame(expected: 'effect', actual: $audit[0]['type']);
		self::assertSame(expected: 'xpAward', actual: $audit[1]['type']);
	}

	/**
	 * A skill effect, an event effect and an award land on XP in that order,
	 * and the total is base - 10 + 2 + 5.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-awards-and-effects-combine-in-deterministic-order
	 *
	 * @return void
	 */
	public function testSkillEffectEventEffectAndAwardCombineInOrder(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 20]];
		$effects = [
			['id' => 'cost', 'name' => 'XP Cost', 'modifier' => 10, 'modification' => 'negative', 'abilities' => ['xpid']],
			['id' => 'feast', 'name' => 'Feast', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['xpid']],
		];
		$skills = [['id' => 's1', 'name' => 'Veteran', 'effects' => ['cost']]];
		$events = [['id' => 'ev-1', 'name' => 'Winter Court', 'effects' => ['feast']]];
		$xpAwards = [['id' => 'a1', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 5]];
		$service = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills, xpAwards: $xpAwards, events: $events);

		$result = $service->calculateCharacter(['id' => 'char-1', 'skills' => ['s1'], 'events' => ['ev-1']]);

		self::assertSame(expected: 20 - 10 + 2 + 5, actual: $result['stats']['xpid']['value']);
		$audit = $result['stats']['xpid']['audit'];
		self::assertSame(
			expected: [['effect', 'skill'], ['effect', 'event'], ['xpAward', null]],
			actual: array_map(static fn (array $entry): array => [$entry['type'], $entry['source'] ?? null], $audit)
		);
	}

	/**
	 * Two awards for one character and event stay two records: both count, and each is its own audit entry after the effect entries.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-multiple-awards-per-character-per-event
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-awards-raise-the-computed-xp
	 *
	 * @return void
	 */
	public function testTwoAwardsForTheSameEventBothCountAndAreAuditedAfterTheEffects(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 0]];
		$effects   = [['id' => 'e1', 'name' => 'Bonus', 'modifier' => 1, 'modification' => 'positive', 'abilities' => ['xpid']]];
		$skills    = [['id' => 's1', 'name' => 'S1', 'effects' => ['e1']]];
		$xpAwards  = [
			['id' => 'a1', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 3, 'reason' => 'Full attendance'],
			['id' => 'a2', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 1, 'reason' => 'Carried the finale plot'],
		];
		$service   = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills, xpAwards: $xpAwards);

		$result = $service->calculateCharacter(['id' => 'char-1', 'skills' => ['s1']]);

		self::assertSame(expected: 5, actual: $result['stats']['xpid']['value']);
		$audit = $result['stats']['xpid']['audit'];
		self::assertSame(expected: ['effect', 'xpAward', 'xpAward'], actual: array_column($audit, 'type'));
		self::assertSame(expected: ['a1', 'a2'], actual: [$audit[1]['award']['id'], $audit[2]['award']['id']]);
		self::assertSame(expected: [4, 5], actual: [$audit[2]['old'], $audit[2]['new']]);
	}//end testTwoAwardsForTheSameEventBothCountAndAreAuditedAfterTheEffects()

	/**
	 * XP is the fifth stage: the event effect comes first, then one entry per award, and other abilities are left alone.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-xp-awards-applied-as-the-fifth-stage
	 *
	 * @return void
	 */
	public function testXpAwardsAreAppliedAsTheFifthStageAndLeaveOtherAbilitiesAlone(): void {
		$abilities = [
			['id' => 'xpid', 'name' => 'XP', 'base' => 0],
			['id' => 'strid', 'name' => 'Strength', 'base' => 4],
		];
		$effects = [['id' => 'feast', 'name' => 'Feast', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['xpid']]];
		$events = [['id' => 'ev-1', 'name' => 'Winter Court', 'effects' => ['feast']]];
		$xpAwards = [
			['id' => 'a1', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 3],
			['id' => 'a2', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 1],
		];
		$service = $this->makeService(abilities: $abilities, effects: $effects, xpAwards: $xpAwards, events: $events);

		$result = $service->calculateCharacter(['id' => 'char-1', 'events' => ['ev-1']]);

		self::assertSame(expected: 6, actual: $result['stats']['xpid']['value']);
		self::assertSame(
			expected: ['effect', 'xpAward', 'xpAward'],
			actual: array_column($result['stats']['xpid']['audit'], 'type')
		);
		self::assertSame(expected: 4, actual: $result['stats']['strid']['value']);
		self::assertSame(expected: [], actual: $result['stats']['strid']['audit']);
	}

	/**
	 * Four stage regression unchanged when no awards.
	 *
	 * @return void
	 */
	public function testFourStageRegressionUnchangedWhenNoAwards(): void {
		// No awards → arithmetic and audit identical to pre-feature behaviour.
		$abilities = [['id' => 'str', 'name' => 'Strength', 'base' => 10]];
		$effects = [['id' => 'e1', 'name' => 'Buff', 'modifier' => 3, 'modification' => 'positive', 'abilities' => ['str']]];
		$skills = [['id' => 's1', 'name' => 'S1', 'effects' => ['e1']]];
		$service = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills, xpAwards: []);

		$result = $service->calculateCharacter(['id' => 'char-1', 'skills' => ['s1']]);
		self::assertSame(expected: 13, actual: $result['stats']['str']['value']);
		self::assertCount(expectedCount: 1, haystack: $result['stats']['str']['audit']);
		self::assertSame(expected: 'effect', actual: $result['stats']['str']['audit'][0]['type']);
	}

	/**
	 * Award for other character ignored.
	 *
	 * @return void
	 */
	public function testAwardForOtherCharacterIgnored(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 0]];
		$xpAwards = [['id' => 'a1', 'character' => 'other-char', 'event' => 'ev-1', 'amount' => 5]];
		$service = $this->makeService(abilities: $abilities, xpAwards: $xpAwards);

		$result = $service->calculateCharacter(['id' => 'char-1', 'name' => 'Hero']);
		self::assertSame(expected: 0, actual: $result['stats']['xpid']['value']);
	}

	/**
	 * An award whose event is gone still counts; one whose character is gone is ignored.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-dangling-award-references-are-skipped-gracefully
	 *
	 * @return void
	 */
	public function testDanglingAwardReferencesAreSkippedGracefully(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 0]];
		$xpAwards = [
			['id' => 'a1', 'character' => 'char-1', 'event' => 'gone-event', 'amount' => 4],
			['id' => 'a2', 'character' => 'gone-character', 'event' => 'ev-1', 'amount' => 9],
			['id' => 'a3', 'character' => 'char-1', 'amount' => 2],
		];
		$service = $this->makeService(abilities: $abilities, xpAwards: $xpAwards);

		$result = $service->calculateCharacter(['id' => 'char-1', 'name' => 'Hero']);

		self::assertSame(expected: 6, actual: $result['stats']['xpid']['value']);
		self::assertCount(expectedCount: 2, haystack: $result['stats']['xpid']['audit']);
	}

	/**
	 * No XP ability means no crash.
	 *
	 * @return void
	 */
	public function testNoXpAbilityMeansNoCrash(): void {
		// Award present but no XP ability → graceful no-op.
		$abilities = [['id' => 'str', 'name' => 'Strength', 'base' => 5]];
		$xpAwards = [['id' => 'a1', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 5]];
		$service = $this->makeService(abilities: $abilities, xpAwards: $xpAwards);

		$result = $service->calculateCharacter(['id' => 'char-1', 'name' => 'Hero']);
		self::assertSame(expected: 5, actual: $result['stats']['str']['value']);
	}

	/**
	 * Non numeric amount skipped.
	 *
	 * @return void
	 */
	public function testNonNumericAmountSkipped(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 2]];
		$xpAwards = [
			['id' => 'a1', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 'oops'],
			['id' => 'a2', 'character' => 'char-1', 'event' => 'ev-2', 'amount' => 3],
		];
		$service = $this->makeService(abilities: $abilities, xpAwards: $xpAwards);

		$result = $service->calculateCharacter(['id' => 'char-1', 'name' => 'Hero']);
		self::assertSame(expected: 5, actual: $result['stats']['xpid']['value']);
	}

	/**
	 * Character without id gets no awards.
	 *
	 * @return void
	 */
	public function testCharacterWithoutIdGetsNoAwards(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 0]];
		$xpAwards = [['id' => 'a1', 'character' => 'char-1', 'event' => 'ev-1', 'amount' => 5]];
		$service = $this->makeService(abilities: $abilities, xpAwards: $xpAwards);

		$result = $service->calculateCharacter(['name' => 'No Id']);
		self::assertSame(expected: 0, actual: $result['stats']['xpid']['value']);
	}
}
