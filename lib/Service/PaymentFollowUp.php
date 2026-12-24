<?php

/**
 * Larpinq Payment Follow-up
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Larpinq\Service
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

namespace OCA\Larpinq\Service;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use OCA\Larpinq\Kernel\Contracts\PaymentFollowUpInterface;
use OCA\Larpinq\Support\ReadsRowText;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * What happens to an open payment after it is asked for
 * (registration-payments-through-shillinq REQ-RPS-002, REQ-RPS-003,
 * REQ-RPS-004): shillinq's capture marks the registration paid; three days
 * before the pay-by date the player is reminded (the registration's
 * `payment-reminder` notification rule sends on `paymentReminderAt`); a day
 * after it, a request that is still not captured cancels the registration as
 * unpaid, which moves the waiting list up. Shillinq's own record decides: a
 * registration is never expired without reading its request first.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @spec openspec/specs/event-registration/spec.md
 */
class PaymentFollowUp implements PaymentFollowUpInterface {
	use ReadsRowText;

	/**
	 * Shillinq's states that mean the money came.
	 *
	 * @var array<int, string>
	 */
	private const CAPTURED = ['captured', 'captured_unapplied'];

	/**
	 * Shillinq's states of a request whose money went back: the registration
	 * shows the same word as its `settlement` (REQ-RCT-003).
	 *
	 * @var array<int, string>
	 */
	private const SETTLED = [RegistrationSettlement::REFUNDED, RegistrationSettlement::CREDITED];

	/**
	 * How shillinq marks a request settled from a bank statement line, and the
	 * payment method a registration then shows.
	 * @var string
	 */
	private const BANK_TRANSFER = 'bank-transfer';

	/**
	 * Days before the pay-by date the player is reminded.
	 *
	 * @var string
	 */
	private const REMIND_BEFORE = 'P3D';

	/**
	 * Days after the pay-by date an unpaid registration expires.
	 *
	 * @var string
	 */
	private const EXPIRE_AFTER = 'P1D';

	/**
	 * Open registrations one daily run reads (hydra ADR-058, bounded).
	 *
	 * @var integer
	 */
	private const PAGE = 500;

	/**
	 * The part shillinq paid from the player's credit (REQ-RCT-005).
	 *
	 * @var RequestCreditShare
	 */
	private readonly RequestCreditShare $credit;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $fetcher Reads and writes the register.
	 * @param PaymentLeaf $leaf Shillinq's payment requests leaf.
	 * @param LoggerInterface $logger The logger.
	 * @param RegistrationInvoice $invoice The invoice shillinq issued on request.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 *
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-credit-pays-towards-the-players-next-registration-req-rct-005
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
		private readonly PaymentLeaf $leaf,
		private readonly LoggerInterface $logger,
		private readonly RegistrationInvoice $invoice,
	) {
		$this->credit = new RequestCreditShare();
	}//end __construct()

	/**
	 * Shillinq changed a payment request of a registration.
	 *
	 * @param array<string, mixed> $request The payment request, with its `id`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-paid-cancellation-is-refunded-or-credited-through-shillinq-req-rct-003
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-credit-pays-towards-the-players-next-registration-req-rct-005
	 */
	public function requestChanged(array $request): void {
		if ($this->moneyBack(request: $request) === true) {
			return;
		}

		$registration = $this->registrationToUpdate(request: $request);
		if ($registration === null) {
			return;
		}

		if ($this->becomesPaid(registration: $registration, request: $request) === true) {
			$this->markPaid(registration: $registration, request: $request);
			return;
		}

		$this->landLater(registration: $registration, request: $request);
	}//end requestChanged()

	/**
	 * Store an invoice shillinq issued later than the request (REQ-RPS-006),
	 * and the part paid from credit (REQ-RCT-005), once.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param array<string, mixed> $request      The payment request.
	 *
	 * @return void
	 */
	private function landLater(array $registration, array $request): void {
		$fields = $this->invoice->fields(registration: $registration, request: $request);
		$fields += $this->credit->fields(registration: $registration, request: $request);
		if ($fields !== []) {
			$this->save(registration: $registration, fields: $fields);
		}
	}//end landLater()

	/**
	 * Whether the request is paid while the registration is not yet marked paid.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param array<string, mixed> $request The payment request.
	 *
	 * @return bool True when the registration is to be marked paid.
	 */
	private function becomesPaid(array $registration, array $request): bool {
		return $this->isPaid(request: $request) === true && $this->textOf(row: $registration, key: 'paymentState') !== RegistrationPaymentService::PAID;
	}//end becomesPaid()

	/**
	 * The registration a changed payment request belongs to, when the request
	 * carries something to update (paid, an invoice or credit), else null.
	 *
	 * @param array<string, mixed> $request The payment request, with its `id`.
	 *
	 * @return array<string, mixed>|null The registration.
	 */
	private function registrationToUpdate(array $request): ?array {
		$requestId = $this->textOf(row: $request, key: 'id');
		if ($requestId === '' || ($this->isPaid(request: $request) === false && $this->hasNews(request: $request) === false)) {
			return null;
		}

		return $this->registrationWithRequest(requestId: $requestId);
	}//end registrationToUpdate()

	/**
	 * The registration a payment request belongs to.
	 *
	 * @param string $requestId The payment request id.
	 *
	 * @return array<string, mixed>|null The registration, null when none carries the request.
	 */
	private function registrationWithRequest(string $requestId): ?array {
		$rows = $this->fetcher->getObjectsWithAppAuthority(objectType: 'registration', filters: ['paymentRequestId' => $requestId], limit: 1);

		return ($rows[0] ?? null);
	}//end registrationWithRequest()

	/**
	 * Whether an unpaid request carries something the registration shows:
	 * an invoice, or a part paid from credit.
	 *
	 * @param array<string, mixed> $request The payment request.
	 *
	 * @return bool True when the registration may need updating.
	 *
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-credit-pays-towards-the-players-next-registration-req-rct-005
	 */
	private function hasNews(array $request): bool {
		if (trim($this->textOf(row: $request, key: 'invoiceReference')) !== '') {
			return true;
		}

		return $this->credit->fields(registration: [], request: $request) !== [];
	}//end hasNews()

	/**
	 * Shillinq refunded or credited a request: the registration it paid shows it once.
	 *
	 * @param array<string, mixed> $request The payment request, with its `id` and `state`.
	 *
	 * @return bool True when the request's money went back, so nothing else follows.
	 *
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-paid-cancellation-is-refunded-or-credited-through-shillinq-req-rct-003
	 */
	private function moneyBack(array $request): bool {
		$requestId = $this->textOf(row: $request, key: 'id');
		$state = $this->textOf(row: $request, key: 'state');
		if ($requestId === '' || in_array($state, self::SETTLED, true) === false) {
			return false;
		}

		$registration = $this->registrationWithRequest(requestId: $requestId);
		if ($registration !== null && $this->textOf(row: $registration, key: 'settlement') !== $state) {
			$this->save(registration: $registration, fields: ['settlement' => $state]);
		}

		return true;
	}//end moneyBack()

	/**
	 * The daily pass over open registrations.
	 *
	 * @param DateTimeImmutable $now The moment of the run.
	 *
	 * @return array<string, int> How many were paid, reminded and expired.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public function daily(DateTimeImmutable $now): array {
		$counts = ['paid' => 0, 'reminded' => 0, 'expired' => 0, 'none' => 0];
		$filters = ['paymentState' => RegistrationPaymentService::OPEN];
		$open = $this->fetcher->getObjectsWithAppAuthority(objectType: 'registration', filters: $filters, limit: self::PAGE);
		foreach ($open as $registration) {
			try {
				$counts[$this->followUp(registration: $registration, now: $now)]++;
			} catch (Throwable $e) {
				$context = ['id' => $this->textOf(row: $registration, key: 'id'), 'exception' => $e];
				$this->logger->error('Larpinq: the payment of registration {id} was not followed up.', $context);
			}
		}

		return $counts;
	}//end daily()

	/**
	 * One open registration: paid, expired, reminded or nothing yet.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param DateTimeImmutable $now The moment of the run.
	 *
	 * @return string What happened.
	 */
	private function followUp(array $registration, DateTimeImmutable $now): string {
		$request = $this->requestOf(registration: $registration);
		if ($request !== null && $this->isPaid(request: $request) === true) {
			$this->markPaid(registration: $registration, request: $request);
			return 'paid';
		}

		$payBy = $this->moment(value: $registration['payBy'] ?? null);
		if ($payBy === null) {
			return 'none';
		}

		return $this->overdueOutcome(registration: $registration, request: $request, payBy: $payBy, now: $now);
	}//end followUp()

	/**
	 * An unpaid registration with a pay-by date: expired, reminded or nothing yet.
	 *
	 * @param array<string, mixed>      $registration The registration.
	 * @param array<string, mixed>|null $request      Its payment request, when it has one.
	 * @param DateTimeImmutable         $payBy        The pay-by moment.
	 * @param DateTimeImmutable         $now          The moment of the run.
	 *
	 * @return string What happened.
	 */
	private function overdueOutcome(array $registration, ?array $request, DateTimeImmutable $payBy, DateTimeImmutable $now): string {
		if ($this->expireWhenDue(registration: $registration, request: $request, payBy: $payBy, now: $now) === true) {
			return 'expired';
		}

		if ($this->remindWhenDue(registration: $registration, payBy: $payBy, now: $now) === true) {
			return 'reminded';
		}

		return 'none';
	}//end overdueOutcome()

	/**
	 * Cancel the registration when its request exists and the grace period after the pay-by moment is over.
	 *
	 * @param array<string, mixed>      $registration The registration.
	 * @param array<string, mixed>|null $request      Its payment request, when it has one.
	 * @param DateTimeImmutable         $payBy        The pay-by moment.
	 * @param DateTimeImmutable         $now          The moment of the run.
	 *
	 * @return bool True when the registration was cancelled.
	 */
	private function expireWhenDue(array $registration, ?array $request, DateTimeImmutable $payBy, DateTimeImmutable $now): bool {
		if ($request === null || $now < $payBy->add(new DateInterval(self::EXPIRE_AFTER))) {
			return false;
		}

		$expired = ['status' => 'cancelled', 'cancelReason' => 'unpaid', 'paymentState' => RegistrationPaymentService::EXPIRED];
		$this->save(registration: $registration, fields: $expired);
		return true;
	}//end expireWhenDue()

	/**
	 * Record a reminder when none was sent and the reminder moment before the pay-by moment has come.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param DateTimeImmutable    $payBy        The pay-by moment.
	 * @param DateTimeImmutable    $now          The moment of the run.
	 *
	 * @return bool True when the reminder was recorded.
	 */
	private function remindWhenDue(array $registration, DateTimeImmutable $payBy, DateTimeImmutable $now): bool {
		if ($this->textOf(row: $registration, key: 'paymentReminderAt') !== '' || $now < $payBy->sub(new DateInterval(self::REMIND_BEFORE))) {
			return false;
		}

		$this->save(registration: $registration, fields: ['paymentReminderAt' => $now->format(DateTimeInterface::ATOM)]);
		return true;
	}//end remindWhenDue()

	/**
	 * The registration's request as shillinq holds it, or null when it cannot be read.
	 *
	 * @param array<string, mixed> $registration The registration.
	 *
	 * @return array<string, mixed>|null The request.
	 */
	private function requestOf(array $registration): ?array {
		$requestId = $this->textOf(row: $registration, key: 'paymentRequestId');
		if ($requestId === '') {
			return null;
		}

		return $this->requestWithId(registration: $registration, requestId: $requestId);
	}//end requestOf()

	/**
	 * One payment request of a registration, by id.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param string               $requestId    The request id.
	 *
	 * @return array<string, mixed>|null The request, null when the registration has no such request.
	 */
	private function requestWithId(array $registration, string $requestId): ?array {
		foreach ($this->leaf->requests(registrationId: $this->textOf(row: $registration, key: 'id')) as $request) {
			if ($this->textOf(row: $request, key: 'id') === $requestId) {
				return $request;
			}
		}

		return null;
	}//end requestWithId()

	/**
	 * Mark a registration paid, keeping the payment link shillinq has and,
	 * for a request a bank statement line settled, the method bank transfer.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param array<string, mixed> $request The captured request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-game-master-uploads-a-bank-statement-to-match-transfers-req-rps-007
	 * @spec openspec/specs/event-registration/spec.md#requirement-invoices-and-receipts-come-from-shillinq-req-rps-006
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-credit-pays-towards-the-players-next-registration-req-rct-005
	 */
	private function markPaid(array $registration, array $request): void {
		$fields = ['paymentState' => RegistrationPaymentService::PAID];
		if ($this->textOf(row: $registration, key: 'paymentLink') === '' && $this->textOf(row: $request, key: 'paymentLink') !== '') {
			$fields['paymentLink'] = (string)$request['paymentLink'];
		}

		// Shillinq stamps `settledVia` when a bank statement line quoting the
		// reference settled the request (REQ-RPS-007).
		if ($this->textOf(row: $request, key: 'settledVia') === self::BANK_TRANSFER) {
			$fields['paymentMethod'] = self::BANK_TRANSFER;
		}

		$fields += $this->invoice->fields(registration: $registration, request: $request);
		$fields += $this->credit->fields(registration: $registration, request: $request);

		$this->save(registration: $registration, fields: $fields);
	}//end markPaid()

	/**
	 * Whether shillinq reports the money as received, or settled the whole
	 * request from the player's credit (REQ-RCT-005).
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return bool True when paid.
	 *
	 * @spec openspec/specs/event-registration/spec.md#requirement-a-credit-pays-towards-the-players-next-registration-req-rct-005
	 */
	private function isPaid(array $request): bool {
		if (in_array($this->textOf(row: $request, key: 'state'), self::CAPTURED, true) === true) {
			return true;
		}

		return $this->credit->coversAll(request: $request);
	}//end isPaid()

	/**
	 * A stored moment, or null when it is not one.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return DateTimeImmutable|null The moment.
	 */
	private function moment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $e) {
			return null;
		}
	}//end moment()

	/**
	 * Write fields onto a registration with the app's authority.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param array<string, mixed> $fields The fields.
	 *
	 * @return void
	 */
	private function save(array $registration, array $fields): void {
		$this->fetcher->saveObjectWithAppAuthority(objectType: 'registration', data: $fields, uuid: $this->textOf(row: $registration, key: 'id'));
	}//end save()
}//end class
