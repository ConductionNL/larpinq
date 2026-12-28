<?php

/**
 * The caller's standing in one membership write.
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
 * @spec openspec/specs/character-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\MembershipCaller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The two judgements a caller carries are kept apart and read back as given.
 */
#[CoversClass(MembershipCaller::class)]
class MembershipCallerTest extends TestCase {

	/**
	 * Every combination of leading the group and owning the character.
	 *
	 * @return array<string, array{bool, bool}> The leader and owner flags.
	 */
	public static function standings(): array {
		return [
			'leader and owner'  => [true, true],
			'leader only'       => [true, false],
			'owner only'        => [false, true],
			'neither'           => [false, false],
		];
	}//end standings()

	/**
	 * Leading the group and owning the character are independent facts.
	 *
	 * @param bool $isLeader Whether the caller leads the group.
	 * @param bool $isOwner  Whether the caller owns the member character.
	 *
	 * @return void
	 */
	#[DataProvider('standings')]
	public function testKeepsLeaderAndOwnerApart(bool $isLeader, bool $isOwner): void {
		$caller = new MembershipCaller(isLeader: $isLeader, isOwner: $isOwner);

		$this->assertSame($isLeader, $caller->isLeader);
		$this->assertSame($isOwner, $caller->isOwner);
	}//end testKeepsLeaderAndOwnerApart()

	/**
	 * The standing cannot change after the write began.
	 *
	 * @return void
	 */
	public function testStandingIsReadOnly(): void {
		$caller = new MembershipCaller(isLeader: true, isOwner: false);

		$this->expectException(\Error::class);
		// @phpstan-ignore-next-line assignment to a readonly property is the point of this test.
		$caller->isLeader = false;
	}//end testStandingIsReadOnly()
}//end class
