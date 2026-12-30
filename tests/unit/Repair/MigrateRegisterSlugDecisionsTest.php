<?php

/**
 * Unit tests for the register-slug migration decisions.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Repair
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec exclude No canonical spec covers the larpingapp to larpinq register-slug migration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Repair;

use OCA\Larpinq\Repair\MigrateRegisterSlugDecisions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What the register-slug migration renames, refuses and reads.
 *
 * @spec exclude No canonical spec covers the larpingapp to larpinq register-slug migration.
 */
#[CoversClass(MigrateRegisterSlugDecisions::class)]
class MigrateRegisterSlugDecisionsTest extends TestCase {

	private MigrateRegisterSlugDecisions $decisions;

	protected function setUp(): void {
		$this->decisions = new MigrateRegisterSlugDecisions();
	}

	public function testRenamesWhenOldSlugPresentAndNewAbsent(): void {
		$plan = $this->decisions->plan(['larpingapp' => 'larpinq'], ['larpingapp']);

		self::assertSame(['larpingapp' => 'larpinq'], $plan['renames']);
		self::assertSame([], $plan['refused']);
	}

	public function testDoesNothingWhenOldSlugIsAbsent(): void {
		$plan = $this->decisions->plan(['larpingapp' => 'larpinq'], ['larpinq']);

		self::assertSame([], $plan['renames']);
		self::assertSame([], $plan['refused']);
	}

	public function testRefusesAndRenamesNeitherWhenTargetAlreadyExists(): void {
		$plan = $this->decisions->plan(['larpingapp' => 'larpinq'], ['larpingapp', 'larpinq']);

		self::assertSame([], $plan['renames']);
		self::assertSame(["target slug 'larpinq' already exists"], array_values($plan['refused']));
		self::assertSame(['larpingapp'], array_keys($plan['refused']));
	}

	public function testEarlierRenameIsVisibleToLaterCollisionCheck(): void {
		$plan = $this->decisions->plan(['a' => 'x', 'b' => 'x'], ['a', 'b']);

		self::assertSame(['a' => 'x'], $plan['renames']);
		self::assertSame(["target slug 'x' already exists"], array_values($plan['refused']));
		self::assertSame(['b'], array_keys($plan['refused']));
	}

	public function testSlugsFromCastsMissingAndNullSlugsToEmptyString(): void {
		$slugs = $this->decisions->slugsFrom([['slug' => 'larpinq'], ['slug' => null], ['id' => 3]]);

		self::assertSame(['larpinq', '', ''], $slugs);
	}

	public function testSlugsToReadCoversBothSidesWithoutDuplicates(): void {
		$slugs = $this->decisions->slugsToRead(['a' => 'b', 'b' => 'c']);

		self::assertSame(['a', 'b', 'c'], $slugs);
	}

	public function testPlaceholdersMatchTheParameterCount(): void {
		self::assertSame('?,?,?', $this->decisions->placeholders(3));
		self::assertSame('?', $this->decisions->placeholders(1));
		self::assertSame('', $this->decisions->placeholders(0));
		self::assertSame('', $this->decisions->placeholders(-2));
	}
}
