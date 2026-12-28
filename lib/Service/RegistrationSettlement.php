<?php

/**
 * Larpinq Registration Settlement
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use DateTimeInterface;
use OCA\Larpinq\Event\RegistrationCreditRequested;
use OCA\Larpinq\Event\RegistrationRefundRequested;
use OCA\Larpinq\Kernel\Contracts\RegistrationSettlementInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The money of a cancelled, paid registration (registration-cancel-transfer-refund
 * REQ-RCT-003). Whichever way a paid registration becomes cancelled (the
 * participant, the booker, or a game master on the object page), larpinq asks
 * shillinq for a refund or credit as the event's policy, or the player's choice,
 * says, and records it on the registration. Shillinq holds refunds and credit
 * balances (hydra ADR-107); the ask is a typed event (hydra ADR-041).
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @spec openspec/specs/event-registration/spec.md
 */
class RegistrationSettlement implements RegistrationSettlementInterface {

	private const CANCELLED = 'cancelled';

	/**
	 * Shillinq's state of a request whose money became credit.
	 *
	 * @var string
	 */
	public const CREDITED = 'credited';

	/**
	 * Shillinq's state of a request whose money was paid back.
	 *
	 * @var string
	 */
	public const REFUNDED = 'refunded';

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $fetcher Reads the event, writes the registration.
	 * @param CancellationPolicy $policy What a paid cancellation gets.
	 * @param PaymentRequestBuilder $builder Amount, currency, debtor and the clock.
	 * @param PaymentLeaf $leaf The paid request as shillinq holds it.
	 * @param LoggerInterface $logger The logger.
	 * @param PaymentSettlementCommand $command Sends the refund or credit, to larpinq's listeners and to shillinq.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
		private readonly CancellationPolicy $policy,
		private readonly PaymentRequestBuilder $builder,
		private readonly PaymentLeaf $leaf,
		private readonly LoggerInterface $logger,
		private readonly PaymentSettlementCommand $command,
	) {
	}//end __construct()

	/**
	 * After a registration is stored: settle it when it just became cancelled while paid.
	 *
	 * @param array<string, mixed> $new The stored registration.
	 * @param array<string, mixed>|null $old The registration before, or null on create.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-paid-cancellation-is-refunded-or-credited-through-shillinq-req-rct-003
	 */
	#[\Override]
	public function afterWrite(array $new, ?array $old): void {
		if ($this->needsSettlement(new: $new, old: $old) === false) {
			return;
		}

		$id = (string)($new['id'] ?? '');
		$event = $this->eventOf(registration: $new);
		if ($event === null) {
			return;
		}

		$this->fetcher->saveObjectWithAppAuthority(objectType: 'registration', data: $this->settlementFields(registration: $new, event: $event), uuid: $id);
	}//end afterWrite()

	/**
	 * The event of a registration, or null (and an error log) when it cannot be read.
	 *
	 * @param array<string, mixed> $registration The stored registration.
	 *
	 * @return array<string, mixed>|null The event.
	 */
	private function eventOf(array $registration): ?array {
		try {
			return $this->fetcher->getObject(objectType: 'event', id: (string)($registration['event'] ?? ''));
		} catch (Throwable $e) {
			$this->logger->error(
				'Larpinq: the cancelled, paid registration {id} was not settled: its event could not be read.',
				['id' => (string)($registration['id'] ?? ''), 'exception' => $e]
			);
			return null;
		}
	}//end eventOf()

	/**
	 * Whether a write just cancelled a paid registration that is not settled yet.
	 *
	 * @param array<string, mixed>      $new The stored registration.
	 * @param array<string, mixed>|null $old The registration before, or null on create.
	 *
	 * @return bool True when it needs a settlement.
	 */
	private function needsSettlement(array $new, ?array $old): bool {
		if ((string)($new['status'] ?? '') !== self::CANCELLED || (string)($old['status'] ?? '') === self::CANCELLED) {
			return false;
		}

		return $this->paidAndUnsettled(registration: $new);

	}//end needsSettlement()

	/**
	 * Whether a registration is paid and has no settlement yet.
	 *
	 * @param array<string, mixed> $registration The registration.
	 *
	 * @return bool True when paid and unsettled.
	 */
	private function paidAndUnsettled(array $registration): bool {
		return (string)($registration['paymentState'] ?? '') === RegistrationPaymentService::PAID
			&& (string)($registration['settlement'] ?? '') === '';
	}//end paidAndUnsettled()

	/**
	 * The fields to store for the settlement of a cancelled, paid registration.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param array<string, mixed> $event        Its event.
	 *
	 * @return array<string, string> The fields.
	 */
	private function settlementFields(array $registration, array $event): array {
		$outcome = $this->policy->paidOutcome(event: $event, choice: (string)($registration['settlementChoice'] ?? ''));
		if ($outcome === CancellationPolicy::NONE) {
			return ['settlement' => CancellationPolicy::NONE];
		}

		return [
			'settlement' => $this->handOff(registration: $registration, outcome: $outcome),
			'settlementRequestedAt' => $this->builder->now()->format(DateTimeInterface::ATOM),
		];

	}//end settlementFields()

	/**
	 * Send the refund or credit and say what the registration shows.
	 *
	 * Shillinq answers a credit as booked at once (`credited`) and a refund as
	 * waiting for finance (`refund_requested`; its object event later reads
	 * `refunded`). Without shillinq, or when it refuses, the registration
	 * shows the request as asked, so a game master sees it is still open.
	 *
	 * @param array<string, mixed> $registration The cancelled, paid registration.
	 * @param string $outcome `refund` or `credit`.
	 *
	 * @return string The registration's `settlement`.
	 *
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-paid-cancellation-is-refunded-or-credited-through-shillinq-req-rct-003
	 */
	private function handOff(array $registration, string $outcome): string {
		$reason = 'Registration cancelled';
		$cancelReason = trim((string)($registration['cancelReason'] ?? ''));
		if ($cancelReason !== '') {
			$reason .= ': ' . $cancelReason;
		}

		$state = $this->command->send(event: $this->request(registration: $registration, outcome: $outcome), reason: $reason);
		if ($state === self::CREDITED || $state === self::REFUNDED) {
			return $state;
		}

		return $outcome . '-requested';
	}//end handOff()

	/**
	 * The refund or credit request for a registration.
	 *
	 * @param array<string, mixed> $registration The cancelled, paid registration.
	 * @param string $outcome `refund` or `credit`.
	 *
	 * @return RegistrationRefundRequested|RegistrationCreditRequested The command.
	 */
	private function request(array $registration, string $outcome): RegistrationRefundRequested|RegistrationCreditRequested {
		$args = $this->requestArguments(registration: $registration);
		if ($outcome === CancellationPolicy::CREDIT) {
			return new RegistrationCreditRequested(...$args);
		}

		return new RegistrationRefundRequested(...$args);
	}//end request()

	/**
	 * The constructor arguments shared by the refund and credit requests.
	 *
	 * @param array<string, mixed> $registration The cancelled, paid registration.
	 *
	 * @return array<string, mixed> The arguments, by name.
	 */
	private function requestArguments(array $registration): array {
		$id = (string)($registration['id'] ?? '');
		$requestId = (string)($registration['paymentRequestId'] ?? '');
		return [
			'registrationId' => $id,
			'paymentRequestId' => $requestId,
			'eventId' => (string)($registration['event'] ?? ''),
			'playerId' => (string)($registration['player'] ?? ''),
			'debtor' => $this->builder->debtor(registration: $registration),
			'amount' => $this->paidAmount(registration: $registration, requestId: $requestId),
			'currency' => $this->builder->currency(registration: $registration),
			'subject' => $this->leaf->subject(registrationId: $id),
		];
	}//end requestArguments()

	/**
	 * The amount of the paid request as shillinq holds it, else the registration's price lines.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param string $requestId The paid request.
	 *
	 * @return float The amount in currency units.
	 */
	private function paidAmount(array $registration, string $requestId): float {
		foreach ($this->leaf->requests(registrationId: (string)($registration['id'] ?? '')) as $request) {
			$amount = self::amountOf(request: $request, requestId: $requestId);
			if ($amount !== null) {
				return $amount;
			}
		}

		return round($this->builder->cents(registration: $registration) / 100, 2);
	}//end paidAmount()

	/**
	 * The amount of one payment request when it is the paid one, null otherwise.
	 *
	 * @param array<string, mixed> $request   The payment request.
	 * @param string               $requestId The paid request's id.
	 *
	 * @return float|null The amount, rounded to cents.
	 */
	private static function amountOf(array $request, string $requestId): ?float {
		if ((string)($request['id'] ?? '') !== $requestId || is_numeric($request['amount'] ?? null) === false) {
			return null;
		}

		return round((float)$request['amount'], 2);
	}//end amountOf()
}//end class
