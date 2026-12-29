<?php

/**
 * Larpinq Event Audience Registrations Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/event-messages/spec.md#requirement-the-recipients-are-shown-before-sending-req-cmp-002
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EventAudience;
use OCA\Larpinq\Service\EventAudienceRegistrations;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The registrations an event message's audience selects, read for the one event only.
 */
#[CoversClass(EventAudienceRegistrations::class)]
#[UsesClass(EventAudience::class)]
class EventAudienceRegistrationsTest extends TestCase {

	/**
	 * The reader double.
	 *
	 * @var RegisterObjectFetcher&MockObject
	 */
	private RegisterObjectFetcher&MockObject $fetcher;

	/**
	 * Build the double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fetcher = $this->createMock(type: RegisterObjectFetcher::class);
	}//end setUp()

	/**
	 * The service under test, over the real audience rules.
	 *
	 * @return EventAudienceRegistrations
	 */
	private function service(): EventAudienceRegistrations {
		return new EventAudienceRegistrations(fetcher: $this->fetcher, audience: new EventAudience());
	}//end service()

	/**
	 * Answer each object type from a map, recording the filters asked; every read is capped at 2000 rows.
	 *
	 * @param array<string, list<array<string, mixed>>> $rows The rows by object type.
	 * @param array<int, array{0: string, 1: array<string, mixed>}> $asked Filled with each (type, filters) asked.
	 *
	 * @return void
	 */
	private function answer(array $rows, array &$asked): void {
		$this->fetcher->expects($this->atLeastOnce())->method('getObjectsWithAppAuthority')->willReturnCallback(
			function (string $objectType, array $filters, ?int $limit = null) use ($rows, &$asked): array {
				$this->assertSame(2000, $limit);
				$asked[] = [$objectType, $filters];
				return ($rows[$objectType] ?? []);
			}
		);
	}//end answer()

	/**
	 * The audience is normalised by the audience rules.
	 *
	 * @return void
	 */
	public function testTheAudienceIsNormalisedByTheRules(): void {
		$this->fetcher->expects($this->never())->method('getObjectsWithAppAuthority');

		$this->assertSame(
			expected: ['statuses' => ['accepted'], 'checkedIn' => true, 'paymentOpen' => false, 'ticketRoles' => ['crew']],
			actual: $this->service()->normalise(raw: ['checkedIn' => 'true', 'ticketRoles' => ['crew', 'boss']])
		);
	}//end testTheAudienceIsNormalisedByTheRules()

	/**
	 * Without an event nothing is read and nobody is selected.
	 *
	 * @return void
	 */
	public function testNoEventSelectsNobody(): void {
		$this->fetcher->expects($this->never())->method('getObjectsWithAppAuthority');

		$audience = $this->service()->normalise(raw: []);

		$this->assertSame(expected: [], actual: $this->service()->select(eventId: '', audience: $audience));
	}//end testNoEventSelectsNobody()

	/**
	 * A plain audience reads only the event's registrations and keeps the accepted ones.
	 *
	 * @return void
	 */
	public function testAPlainAudienceKeepsTheAcceptedRegistrationsOfTheEvent(): void {
		$asked = [];
		$this->answer(
			rows: [
				'registration' => [
					['id' => 'r1', 'status' => 'accepted'],
					['id' => 'r2', 'status' => 'waitlisted'],
					['id' => 'r3', 'status' => 'accepted'],
				],
			],
			asked: $asked
		);

		$selected = $this->service()->select(eventId: 'e-1', audience: $this->service()->normalise(raw: []));

		$this->assertSame(expected: ['r1', 'r3'], actual: array_column($selected, 'id'));
		$this->assertSame(
			expected: [['registration', ['event' => 'e-1']]],
			actual: $asked,
			message: 'no ticket or attendance rows are read when the audience does not ask'
		);
	}//end testAPlainAudienceKeepsTheAcceptedRegistrationsOfTheEvent()

	/**
	 * A ticket role in the audience reads the event's ticket types and keeps that role only.
	 *
	 * @return void
	 */
	public function testATicketRoleKeepsRegistrationsWithThatRole(): void {
		$asked = [];
		$this->answer(
			rows: [
				'registration' => [
					['id' => 'r1', 'status' => 'accepted', 'ticketType' => 't1'],
					['id' => 'r2', 'status' => 'accepted', 'ticketType' => 't2'],
					['id' => 'r3', 'status' => 'accepted', 'ticketType' => 'unknown'],
				],
				'tickettype'   => [
					['id' => 't1', 'role' => 'crew'],
					['id' => 't2', 'role' => 'player'],
				],
			],
			asked: $asked
		);

		$selected = $this->service()->select(eventId: 'e-1', audience: $this->service()->normalise(raw: ['ticketRoles' => ['crew']]));

		$this->assertSame(expected: ['r1'], actual: array_column($selected, 'id'));
		$this->assertContains(needle: ['tickettype', ['event' => 'e-1']], haystack: $asked);
	}//end testATicketRoleKeepsRegistrationsWithThatRole()

	/**
	 * Checked in means an attendance row with the status checked-in, and only that status counts.
	 *
	 * @return void
	 */
	public function testCheckedInKeepsOnlyCharactersWhoArrived(): void {
		$asked = [];
		$this->answer(
			rows: [
				'registration' => [
					['id' => 'r1', 'status' => 'accepted', 'character' => 'c1'],
					['id' => 'r2', 'status' => 'accepted', 'character' => 'c2'],
					['id' => 'r3', 'status' => 'accepted', 'character' => 'c3'],
				],
				'attendance'   => [
					['character' => 'c1', 'status' => 'checked-in'],
					['character' => 'c2', 'status' => 'expected'],
				],
			],
			asked: $asked
		);

		$selected = $this->service()->select(eventId: 'e-1', audience: $this->service()->normalise(raw: ['checkedIn' => true]));

		$this->assertSame(expected: ['r1'], actual: array_column($selected, 'id'));
		$this->assertContains(needle: ['attendance', ['event' => 'e-1']], haystack: $asked);
	}//end testCheckedInKeepsOnlyCharactersWhoArrived()

	/**
	 * Open payment, role and status combine: a registration must pass every rule.
	 *
	 * @return void
	 */
	public function testEveryRuleMustHold(): void {
		$asked = [];
		$this->answer(
			rows: [
				'registration' => [
					['id' => 'r1', 'status' => 'pending', 'paymentState' => 'open', 'ticketType' => 't1'],
					['id' => 'r2', 'status' => 'pending', 'paymentState' => 'paid', 'ticketType' => 't1'],
					['id' => 'r3', 'status' => 'accepted', 'paymentState' => 'open', 'ticketType' => 't1'],
					['id' => 'r4', 'status' => 'pending', 'paymentState' => 'open', 'ticketType' => 't2'],
				],
				'tickettype'   => [
					['id' => 't1', 'role' => 'npc'],
					['id' => 't2', 'role' => 'player'],
				],
			],
			asked: $asked
		);

		$audience = $this->service()->normalise(raw: ['statuses' => ['pending'], 'paymentOpen' => true, 'ticketRoles' => ['npc']]);

		$selected = $this->service()->select(eventId: 'e-9', audience: $audience);

		$this->assertSame(expected: ['r1'], actual: array_column($selected, 'id'));
	}//end testEveryRuleMustHold()
}//end class
