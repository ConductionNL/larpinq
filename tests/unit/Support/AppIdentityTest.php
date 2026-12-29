<?php

/**
 * Unit tests for the app id and the group names the app owns.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Support;

use OCA\Larpinq\Support\AppIdentity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the app id and the four staff role groups other classes create and check.
 */
#[CoversClass(AppIdentity::class)]
final class AppIdentityTest extends TestCase {

	/**
	 * The app id is the one the app ships under.
	 *
	 * @return void
	 */
	public function testAppIdIsLarpinq(): void {
		$this->assertSame(expected: 'larpinq', actual: AppIdentity::APP_ID);
	}//end testAppIdIsLarpinq()

	/**
	 * The staff roles are the four role groups, in the order the repair step creates them.
	 *
	 * @return void
	 */
	public function testStaffRolesAreTheFourRoleGroups(): void {
		$this->assertSame(
			expected: ['larpinq-writers', 'larpinq-rules', 'larpinq-treasurers', 'larpinq-stewards'],
			actual: AppIdentity::STAFF_ROLES
		);
	}//end testStaffRolesAreTheFourRoleGroups()

	/**
	 * The game master and member groups are not staff roles, so inviting staff never grants them by accident.
	 *
	 * @return void
	 */
	public function testGameMasterAndUsersGroupsAreNotStaffRoles(): void {
		$this->assertNotContains(needle: AppIdentity::GM_GROUP, haystack: AppIdentity::STAFF_ROLES);
		$this->assertNotContains(needle: AppIdentity::USERS_GROUP, haystack: AppIdentity::STAFF_ROLES);
		$this->assertSame(expected: 'gamemasters', actual: AppIdentity::GM_GROUP);
		$this->assertSame(expected: 'larpers', actual: AppIdentity::USERS_GROUP);
	}//end testGameMasterAndUsersGroupsAreNotStaffRoles()

	/**
	 * Every group name is unique, so two roles never share one Nextcloud group.
	 *
	 * @return void
	 */
	public function testGroupNamesAreUnique(): void {
		$all = [...AppIdentity::STAFF_ROLES, AppIdentity::GM_GROUP, AppIdentity::USERS_GROUP];
		$this->assertCount(expectedCount: count($all), haystack: array_unique($all));
	}//end testGroupNamesAreUnique()
}//end class
