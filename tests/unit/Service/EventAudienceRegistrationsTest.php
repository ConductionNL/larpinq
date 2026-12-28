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
 * The registrations an event message audience selects, read for one event with the app's authority.
 */
#[CoversClass(EventAudienceRegistrations::class)]
#[UsesClass(EventAudience::class)]
class EventAudienceRegistrationsTest extends TestCase {

	/**
	 * The OpenRegister reader.
	 *
	 * @var RegisterObjectFetcher&MockObject
	 */
	private RegisterObjectFetcher&MockObject $fetcher;

	/**
	 * The object types the reader was asked for, in order.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * Build the reader mock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fetcher = $this->createMock(RegisterObjectFetcher::class);
		$this->asked = [];
	}//end setUp()

	/**
	 * The registrations the reader returns for an event, and the rows of the other schemas.
	 *
	 * @param array<string, list<array<string, mixed>>> $rowsBySchema The rows per object type.
	 *
	 * @return void
	 */
	private function serve(array $rowsBySchema): void {
		$this->fetcher->method('getObjectsWithAppAuthority')->willReturnCallback(
			function (string $objectType, array $filters, ?int $limit = null) use ($rowsBySchema): array {
				$this->asked[] = $objectType;
				$this->assertSame(['event' => 'ev-1'], $filters, 'every read is scoped to the one event');
				$this->assertSame(2000, $limit);

				return $rowsBySchema[$objectType] ?? [];
			}
		);
	}//end serve()

	/**
	 * The audience is normalised by the audience rules.
	 *
	 * @return void
	 */
	public function testNormaliseDelegatesToTheAudienceRules(): void {
		$service = new EventAudienceRegistrations(fetcher: $this->fetcher, audience: new EventAudience());

		$this->assertSame(
			['statuses' => ['accepted'], 'checkedIn' => false, 'paymentOpen' => true, 'ticketRoles' => ['crew']],
			$service->normalise(raw: ['statuses' => ['declined'], 'paymentOpen' => true, 'ticketRoles' => ['crew', 'boss']])
		);
	}//end testNormaliseDelegatesToTheAudienceRules()

	/**
	 * Without an event id nothing is read and nothing is selected.
	 *
	 * @return void
	 */
	public function testSelectWithoutAnEventReadsNothing(): void {
		$this->fetcher->expects($this->never())->method('getObjectsWithAppAuthority');
		$service = new EventAudienceRegistrations(fetcher: $this->fetcher, audience: new EventAudience());

		$this->assertSame([], $service->select(eventId: '', audience: $service->normalise(raw: [])));
	}//end testSelectWithoutAnEventReadsNothing()

	/**
	 * A plain audience selects by status and reads no ticket types or attendance.
	 *
	 * @return void
	 */
	public function testSelectKeepsTheRegistrationsOfTheAudienceStatus(): void {
		$this->fetcher->expects($this->once())->method('getObjectsWithAppAuthority')->with(
			'registration',
			['event' => 'ev-1'],
			2000
		)->willReturn([
			['id' => 'r1', 'status' => 'accepted'],
			['id' => 'r2', 'status' => 'waitlisted'],
			['id' => 'r3', 'status' => 'accepted'],
		]);
		$service = new EventAudienceRegistrations(fetcher: $this->fetcher, audience: new EventAudience());

		$selected = $service->select(eventId: 'ev-1', audience: $service->normalise(raw: []));

		$this->assertSame(['r1', 'r3'], array_column($selected, 'id'));
	}//end testSelectKeepsTheRegistrationsOfTheAudienceStatus()

	/**
	 * Ticket roles are read when the audience names roles, and only a matching role is kept.
	 *
	 * @return void
	 */
	public function testSelectReadsTicketRolesWhenTheAudienceAsksForThem(): void {
		$this->serve([
			'registration' => [
				['id' => 'r1', 'status' => 'accepted', 'ticketType' => 't1'],
				['id' => 'r2', 'status' => 'accepted', 'ticketType' => 't2'],
				['id' => 'r3', 'status' => 'accepted', 'ticketType' => 'unknown'],
			],
			'tickettype' => [['id' => 't1', 'role' => 'crew'], ['id' => 't2', 'role' => 'player']],
		]);
		$service = new EventAudienceRegistrations(fetcher: $this->fetcher, audience: new EventAudience());

		$selected = $service->select(eventId: 'ev-1', audience: $service->normalise(raw: ['ticketRoles' => ['crew']]));

		$this->assertSame(['r1'], array_column($selected, 'id'));
		$this->assertSame(['registration', 'tickettype'], $this->asked);
	}//end testSelectReadsTicketRolesWhenTheAudienceAsksForThem()

	/**
	 * Attendance is read when the audience asks for checked-in characters; only a checked-in row counts.
	 *
	 * @return void
	 */
	public function testSelectKeepsOnlyCheckedInCharacters(): void {
		$this->serve([
			'registration' => [
				['id' => 'r1', 'status' => 'accepted', 'character' => 'c1'],
				['id' => 'r2', 'status' => 'accepted', 'character' => 'c2'],
				['id' => 'r3', 'status' => 'accepted', 'character' => 'c3'],
			],
			'attendance' => [
				['character' => 'c1', 'status' => 'checked-in'],
				['character' => 'c2', 'status' => 'expected'],
			],
		]);
		$service = new EventAudienceRegistrations(fetcher: $this->fetcher, audience: new EventAudience());

		$selected = $service->select(eventId: 'ev-1', audience: $service->normalise(raw: ['checkedIn' => true]));

		$this->assertSame(['r1'], array_column($selected, 'id'));
		$this->assertSame(['registration', 'attendance'], $this->asked);
	}//end testSelectKeepsOnlyCheckedInCharacters()
}//end class
