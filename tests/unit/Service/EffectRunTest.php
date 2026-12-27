<?php

/**
 * EffectRun: the abilities, their audit trails and the effects applied in one run.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EffectRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EffectRun::class)]
class EffectRunTest extends TestCase {

	/**
	 * @return array<string,array{value:int,audit:array<int,array<string,mixed>>}>
	 */
	private static function abilities(): array {
		return [
			'strength' => ['value' => 3, 'audit' => [['type' => 'base'], ['type' => 'item']]],
			'wits' => ['value' => 5, 'audit' => []],
		];
	}

	public function testAuditCountsCountTheEntriesPerAbility(): void {
		$run = new EffectRun(abilities: self::abilities(), effects: []);

		self::assertSame(['strength' => 2, 'wits' => 0], $run->auditCounts());
	}

	public function testANewRunHasAppliedNothing(): void {
		$run = new EffectRun(abilities: self::abilities(), effects: ['e1']);

		self::assertSame([], $run->applied);
		self::assertSame(['e1'], $run->effects);
	}

	public function testTagSinceTagsOnlyTheEntriesAddedAfterTheCounts(): void {
		$run = new EffectRun(abilities: self::abilities(), effects: []);
		$counts = $run->auditCounts();
		$run->abilities['strength']['audit'][] = ['type' => 'condition'];
		$run->abilities['wits']['audit'][] = ['type' => 'condition'];

		$run->tagSince(auditCounts: $counts, tag: ['effect' => 'curse']);

		self::assertSame(['type' => 'base'], $run->abilities['strength']['audit'][0]);
		self::assertSame(['type' => 'item'], $run->abilities['strength']['audit'][1]);
		self::assertSame(['type' => 'condition', 'effect' => 'curse'], $run->abilities['strength']['audit'][2]);
		self::assertSame(['type' => 'condition', 'effect' => 'curse'], $run->abilities['wits']['audit'][0]);
	}

	public function testTagSinceTagsEverythingForAnAbilityMissingFromTheCounts(): void {
		$run = new EffectRun(abilities: self::abilities(), effects: []);
		$run->abilities['wits']['audit'][] = ['type' => 'item'];

		$run->tagSince(auditCounts: [], tag: ['effect' => 'ring']);

		self::assertSame(['type' => 'base', 'effect' => 'ring'], $run->abilities['strength']['audit'][0]);
		self::assertSame(['type' => 'item', 'effect' => 'ring'], $run->abilities['wits']['audit'][0]);
	}

	public function testATagOverwritesAKeyTheEntryAlreadyHas(): void {
		$run = new EffectRun(abilities: ['a' => ['value' => 1, 'audit' => [['type' => 'item', 'effect' => 'old']]]], effects: []);

		$run->tagSince(auditCounts: [], tag: ['effect' => 'new']);

		self::assertSame('new', $run->abilities['a']['audit'][0]['effect']);
	}

	public function testAnXpAwardRaisesTheValueAndWritesAnAuditEntry(): void {
		$run = new EffectRun(abilities: self::abilities(), effects: []);

		$run->addXpAward(abilityId: 'wits', award: ['id' => 'x1', 'event' => 'ev1', 'amount' => 4, 'reason' => 'saved the village']);

		self::assertSame(9, $run->abilities['wits']['value']);
		self::assertSame(
			[
				'type' => 'xpAward',
				'award' => ['id' => 'x1', 'event' => 'ev1', 'amount' => 4, 'reason' => 'saved the village'],
				'old' => 5,
				'new' => 9,
			],
			$run->abilities['wits']['audit'][0],
		);
	}

	public function testAnXpAwardWithoutFieldsAddsNothingAndKeepsEmptyStrings(): void {
		$run = new EffectRun(abilities: self::abilities(), effects: []);

		$run->addXpAward(abilityId: 'strength', award: []);

		self::assertSame(3, $run->abilities['strength']['value']);
		$entry = $run->abilities['strength']['audit'][2];
		self::assertSame(['id' => '', 'event' => '', 'amount' => 0, 'reason' => ''], $entry['award']);
		self::assertSame(3, $entry['old']);
		self::assertSame(3, $entry['new']);
	}

	public function testANegativeAwardLowersTheValue(): void {
		$run = new EffectRun(abilities: self::abilities(), effects: []);

		$run->addXpAward(abilityId: 'strength', award: ['amount' => -2]);

		self::assertSame(1, $run->abilities['strength']['value']);
	}
}
