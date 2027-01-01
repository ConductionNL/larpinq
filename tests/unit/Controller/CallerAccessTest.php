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
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The administrator check is the group manager's answer for that uid.
 */
#[CoversClass(CallerAccess::class)]
class CallerAccessTest extends TestCase {

	/**
	 * Only the uid the group manager names an administrator is one.
	 *
	 * @return void
	 */
	public function testIsAdminIsTheGroupManagersAnswer(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->exactly(2))->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$access = new CallerAccess(userSession: $this->createMock(IUserSession::class), groupManager: $groups);

		$this->assertTrue(condition: $access->isAdmin(uid: 'admin'));
		$this->assertFalse(condition: $access->isAdmin(uid: 'anna'));
	}//end testIsAdminIsTheGroupManagersAnswer()

	/**
	 * Nobody signed in is never an administrator, and the group manager is not asked.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsNotTheCurrentAdmin(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');
		$access = new CallerAccess(userSession: $session, groupManager: $groups);

		$this->assertFalse(condition: $access->currentUserIsAdmin());
	}//end testNobodySignedInIsNotTheCurrentAdmin()

	/**
	 * The signed-in user is an administrator exactly when the group manager says their uid is.
	 *
	 * @return void
	 */
	public function testTheSignedInUserIsAdminWhenTheGroupManagerSaysSo(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');

		foreach (['admin' => true, 'anna' => false] as $uid => $expected) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session = $this->createMock(IUserSession::class);
			$session->method('getUser')->willReturn($user);
			$access = new CallerAccess(userSession: $session, groupManager: $groups);

			$this->assertSame(expected: $expected, actual: $access->currentUserIsAdmin());
		}
	}//end testTheSignedInUserIsAdminWhenTheGroupManagerSaysSo()
}//end class
