<?php

/**
 * Who may read and change a registration's check-in code (events-qr-checkin, REQ-EQC-001).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-every-accepted-registration-has-a-check-in-code-req-eqc-001
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The code is readable by game masters and the registration's own player only,
 * and only game masters may change it; OpenRegister enforces the property rule.
 */
class CheckinCodeFragmentTest extends TestCase {

	/**
	 * The checkinCode property as the fragment declares it.
	 *
	 * @return array<string,mixed> The property.
	 */
	private function property(): array {
		$fragment = json_decode(
			json: (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/events-qr-checkin.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);

		return $fragment['components']['schemas']['registration']['properties']['checkinCode'];
	}//end property()

	/**
	 * Another player (Karel) matches neither read rule: only game masters and the player whose uid the registration names.
	 *
	 * @return void
	 */
	public function testOnlyGameMastersAndTheOwnPlayerReadTheCode(): void {
		$authorization = $this->property()['authorization'];

		$this->assertSame(
			expected: [['group' => 'gamemasters'], ['group' => 'larpers', 'match' => ['playerUid' => '$userId']]],
			actual: $authorization['read']
		);
		$this->assertSame(expected: ['gamemasters'], actual: $authorization['update']);
		$this->assertSame(expected: 'explicit', actual: $authorization['reveal']);
	}//end testOnlyGameMastersAndTheOwnPlayerReadTheCode()

	/**
	 * The code has the shape larpinq generates: 26 base32 characters.
	 *
	 * @return void
	 */
	public function testTheCodeHasTheGeneratedShape(): void {
		$this->assertSame(expected: '^[A-Z2-7]{26}$', actual: $this->property()['pattern']);
	}//end testTheCodeHasTheGeneratedShape()
}//end class
