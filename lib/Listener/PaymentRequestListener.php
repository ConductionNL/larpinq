<?php

/**
 * Larpinq Payment Request Listener
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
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

namespace OCA\Larpinq\Listener;

use OCA\Larpinq\Kernel\Contracts\PaymentFollowUpInterface;
use OCA\Larpinq\Kernel\Contracts\PaymentLeafInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationPaymentServiceInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationSettlementInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserSession;

/**
 * The two object events a registration's payment follows
 * (registration-payments-through-shillinq REQ-RPS-001, REQ-RPS-002):
 *
 * - a larpinq registration that has just become accepted asks for its payment;
 * - a shillinq `PaymentRequest` whose subject is a larpinq registration and
 *   that shillinq reports captured marks that registration paid;
 * - a paid registration that has just become cancelled asks shillinq for a
 *   refund or credit (registration-cancel-transfer-refund REQ-RCT-003).
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/event-registration/spec.md
 */
class PaymentRequestListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $config The registration schema id.
	 * @param RegistrationPaymentServiceInterface $payments Asks for a registration's payment.
	 * @param PaymentFollowUpInterface $followUp Marks a registration paid.
	 * @param PaymentLeafInterface $leaf Whether a request's subject is a registration.
	 * @param IUserSession $session Who accepted.
	 * @param RegistrationSettlementInterface $settlement The money of a paid cancellation.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly RegistrationPaymentServiceInterface $payments,
		private readonly PaymentFollowUpInterface $followUp,
		private readonly PaymentLeafInterface $leaf,
		private readonly IUserSession $session,
		private readonly RegistrationSettlementInterface $settlement,
	) {
	}//end __construct()

	/**
	 * Handle a created or updated OpenRegister object.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness: shillinq's leaf raises a payment request only for the signed-in
	 * game master who accepts (its payment.request action is read from the session), so a deferred job, which has
	 * no session, would always be refused; the paid state is one bounded write of the one registration the request
	 * names, found by a limit-1 filtered read.
	 *
	 * @psalm-suppress MixedMethodCall  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress MixedAssignment  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress MixedArgument    OpenRegister event/entity classes are optional dependencies.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof \OCA\OpenRegister\Event\ObjectCreatedEvent) {
			$this->changed(entity: $event->getObject(), old: null);
			return;
		}

		if ($event instanceof \OCA\OpenRegister\Event\ObjectUpdatedEvent) {
			$this->changed(entity: $event->getNewObject(), old: $event->getOldObject());
		}
	}//end handle()

	/**
	 * Route one stored object: a registration, a shillinq request on one, or neither.
	 *
	 * @param object $entity The object as stored.
	 * @param object|null $old The object before, or null on create.
	 *
	 * @return void
	 *
	 * @psalm-suppress MixedMethodCall OpenRegister entity classes are optional dependencies.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PreWriteEvent is a pure helper over the event it is handed.
	 */
	private function changed(object $entity, ?object $old): void {
		$data = PreWriteEvent::dataOf(entity: $entity);
		if ($this->isRegistration(entity: $entity) === true) {
			$before = self::dataOrNull(entity: $old);
			$this->payments->afterWrite(new: $data, old: $before, actingUid: $this->actingUid());
			$this->settlement->afterWrite(new: $data, old: $before);
			return;
		}

		if ($this->isRegistrationRequest(data: $data) === true) {
			$this->followUp->requestChanged(request: $data);
		}
	}//end changed()

	/**
	 * The data of an entity, null when there is none.
	 *
	 * @param object|null $entity The entity as stored before the write, null on create.
	 *
	 * @return array<string, mixed>|null The data.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PreWriteEvent is a pure helper over the entity it is handed.
	 */
	private static function dataOrNull(?object $entity): ?array {
		if ($entity === null) {
			return null;
		}

		return PreWriteEvent::dataOf(entity: $entity);
	}//end dataOrNull()

	/**
	 * Whether a written object is a payment request about a registration.
	 *
	 * @param array<string, mixed> $data The written object.
	 *
	 * @return bool True when it is.
	 */
	private function isRegistrationRequest(array $data): bool {
		return ($data['subjectKind'] ?? '') === 'object' && $this->leaf->isRegistrationSubject(subject: $data['subject'] ?? null) === true;
	}//end isRegistrationRequest()

	/**
	 * Whether the stored object is in the configured registration schema.
	 *
	 * @param object $entity The object as stored.
	 *
	 * @return bool True for a registration.
	 *
	 * @psalm-suppress MixedMethodCall OpenRegister entity classes are optional dependencies.
	 */
	private function isRegistration(object $entity): bool {
		return (new ConfiguredSchema(config: $this->config, key: 'registration_schema'))->matches(entity: $entity);
	}//end isRegistration()

	/**
	 * The signed-in user, or an empty string for a system write.
	 *
	 * @return string The user id.
	 */
	private function actingUid(): string {
		$user = $this->session->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end actingUid()
}//end class
