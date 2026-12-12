<?php

/**
 * CallerAccess asks the group manager whether a user is an administrator.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/character-builds/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Controller;

use OCA\Larpinq\Controller\CallerAccess;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The administrator check is the group manager's answer for that uid.
 *
 * @covers \OCA\Larpinq\Controller\CallerAccess
 */
class CallerAccessTest extends TestCase {

	/**
	 * Only the uid the group manager names an administrator is one.
	 *
	 * @return void
	 */
	public function testIsAdminIsTheGroupManagersAnswer(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->expects($this->exactly(2))->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$access = new CallerAccess(userSession: $this->createMock(originalClassName: IUserSession::class), groupManager: $groups);

		$this->assertTrue(condition: $access->isAdmin(uid: 'admin'));
		$this->assertFalse(condition: $access->isAdmin(uid: 'anna'));
	}//end testIsAdminIsTheGroupManagersAnswer()
}//end class
