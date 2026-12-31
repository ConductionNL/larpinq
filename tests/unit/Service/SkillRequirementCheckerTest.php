<?php

/**
 * Unit tests for SkillRequirementChecker.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\IdListNormaliser;
use OCA\Larpinq\Service\SkillRequirementChecker;
use OCA\Larpinq\Service\SkillUnderCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Per-requirement results of one newly assigned skill against a character context.
 */
#[CoversClass(SkillRequirementChecker::class)]
class SkillRequirementCheckerTest extends TestCase {

	/**
	 * The checker under test, with the real normaliser.
	 *
	 * @var SkillRequirementChecker
	 */
	private SkillRequirementChecker $checker;

	/**
	 * Build the checker.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->checker = new SkillRequirementChecker(idList: new IdListNormaliser());
	}//end setUp()

	/**
	 * A skill without requirements yields no entries.
	 *
	 * @return void
	 */
	public function testSkillWithoutRequirementsYieldsNoEntries(): void {
		$subject = new SkillUnderCheck(skillId: 's1', skill: ['name' => 'Swim'], overridden: false);

		$this->assertSame(expected: [], actual: $this->checker->check(subject: $subject, context: []));
	}//end testSkillWithoutRequirementsYieldsNoEntries()

	/**
	 * A required skill the character has passes, a missing one is unmet, an unknown one unresolvable.
	 *
	 * @return void
	 */
	public function testRequiredSkillsPassUnmetAndUnresolvable(): void {
		$subject = new SkillUnderCheck(
			skillId: 's1',
			skill: ['requiredSkills' => ['a', ['id' => 'b'], 'ghost']],
			overridden: false
		);
		$context = [
			'skills'    => ['a'],
			'allSkills' => ['a' => ['name' => 'Alpha'], 'b' => ['name' => 'Beta']],
		];

		$entries = $this->checker->check(subject: $subject, context: $context);

		$this->assertSame(
			expected: [
				['skill' => 's1', 'type' => 'requiredSkill', 'target' => 'a', 'targetName' => 'Alpha', 'status' => 'passed', 'current' => 0, 'required' => 0],
				['skill' => 's1', 'type' => 'requiredSkill', 'target' => 'b', 'targetName' => 'Beta', 'status' => 'unmet', 'current' => 0, 'required' => 0],
				['skill' => 's1', 'type' => 'requiredSkill', 'target' => 'ghost', 'targetName' => '', 'status' => 'unresolvable',
					'current' => 0, 'required' => 0],
			],
			actual: $entries
		);
	}//end testRequiredSkillsPassUnmetAndUnresolvable()

	/**
	 * An unmet requirement under a GM override is reported as overridden, never passed.
	 *
	 * @return void
	 */
	public function testOverrideReportsUnmetRequirementAsOverridden(): void {
		$subject = new SkillUnderCheck(skillId: 's1', skill: ['requiredSkills' => ['b']], overridden: true);
		$context = ['skills' => [], 'allSkills' => ['b' => ['name' => 'Beta']]];

		$entries = $this->checker->check(subject: $subject, context: $context);

		$this->assertSame(expected: 'overridden', actual: $entries[0]['status']);
	}//end testOverrideReportsUnmetRequirementAsOverridden()

	/**
	 * Required stats compare the computed value with requiredScore and carry both numbers.
	 *
	 * @return void
	 */
	public function testRequiredStatsCompareValueWithRequiredScore(): void {
		$subject = new SkillUnderCheck(
			skillId: 's2',
			skill: ['requiredStats' => ['str', 'dex', 'wis'], 'requiredScore' => 5],
			overridden: false
		);
		$context = [
			'stats' => [
				'str' => ['name' => 'Strength', 'value' => 5],
				'dex' => ['name' => 'Dexterity', 'value' => 4],
			],
		];

		$entries = $this->checker->check(subject: $subject, context: $context);

		$this->assertSame(
			expected: [
				['skill' => 's2', 'type' => 'requiredStat', 'target' => 'str', 'targetName' => 'Strength', 'status' => 'passed', 'current' => 5, 'required' => 5],
				['skill' => 's2', 'type' => 'requiredStat', 'target' => 'dex', 'targetName' => 'Dexterity', 'status' => 'unmet', 'current' => 4, 'required' => 5],
				['skill' => 's2', 'type' => 'requiredStat', 'target' => 'wis', 'targetName' => '', 'status' => 'unresolvable', 'current' => 0, 'required' => 5],
			],
			actual: $entries
		);
	}//end testRequiredStatsCompareValueWithRequiredScore()

	/**
	 * Conditions and effects are checked against their own pools and are always resolved.
	 *
	 * @return void
	 */
	public function testConditionsAndEffectsCheckMembershipOfTheirOwnPool(): void {
		$subject = new SkillUnderCheck(
			skillId: 's3',
			skill: ['requiredConditions' => ['blind', 'deaf'], 'requiredEffects' => ['haste']],
			overridden: false
		);
		$context = ['conditions' => ['blind'], 'effects' => ['blind']];

		$entries = $this->checker->check(subject: $subject, context: $context);

		$this->assertSame(
			expected: [
				['skill' => 's3', 'type' => 'requiredCondition', 'target' => 'blind', 'targetName' => '', 'status' => 'passed', 'current' => 0, 'required' => 0],
				['skill' => 's3', 'type' => 'requiredCondition', 'target' => 'deaf', 'targetName' => '', 'status' => 'unmet', 'current' => 0, 'required' => 0],
				['skill' => 's3', 'type' => 'requiredEffect', 'target' => 'haste', 'targetName' => '', 'status' => 'unmet', 'current' => 0, 'required' => 0],
			],
			actual: $entries
		);
	}//end testConditionsAndEffectsCheckMembershipOfTheirOwnPool()

	/**
	 * Entries come out in order: skills, then stats, then conditions, then effects.
	 *
	 * @return void
	 */
	public function testEntriesAreOrderedSkillsStatsConditionsEffects(): void {
		$subject = new SkillUnderCheck(
			skillId: 's4',
			skill: [
				'requiredEffects'    => ['e'],
				'requiredConditions' => ['c'],
				'requiredStats'      => ['str'],
				'requiredSkills'     => ['a'],
			],
			overridden: false
		);

		$entries = $this->checker->check(
			subject: $subject,
			context: ['allSkills' => ['a' => []], 'stats' => ['str' => ['value' => 1]]]
		);

		$this->assertSame(
			expected: ['requiredSkill', 'requiredStat', 'requiredCondition', 'requiredEffect'],
			actual: array_column($entries, 'type')
		);
	}//end testEntriesAreOrderedSkillsStatsConditionsEffects()
}//end class
