<?php

/**
 * Larpinq Payment Edge Cases Test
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
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/PaymentWorld.php';

use DateTimeImmutable;
use OCA\Larpinq\Service\PaymentFollowUp;
use OCA\Larpinq\Service\PaymentLeaf;
use OCA\Larpinq\Service\PaymentRequestBuilder;
use OCA\Larpinq\Service\PaymentRequestRefusedException;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Tests\Unit\Support\PaymentWorld;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The paths a payment takes when something is missing or fails: no shillinq,
 * shillinq down, an unreadable event or player, no pay-by date, no code, a
 * registration created already accepted.
 */
class PaymentEdgeCasesTest extends TestCase {

	private const REG = 'e0000000-0000-4000-8000-000000000001';

	/** @var PaymentWorld The world. */
	private PaymentWorld $world;

	/**
	 * Build the doubles and the subject every test starts from.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->world = new PaymentWorld(test: $this);
	}//end setUp()

	/**
	 * A registration created already accepted by a game master asks for its payment.
	 *
	 * @return void
	 */
	public function testACreatedAcceptedRegistrationAsksForPayment(): void {
		$this->world->store->seed(
			'tickettype',
			[
				'id' => PaymentWorld::TICKET,
				'event' => PaymentWorld::EVENT,
				'name' => 'Player',
				'role' => 'player',
				'amount' => 8500,
				'currency' => 'EUR',
				'hidden' => false,
			]
		);
		$created = $this->world->fetcher()->saveObjectWithAppAuthority(
			'registration',
			['event' => PaymentWorld::EVENT, 'player' => PaymentWorld::ANNA, 'playerUid' => 'anna', 'ticketType' => PaymentWorld::TICKET]
		);

		$this->assertSame(expected: 'accepted', actual: $created['status']);
		$this->assertSame(expected: 'open', actual: $this->world->registration(id: (string)$created['id'])['paymentState']);
	}//end testACreatedAcceptedRegistrationAsksForPayment()

	/**
	 * The daily pass: no pay-by date, no request, an unreadable date, a captured
	 * request whose link the registration lacks, and a write that fails.
	 *
	 * @return void
	 */
	public function testTheDailyPassOnIncompleteRegistrations(): void {
		$this->world->seedRegistration(id: self::REG, player: PaymentWorld::ANNA, status: 'accepted', more: ['paymentState' => 'open']);
		$this->world->seedRegistration(
			id: 'e0000000-0000-4000-8000-000000000002',
			player: PaymentWorld::SANNE,
			status: 'accepted',
			more: ['paymentState' => 'open', 'payBy' => 'not a date']
		);
		$this->assertSame(
			expected: ['paid' => 0, 'reminded' => 0, 'expired' => 0, 'none' => 2],
			actual: $this->world->followUp()->daily(now: $this->world->now)
		);

		$this->world->update(id: 'e0000000-0000-4000-8000-000000000003', data: []);
		$this->world->leaf->requests['f1'] = [
			'id' => 'f1',
			'subject' => ['register' => '3', 'schema' => 'registration', 'id' => self::REG],
			'state' => 'captured',
			'amount' => 120,
			'currency' => 'EUR',
			'requestType' => 'other',
			'description' => '',
			'paymentLink' => 'https://pay.example.org/r/f1',
		];
		$this->world->store->objects['registration'][self::REG]['paymentRequestId'] = 'f1';
		$this->world->followUp()->daily(now: $this->world->now);
		$this->assertSame(expected: 'paid', actual: $this->world->registration(id: self::REG)['paymentState']);
		$this->assertSame(expected: 'https://pay.example.org/r/f1', actual: $this->world->registration(id: self::REG)['paymentLink']);

		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjectsWithAppAuthority')->willReturn([['id' => self::REG, 'paymentState' => 'open', 'payBy' => '2026-10-16T00:00:00+00:00']]);
		$fetcher->method('saveObjectWithAppAuthority')->willThrowException(new RuntimeException('database gone'));
		$counts = (new PaymentFollowUp(fetcher: $fetcher, leaf: $this->world->paymentLeaf(), logger: new NullLogger(), invoice: $this->world->invoice()))->daily(
			now: new DateTimeImmutable(datetime: '2026-10-15T10:00:00+00:00')
		);
		$this->assertSame(expected: 0, actual: array_sum($counts), message: 'a failed write is logged and the run goes on');
	}//end testTheDailyPassOnIncompleteRegistrations()

	/**
	 * Without shillinq, or with its registry unreadable, there is no leaf; a
	 * failing list reads as no requests.
	 *
	 * @return void
	 */
	public function testTheLeafWithoutShillinq(): void {
		$this->world->leaf->failList = true;
		$this->assertSame(expected: [], actual: $this->world->paymentLeaf()->requests(registrationId: self::REG));
		$this->assertFalse(condition: $this->world->paymentLeaf()->isRegistrationSubject(subject: null));
		$this->assertTrue(condition: $this->world->paymentLeaf()->isRegistrationSubject(subject: ['register' => '3', 'schema' => 'registration', 'id' => self::REG]));
		$this->assertFalse(condition: $this->world->paymentLeaf()->isRegistrationSubject(subject: ['register' => '3', 'schema' => 'character', 'id' => self::REG]));

		$this->world->shillinq = false;
		try {
			$this->world->paymentLeaf()->create(registrationId: self::REG, payload: []);
			$this->fail(message: 'without shillinq a request cannot be raised');
		} catch (PaymentRequestRefusedException $e) {
			$this->assertSame(expected: 409, actual: $e->getStatus());
		}

		$absent = $this->createMock(originalClassName: ContainerInterface::class);
		$absent->method('has')->willReturn(false);
		$this->assertFalse(condition: (new PaymentLeaf(container: $absent, config: $this->world->config(), logger: new NullLogger()))->available());

		$broken = $this->createMock(originalClassName: ContainerInterface::class);
		$broken->method('has')->willReturn(true);
		$broken->method('get')->willThrowException(new RuntimeException('registry failed'));
		$this->assertFalse(condition: (new PaymentLeaf(container: $broken, config: $this->world->config(), logger: new NullLogger()))->available());
	}//end testTheLeafWithoutShillinq()

	/**
	 * The builder's fallbacks: 14 days without a pay-by date, a kept reference,
	 * a code from the event name or LARP, EUR, and a debtor without a player.
	 *
	 * @return void
	 */
	public function testTheBuilderFallsBack(): void {
		$builder = new PaymentRequestBuilder(
			fetcher: $this->world->fetcher(),
			users: $this->world->users(),
			time: $this->world->clock(),
			logger: new NullLogger()
		);

		$this->assertSame(expected: '2026-10-29T10:00:00+00:00', actual: $builder->payBy(registration: [], event: []));
		$this->assertSame(expected: 'WC26-0042', actual: $builder->reference(registration: ['paymentReference' => 'WC26-0042'], event: []));
		$this->assertStringStartsWith(
			prefix: 'WINT-',
			string: $builder->reference(registration: [], event: ['id' => PaymentWorld::EVENT, 'name' => 'Winter Court'])
		);
		$this->assertStringStartsWith(prefix: 'LARP-', string: $builder->reference(registration: [], event: ['id' => PaymentWorld::EVENT, 'name' => '!']));
		$this->assertSame(expected: $this->world->now, actual: $builder->now());

		$payload = $builder->payload(
			registration: ['lines' => [['amount' => 1000]]],
			event: ['name' => 'Moot'],
			reference: 'M-1',
			payBy: '2026-11-01T00:00:00+00:00'
		);
		$this->assertSame(expected: 'EUR', actual: $payload['currency']);
		$this->assertSame(expected: ['name' => ''], actual: $payload['debtor']);
	}//end testTheBuilderFallsBack()

	/**
	 * A game master's request is refused for an unknown, a pending, or a free
	 * registration; an unreadable event does not stop it.
	 *
	 * @return void
	 */
	public function testAGameMastersRequestIsRefusedWhenItCannotBePaid(): void {
		$this->world->seedRegistration(id: self::REG, player: PaymentWorld::ANNA, status: 'pending');
		$this->world->seedRegistration(id: 'e0000000-0000-4000-8000-000000000002', player: PaymentWorld::SANNE, status: 'accepted', more: ['lines' => []]);
		$cases = ['e0000000-0000-4000-8000-00000000ffff' => 404, self::REG => 409, 'e0000000-0000-4000-8000-000000000002' => 409];
		foreach ($cases as $id => $status) {
			try {
				$this->world->payments()->request(registrationId: $id, actingUid: 'gm');
				$this->fail(message: "{$id} must be refused");
			} catch (PaymentRequestRefusedException $e) {
				$this->assertSame(expected: $status, actual: $e->getStatus(), message: $id);
			}
		}

		$this->world->seedRegistration(
			id: 'e0000000-0000-4000-8000-000000000004',
			player: PaymentWorld::PIETER,
			status: 'accepted',
			more: ['event' => 'a0000000-0000-4000-8000-00000000ffff']
		);
		$raised = $this->world->payments()->request(registrationId: 'e0000000-0000-4000-8000-000000000004', actingUid: 'gm');
		$this->assertSame(expected: 'open', actual: $raised['paymentState'], message: 'the request goes out with the registration\'s own date or 14 days');
	}//end testAGameMastersRequestIsRefusedWhenItCannotBePaid()
	/**
	 * Shillinq refunded or credited a paid request: its registration shows the
	 * same word once, and other requests change nothing (REQ-RCT-003).
	 *
	 * @return void
	 */
	public function testShillinqsRefundOrCreditShowsOnTheRegistration(): void {
		$request = 'f0000000-0000-4000-8000-000000000001';
		$this->world->seedRegistration(
			id: self::REG,
			player: PaymentWorld::ANNA,
			status: 'cancelled',
			more: ['paymentState' => 'paid', 'paymentRequestId' => $request, 'settlement' => 'refund-requested']
		);

		$this->world->followUp()->requestChanged(request: ['id' => $request, 'state' => 'refund_requested']);
		$this->assertSame(expected: 'refund-requested', actual: $this->world->registration(id: self::REG)['settlement']);

		$this->world->followUp()->requestChanged(request: ['id' => 'f0000000-0000-4000-8000-000000000099', 'state' => 'refunded']);
		$this->assertSame(expected: 'refund-requested', actual: $this->world->registration(id: self::REG)['settlement']);

		$this->world->followUp()->requestChanged(request: ['id' => $request, 'state' => 'refunded']);
		$this->assertSame(expected: 'refunded', actual: $this->world->registration(id: self::REG)['settlement']);
		$this->assertSame(expected: 'paid', actual: $this->world->registration(id: self::REG)['paymentState']);

		$this->world->followUp()->requestChanged(request: ['id' => $request, 'state' => 'credited']);
		$this->assertSame(expected: 'credited', actual: $this->world->registration(id: self::REG)['settlement']);
	}//end testShillinqsRefundOrCreditShowsOnTheRegistration()

	/**
	 * A settlement the registration already shows is not written again.
	 *
	 * @return void
	 */
	public function testASettlementAlreadyShownIsNotWrittenAgain(): void {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjectsWithAppAuthority')->willReturn([['id' => self::REG, 'settlement' => 'refunded']]);
		$fetcher->expects($this->never())->method('saveObjectWithAppAuthority');

		(new PaymentFollowUp(fetcher: $fetcher, leaf: $this->world->paymentLeaf(), logger: new NullLogger(), invoice: $this->world->invoice()))
			->requestChanged(request: ['id' => 'f1', 'state' => 'refunded']);
	}//end testASettlementAlreadyShownIsNotWrittenAgain()

	/**
	 * The daily pass reads the registration's own request, not another request
	 * of the same registration that happens to be paid.
	 *
	 * @return void
	 */
	public function testOnlyTheRegistrationsOwnRequestCounts(): void {
		$this->world->seedRegistration(
			id: self::REG,
			player: PaymentWorld::ANNA,
			status: 'accepted',
			more: ['paymentState' => 'open', 'paymentRequestId' => 'f2']
		);
		foreach (['f1' => 'captured', 'f2' => 'open'] as $id => $state) {
			$this->world->leaf->requests[$id] = [
				'id' => $id,
				'subject' => ['register' => '3', 'schema' => 'registration', 'id' => self::REG],
				'state' => $state,
				'amount' => 120,
				'currency' => 'EUR',
				'requestType' => 'other',
				'description' => '',
				'paymentLink' => 'https://pay.example.org/r/'.$id,
			];
		}

		$this->world->followUp()->daily(now: $this->world->now);
		$this->assertSame(expected: 'open', actual: $this->world->registration(id: self::REG)['paymentState']);
	}//end testOnlyTheRegistrationsOwnRequestCounts()
}//end class
