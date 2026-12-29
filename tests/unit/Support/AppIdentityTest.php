<?php

/**
 * The app identity holds the app id and the role names every other class reads, so they must match the app's info.xml and stay distinct.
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

#[CoversClass(AppIdentity::class)]
class AppIdentityTest extends TestCase {

	public function testTheAppIdIsTheIdInInfoXml(): void {
		$info = simplexml_load_file(__DIR__ . '/../../../appinfo/info.xml');

		self::assertNotFalse($info);
		self::assertSame((string)$info->id, AppIdentity::APP_ID);
	}

	public function testTheStaffRolesAreTheFourAppRolesInTheirOrder(): void {
		self::assertSame(
			['larpinq-writers', 'larpinq-rules', 'larpinq-treasurers', 'larpinq-stewards'],
			AppIdentity::STAFF_ROLES
		);
	}

	public function testEveryStaffRoleIsNamedAfterTheApp(): void {
		foreach (AppIdentity::STAFF_ROLES as $role) {
			self::assertStringStartsWith(AppIdentity::APP_ID . '-', $role);
		}
	}

	public function testTheGroupNamesAreDistinctFromTheRolesAndFromEachOther(): void {
		$names = [AppIdentity::GM_GROUP, AppIdentity::USERS_GROUP, ...AppIdentity::STAFF_ROLES];

		self::assertSame('gamemasters', AppIdentity::GM_GROUP);
		self::assertSame('larpers', AppIdentity::USERS_GROUP);
		self::assertCount(count($names), array_unique($names));
	}
}
