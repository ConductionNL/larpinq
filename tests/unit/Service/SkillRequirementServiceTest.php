<?php

/**
 * Unit tests for SkillRequirementService.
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
use OCA\Larpinq\Service\IdListNormaliser;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\SkillRequirementChecker;
use OCA\Larpinq\Service\SkillRequirementService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the skill-requirement / XP-budget enforcement logic.
 */
#[CoversClass(SkillRequirementService::class)]
class SkillRequirementServiceTest extends TestCase {

	/** @var LoggerInterface The logger. */
	private LoggerInterface $logger;

	/**
	 * Build the doubles and the subject every test starts from.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * Build a service backed by a CharacterService whose fetcher returns the
	 * given world data. The SkillRequirementService uses the same fetcher.
	 *
	 * @param array $abilities The abilities.
	 * @param array $effects The effects.
	 * @param array $skills The skills.
	 * @param array $conditions The conditions.
	 * @param array $xpAwards The XP awards.
	 *
	 * @return SkillRequirementService The make service.
	 */
	private function makeService(
		array $abilities = [],
		array $effects = [],
		array $skills = [],
		array $conditions = [],
		array $xpAwards = [],
	): SkillRequirementService {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObjects')
			->willReturnCallback(function (string $type) use ($abilities, $effects, $skills, $conditions, $xpAwards): array {
				return match ($type) {
					'ability' => $abilities,
					'effect' => $effects,
					'skill' => $skills,
					'condition' => $conditions,
					'xpAward' => $xpAwards,
					default => [],
				};
			});

		$characterService = new CharacterService(objectFetcher: $fetcher, logger: $this->logger, effectApplier: new EffectApplier());
		$idList = new IdListNormaliser();
		return new SkillRequirementService(
			characterService: $characterService,
			objectFetcher: $fetcher,
			logger: $this->logger,
			checker: new SkillRequirementChecker(idList: $idList),
			idList: $idList
		);
	}

	/**
	 * New character with no skills is valid.
	 *
	 * @return void
	 */
	public function testNewCharacterWithNoSkillsIsValid(): void {
		$service = $this->makeService();
		$result = $service->validate(['skills' => []], []);
		$this->assertTrue(condition: $result['valid']);
		$this->assertSame(expected: [], actual: $result['requirements']);
	}

	/**
	 * Missing prerequisite skill is unmet.
	 *
	 * @return void
	 */
	public function testMissingPrerequisiteSkillIsUnmet(): void {
		$skills = [
			['id' => 'basic', 'name' => 'Basic Swordplay'],
			['id' => 'adv', 'name' => 'Advanced Swordplay', 'requiredSkills' => ['basic']],
		];
		$service = $this->makeService(skills: $skills);

		// Adding only the advanced skill, without basic.
		$result = $service->validate(['skills' => ['adv']], ['skills' => []]);
		$this->assertFalse(condition: $result['valid']);
		$unmet = array_filter($result['requirements'], fn ($r) => $r['status'] === 'unmet');
		$this->assertCount(expectedCount: 1, haystack: $unmet);
		$entry = array_values($unmet)[0];
		$this->assertSame(expected: 'requiredSkill', actual: $entry['type']);
		$this->assertSame(expected: 'basic', actual: $entry['target']);
	}

	/**
	 * Same prerequisite satisfied in one write.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-prerequisite-satisfied-within-the-same-write
	 *
	 * @return void
	 */
	public function testSamePrerequisiteSatisfiedInOneWrite(): void {
		$skills = [
			['id' => 'basic', 'name' => 'Basic Swordplay'],
			['id' => 'adv', 'name' => 'Advanced Swordplay', 'requiredSkills' => ['basic']],
		];
		$service = $this->makeService(skills: $skills);

		// Adding both basic and advanced together is valid.
		$result = $service->validate(['skills' => ['basic', 'adv']], ['skills' => []]);
		$this->assertTrue(condition: $result['valid']);
	}

	/**
	 * Required stat score enforced.
	 *
	 * @return void
	 */
	public function testRequiredStatScoreEnforced(): void {
		$abilities = [['id' => 'str', 'name' => 'Strength', 'base' => 2]];
		$skills = [
			['id' => 'heavy', 'name' => 'Heavy Armor', 'requiredStats' => ['str'], 'requiredScore' => 5],
		];
		$service = $this->makeService(abilities: $abilities, skills: $skills);

		$result = $service->validate(['skills' => ['heavy']], ['skills' => []]);
		$this->assertFalse(condition: $result['valid']);
		$entry = array_values(array_filter($result['requirements'], fn ($r) => $r['type'] === 'requiredStat'))[0];
		$this->assertSame(expected: 'unmet', actual: $entry['status']);
		$this->assertSame(expected: 2, actual: $entry['current']);
		$this->assertSame(expected: 5, actual: $entry['required']);
	}

	/**
	 * The stat threshold is checked against the candidate stats: a skill in the
	 * same write that raises the stat counts towards the requirement.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-required-stat-threshold-met-by-candidate-stats
	 *
	 * @return void
	 */
	public function testRequiredStatThresholdUsesTheCandidateStats(): void {
		$abilities = [['id' => 'str', 'name' => 'Strength', 'base' => 10]];
		$effects = [['id' => 'plus4', 'name' => '+4 Strength', 'modifier' => 4, 'modification' => 'positive', 'abilities' => ['str']]];
		$skills = [
			['id' => 'drill', 'name' => 'Weapon Drill', 'effects' => ['plus4']],
			['id' => 'heavy', 'name' => 'Heavy Armor', 'requiredStats' => ['str'], 'requiredScore' => 12],
		];
		$service = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills);

		$result = $service->validate(['skills' => ['drill', 'heavy']], ['skills' => []]);
		$this->assertTrue(condition: $result['valid']);
		$entry = array_values(array_filter($result['requirements'], fn ($r) => $r['type'] === 'requiredStat'))[0];
		$this->assertSame(expected: 'passed', actual: $entry['status']);
		$this->assertSame(expected: 14, actual: $entry['current']);
	}

	/**
	 * A requirement report validates every held skill as newly added, so a skill
	 * whose threshold was raised after it was assigned is reported as unmet, and
	 * the report leaves the character it reads untouched.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-requirement-report-catches-later-prerequisite-tightening
	 *
	 * @return void
	 */
	public function testReportFlagsASkillWhoseThresholdWasRaisedAfterItWasAssigned(): void {
		$abilities = [['id' => 'str', 'name' => 'Strength', 'base' => 5]];
		$skills = [
			['id' => 'veteran', 'name' => 'War Veteran', 'requiredStats' => ['str'], 'requiredScore' => 20],
		];
		$service = $this->makeService(abilities: $abilities, skills: $skills);
		$character = ['id' => 'old-guard', 'skills' => ['veteran']];

		$report = $service->validate($character, []);

		$entry = array_values(array_filter($report['requirements'], fn ($r) => $r['type'] === 'requiredStat'))[0];
		$this->assertFalse(condition: $report['valid']);
		$this->assertSame(expected: 'unmet', actual: $entry['status']);
		$this->assertSame(expected: 5, actual: $entry['current']);
		$this->assertSame(expected: 20, actual: $entry['required']);
		$this->assertSame(expected: ['id' => 'old-guard', 'skills' => ['veteran']], actual: $character);
	}

	/**
	 * Awards count towards the budget: a character whose XP comes only from
	 * awards can pay for a skill out of them.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-awards-feed-the-skill-purchase-budget
	 *
	 * @return void
	 */
	public function testAwardedXpPaysForASkill(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $type): array => match ($type) {
				'ability' => [['id' => 'xpid', 'name' => 'XP', 'base' => 0]],
				'effect' => [['id' => 'cost5', 'name' => 'XP Cost -5', 'modifier' => 5, 'modification' => 'negative', 'abilities' => ['xpid']]],
				'skill' => [['id' => 'herbs', 'name' => 'Herb Lore', 'effects' => ['cost5']]],
				'xpAward' => [
					['id' => 'a1', 'character' => 'novice', 'event' => 'ev-1', 'amount' => 3],
					['id' => 'a2', 'character' => 'novice', 'event' => 'ev-2', 'amount' => 2],
				],
				default => [],
			}
		);
		$idList = new IdListNormaliser();
		$service = new SkillRequirementService(
			characterService: new CharacterService(objectFetcher: $fetcher, logger: $this->logger, effectApplier: new EffectApplier()),
			objectFetcher: $fetcher,
			logger: $this->logger,
			checker: new SkillRequirementChecker(idList: $idList),
			idList: $idList
		);

		$result = $service->validate(['id' => 'novice', 'skills' => ['herbs']], ['id' => 'novice', 'skills' => []]);
		$this->assertTrue(condition: $result['valid']);
		$this->assertTrue(condition: $result['budget']['ok']);
		$this->assertSame(expected: 0, actual: $result['budget']['value'], message: '3 + 2 awarded - 5 cost');
	}

	/**
	 * XP budget rejects overspend.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-xp-budget-enforced-on-character-assignment
	 */
	public function testXpBudgetRejectsOverspend(): void {
		// XP ability base 5; skill costs 8 via a negative effect → -3.
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 5]];
		$effects = [
			['id' => 'cost', 'name' => 'XP cost', 'modifier' => 8, 'modification' => 'negative', 'abilities' => ['xpid']],
		];
		$skills = [
			['id' => 'expensive', 'name' => 'Expensive Skill', 'effects' => ['cost']],
		];
		$service = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills);

		$result = $service->validate(['skills' => ['expensive']], ['skills' => []]);
		$this->assertFalse(condition: $result['valid']);
		$this->assertFalse(condition: $result['budget']['ok']);
		$this->assertSame(expected: -3, actual: $result['budget']['value']);
		$this->assertSame(expected: 3, actual: $result['budget']['shortfall']);
	}

	/**
	 * XP the character earned from awards pays for a skill: the budget check
	 * uses the engine's XP, awards included.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-awards-feed-the-skill-purchase-budget
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-player-can-read-awards-on-their-character
	 *
	 * @return void
	 */
	public function testAwardsFeedTheSkillPurchaseBudget(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 0]];
		$effects = [
			['id' => 'cost', 'name' => 'XP Cost', 'modifier' => 5, 'modification' => 'negative', 'abilities' => ['xpid']],
		];
		$skills = [['id' => 'lore', 'name' => 'Lore', 'effects' => ['cost']]];
		$awards = [['id' => 'a1', 'character' => 'novice', 'event' => 'ev-1', 'amount' => 5]];

		$withAwards = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills, xpAwards: $awards)
			->validate(['id' => 'novice', 'skills' => ['lore']], ['id' => 'novice', 'skills' => []]);
		$this->assertTrue(condition: $withAwards['valid']);
		$this->assertTrue(condition: $withAwards['budget']['ok']);
		$this->assertSame(expected: 0, actual: $withAwards['budget']['value']);

		$withoutAwards = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills)
			->validate(['id' => 'novice', 'skills' => ['lore']], ['id' => 'novice', 'skills' => []]);
		$this->assertFalse(condition: $withoutAwards['budget']['ok'], message: 'control: without the award the skill is unaffordable');
	}

	/**
	 * XP budget accepts affordable.
	 *
	 * @return void
	 */
	public function testXpBudgetAcceptsAffordable(): void {
		$abilities = [['id' => 'xpid', 'name' => 'Experience Points', 'base' => 10]];
		$effects = [
			['id' => 'cost', 'name' => 'XP cost', 'modifier' => 4, 'modification' => 'negative', 'abilities' => ['xpid']],
		];
		$skills = [
			['id' => 'cheap', 'name' => 'Cheap Skill', 'effects' => ['cost']],
		];
		$service = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills);

		$result = $service->validate(['skills' => ['cheap']], ['skills' => []]);
		$this->assertTrue(condition: $result['valid']);
		$this->assertSame(expected: 6, actual: $result['budget']['value']);
	}

	/**
	 * Validator XP agrees with engine.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-validator-and-engine-agree-on-the-persisted-value
	 */
	public function testValidatorXpAgreesWithEngine(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 20]];
		$effects = [
			['id' => 'cost', 'name' => 'cost', 'modifier' => 7, 'modification' => 'negative', 'abilities' => ['xpid']],
		];
		$skills = [['id' => 's1', 'name' => 'S1', 'effects' => ['cost']]];

		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(function (string $type) use ($abilities, $effects, $skills): array {
			return match ($type) {
				'ability' => $abilities,
				'effect' => $effects,
				'skill' => $skills,
				default => [],
			};
		});
		$engine = new CharacterService(objectFetcher: $fetcher, logger: $this->logger, effectApplier: new EffectApplier());
		$idList = new IdListNormaliser();
		$service = new SkillRequirementService(
			characterService: $engine,
			objectFetcher: $fetcher,
			logger: $this->logger,
			checker: new SkillRequirementChecker(idList: $idList),
			idList: $idList
		);

		$character = ['skills' => ['s1']];
		$calculated = $engine->calculateCharacter($character);
		$engineXp = (int)$calculated['stats']['xpid']['value'];

		$result = $service->validate($character, []);
		$this->assertSame(expected: $engineXp, actual: $result['budget']['value']);
	}

	/**
	 * Dangling prerequisite is unresolvable.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-dangling-prerequisite-reference-does-not-crash-validation
	 *
	 * @return void
	 */
	public function testDanglingPrerequisiteIsUnresolvable(): void {
		$skills = [
			['id' => 'adv', 'name' => 'Advanced', 'requiredSkills' => ['ghost-uuid']],
		];
		$service = $this->makeService(skills: $skills);

		$result = $service->validate(['skills' => ['adv']], ['skills' => []]);
		$this->assertFalse(condition: $result['valid']);
		$entry = array_values(array_filter($result['requirements'], fn ($r) => $r['type'] === 'requiredSkill'))[0];
		$this->assertSame(expected: 'unresolvable', actual: $entry['status']);
	}

	/**
	 * A skill with a missing prerequisite skill and an unmet score itemises both entries.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-missing-required-skill-blocks-assignment
	 *
	 * @return void
	 */
	public function testMissingSkillAndScoreAreBothItemised(): void {
		$abilities = [['id' => 'str', 'name' => 'Strength', 'base' => 3]];
		$skills = [
			['id' => 'basic-swordplay', 'name' => 'Basic Swordplay'],
			[
				'id' => 'adv',
				'name' => 'Advanced Swordplay',
				'requiredSkills' => ['basic-swordplay'],
				'requiredStats' => ['str'],
				'requiredScore' => 5,
			],
		];
		$service = $this->makeService(abilities: $abilities, skills: $skills);

		$result = $service->validate(['skills' => ['adv']], ['skills' => []]);

		$this->assertFalse(condition: $result['valid']);
		$byType = [];
		foreach ($result['requirements'] as $entry) {
			$byType[$entry['type']] = $entry;
		}
		$this->assertSame(expected: 'unmet', actual: $byType['requiredSkill']['status']);
		$this->assertSame(expected: 'basic-swordplay', actual: $byType['requiredSkill']['target']);
		$this->assertSame(expected: 'unmet', actual: $byType['requiredStat']['status']);
		$this->assertSame(expected: 3, actual: $byType['requiredStat']['current']);
		$this->assertSame(expected: 5, actual: $byType['requiredStat']['required']);
	}

	/**
	 * A skill that costs more XP than the character has is refused and states the shortfall.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-assignment-rejected-when-xp-budget-is-exceeded
	 *
	 * @return void
	 */
	public function testSkillCostingMoreThanTheEarnedXpIsRefusedWithItsShortfall(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 10]];
		$effects = [
			['id' => 'cost', 'name' => 'XP Cost', 'modifier' => 15, 'modification' => 'negative', 'abilities' => ['xpid']],
		];
		$skills = [['id' => 'smithing', 'name' => 'Master Smithing', 'effects' => ['cost']]];
		$service = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills);

		$result = $service->validate(['skills' => ['smithing']], ['skills' => []]);

		$this->assertFalse(condition: $result['valid']);
		$this->assertFalse(condition: $result['budget']['ok']);
		$this->assertSame(expected: -5, actual: $result['budget']['value']);
		$this->assertSame(expected: 5, actual: $result['budget']['shortfall']);
	}

	/**
	 * An affordable skill passes and leaves the XP the engine computes for the same character.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-affordable-assignment-passes
	 *
	 * @return void
	 */
	public function testAffordableSkillPassesWithTheEnginesRemainingXp(): void {
		$abilities = [['id' => 'xpid', 'name' => 'XP', 'base' => 40]];
		$effects = [
			['id' => 'cost', 'name' => 'XP Cost', 'modifier' => 10, 'modification' => 'negative', 'abilities' => ['xpid']],
		];
		$skills = [['id' => 'shield', 'name' => 'Shield Mastery', 'effects' => ['cost']]];
		$service = $this->makeService(abilities: $abilities, effects: $effects, skills: $skills);

		$result = $service->validate(['skills' => ['shield']], ['skills' => []]);

		$this->assertTrue(condition: $result['valid']);
		$this->assertTrue(condition: $result['budget']['ok']);
		$this->assertSame(expected: 30, actual: $result['budget']['value']);
	}

	/**
	 * Override marks as overridden and valid.
	 *
	 * @return void
	 */
	public function testOverrideMarksAsOverriddenAndValid(): void {
		$skills = [
			['id' => 'basic', 'name' => 'Basic'],
			['id' => 'adv', 'name' => 'Advanced', 'requiredSkills' => ['basic']],
		];
		$service = $this->makeService(skills: $skills);

		$candidate = [
			'skills' => ['adv'],
			'requirementOverrides' => [
				['skill' => 'adv', 'reason' => 'Story event respec'],
			],
		];
		$result = $service->validate($candidate, ['skills' => []]);
		$this->assertTrue(condition: $result['valid']);
		$entry = array_values(array_filter($result['requirements'], fn ($r) => $r['type'] === 'requiredSkill'))[0];
		$this->assertSame(expected: 'overridden', actual: $entry['status']);
	}

	/**
	 * Empty reason override does not apply.
	 *
	 * @return void
	 */
	public function testEmptyReasonOverrideDoesNotApply(): void {
		$skills = [
			['id' => 'basic', 'name' => 'Basic'],
			['id' => 'adv', 'name' => 'Advanced', 'requiredSkills' => ['basic']],
		];
		$service = $this->makeService(skills: $skills);

		$candidate = [
			'skills' => ['adv'],
			'requirementOverrides' => [['skill' => 'adv', 'reason' => '   ']],
		];
		$result = $service->validate($candidate, ['skills' => []]);
		$this->assertFalse(condition: $result['valid']);
	}

	/**
	 * Removal flags dependent.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-prerequisite-removal-flags-the-dependent-skill
	 * @return void
	 */
	public function testRemovalFlagsDependent(): void {
		$skills = [
			['id' => 'basic', 'name' => 'Basic Swordplay'],
			['id' => 'adv', 'name' => 'Advanced Swordplay', 'requiredSkills' => ['basic']],
		];
		$service = $this->makeService(skills: $skills);

		// Old: both. New: basic removed, adv kept.
		$result = $service->validate(['skills' => ['adv']], ['skills' => ['basic', 'adv']]);
		$this->assertCount(expectedCount: 1, haystack: $result['dependents']);
		$this->assertSame(expected: 'adv', actual: $result['dependents'][0]['skill']);
		$this->assertSame(expected: 'basic', actual: $result['dependents'][0]['missingSkill']);
	}

	/**
	 * No XP ability degrades budget open.
	 *
	 * @return void
	 */
	public function testNoXpAbilityDegradesBudgetOpen(): void {
		// No ability named XP — budget cannot be enforced, never blocks.
		$abilities = [['id' => 'str', 'name' => 'Strength', 'base' => 1]];
		$service = $this->makeService(abilities: $abilities);

		$result = $service->validate(['skills' => []], []);
		$this->assertTrue(condition: $result['budget']['ok']);
		$this->assertSame(expected: '', actual: $result['budget']['ability']);
	}

	/**
	 * An added skill that does not resolve yields exactly one unresolvable
	 * entry and blocks the write.
	 *
	 * @return void
	 */
	public function testUnknownAddedSkillIsOneUnresolvableEntry(): void {
		$service = $this->makeService(skills: [['id' => 'basic', 'name' => 'Basic']]);

		$result = $service->validate(['skills' => ['ghost']], ['skills' => []]);

		$this->assertFalse(condition: $result['valid']);
		$this->assertSame(
			expected: [['skill' => 'ghost', 'type' => 'skill', 'target' => 'ghost', 'status' => 'unresolvable']],
			actual: $result['requirements']
		);
	}

	/**
	 * The full budget block, overspent and affordable, and when no XP ability
	 * resolves.
	 *
	 * @return void
	 */
	public function testBudgetBlockShape(): void {
		$overspent = $this->makeService(abilities: [['id' => 'xp', 'name' => 'XP', 'base' => -4]]);
		$this->assertSame(
			expected: ['ability' => 'xp', 'value' => -4, 'shortfall' => 4, 'ok' => false],
			actual: $overspent->validate(['skills' => []], [])['budget']
		);

		$even = $this->makeService(abilities: [['id' => 'xp', 'name' => 'Experience points', 'base' => 0]]);
		$this->assertSame(
			expected: ['ability' => 'xp', 'value' => 0, 'shortfall' => 0, 'ok' => true],
			actual: $even->validate(['skills' => []], [])['budget']
		);

		$none = $this->makeService();
		$this->assertSame(
			expected: ['ability' => '', 'value' => 0, 'shortfall' => 0, 'ok' => true],
			actual: $none->validate(['skills' => []], [])['budget']
		);
	}

	/**
	 * Malformed overrides are ignored: a non-list, a non-array entry and an
	 * entry without a skill never mark a requirement overridden.
	 *
	 * @return void
	 */
	public function testMalformedOverridesAreIgnored(): void {
		$skills = [
			['id' => 'basic', 'name' => 'Basic'],
			['id' => 'adv', 'name' => 'Advanced', 'requiredSkills' => ['basic']],
		];
		$service = $this->makeService(skills: $skills);

		foreach ([
			'not a list',
			['adv'],
			[['skill' => '', 'reason' => 'Story event']],
			[['reason' => 'Story event']],
			[['skill' => 'basic', 'reason' => 'Wrong skill']],
		] as $overrides) {
			$result = $service->validate(['skills' => ['adv'], 'requirementOverrides' => $overrides], ['skills' => []]);
			$this->assertFalse(condition: $result['valid'], message: json_encode($overrides));
		}

		$kept = $service->validate(
			['skills' => ['adv'], 'requirementOverrides' => ['junk', ['skill' => 'adv', 'reason' => 'Respec']]],
			['skills' => []]
		);
		$this->assertTrue(condition: $kept['valid']);
	}

	/**
	 * Every removed prerequisite of every kept skill is flagged, in order,
	 * with the skill name; an unknown kept skill is skipped.
	 *
	 * @return void
	 */
	public function testRemovalFlagsShape(): void {
		$skills = [
			['id' => 'a', 'name' => 'Alpha'],
			['id' => 'b', 'name' => 'Beta'],
			['id' => 'c', 'requiredSkills' => ['a', 'x', 'b']],
			['id' => 'd', 'name' => 'Delta', 'requiredSkills' => ['b']],
		];
		$service = $this->makeService(skills: $skills);

		$result = $service->validate(['skills' => ['c', 'd', 'ghost']], ['skills' => ['a', 'b', 'c', 'd', 'ghost']]);

		$this->assertSame(
			expected: [
				['skill' => 'c', 'skillName' => '', 'missingSkill' => 'a'],
				['skill' => 'c', 'skillName' => '', 'missingSkill' => 'b'],
				['skill' => 'd', 'skillName' => 'Delta', 'missingSkill' => 'b'],
			],
			actual: $result['dependents']
		);
		$this->assertSame(expected: [], actual: $service->validate(['skills' => ['c']], ['skills' => ['c']])['dependents']);
	}

	/**
	 * When the skills cannot be loaded every added skill is unresolvable and
	 * the failure is logged at debug level.
	 *
	 * @return void
	 */
	public function testUnloadableSkillsDegradeToUnresolvable(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$skillReads = 0;
		$fetcher->method('getObjects')->willReturnCallback(
			static function (string $type) use (&$skillReads): array {
				// The first skill read is the service's own; the stat engine's later read succeeds.
				if ($type === 'skill' && $skillReads++ === 0) {
					throw new \RuntimeException('register down');
				}

				return [];
			}
		);
		$this->logger->expects($this->once())->method('debug')->with(
			'Larpinq: SkillRequirementService could not load skill; degrading to data-only.',
			$this->callback(static fn (array $context): bool => $context['exception'] instanceof \RuntimeException)
		);
		$idList = new IdListNormaliser();
		$service = new SkillRequirementService(
			characterService: new CharacterService(objectFetcher: $fetcher, logger: $this->createMock(LoggerInterface::class), effectApplier: new EffectApplier()),
			objectFetcher: $fetcher,
			logger: $this->logger,
			checker: new SkillRequirementChecker(idList: $idList),
			idList: $idList
		);

		$result = $service->validate(['skills' => ['a']], []);

		$this->assertSame(expected: 'unresolvable', actual: $result['requirements'][0]['status']);
		$this->assertFalse(condition: $result['valid']);
	}

	/**
	 * A stat engine that answers no stats map leaves the budget unenforced, not broken.
	 *
	 * @return void
	 */
	public function testAnEngineWithoutStatsLeavesTheBudgetOpen(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturn([]);
		$engine = $this->createMock(CharacterService::class);
		$engine->expects($this->once())->method('calculateCharacter')->with(['skills' => []])->willReturn(['stats' => 'not computed']);
		$idList = new IdListNormaliser();
		$service = new SkillRequirementService(
			characterService: $engine,
			objectFetcher: $fetcher,
			logger: $this->logger,
			checker: new SkillRequirementChecker(idList: $idList),
			idList: $idList
		);

		$result = $service->validate(['skills' => []], []);

		$this->assertTrue(condition: $result['valid']);
		$this->assertSame(expected: ['ability' => '', 'value' => 0, 'shortfall' => 0, 'ok' => true], actual: $result['budget']);
	}

	/**
	 * A required effect counts when another assigned skill grants it; a skill that is not loaded grants nothing.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md
	 *
	 * @return void
	 */
	public function testARequiredEffectIsMetByAnotherAssignedSkill(): void {
		$skills = [
			['id' => 'attune', 'name' => 'Attunement', 'effects' => ['arcane-sight']],
			['id' => 'ritual', 'name' => 'Ritual Casting', 'requiredEffects' => ['arcane-sight']],
		];
		$service = $this->makeService(effects: [['id' => 'arcane-sight', 'name' => 'Arcane Sight']], skills: $skills);

		$this->assertTrue(condition: $service->validate(['skills' => ['attune', 'ritual']], ['skills' => []])['valid']);

		$without = $service->validate(['skills' => ['gone', 'ritual']], ['skills' => []]);
		$unmet   = array_values(array_filter($without['requirements'], fn ($r) => $r['status'] === 'unmet'));
		$this->assertFalse(condition: $without['valid']);
		$this->assertSame(expected: ['requiredEffect'], actual: array_column($unmet, 'type'));
		$this->assertSame(expected: ['arcane-sight'], actual: array_column($unmet, 'target'));
	}//end testARequiredEffectIsMetByAnotherAssignedSkill()
}//end class
