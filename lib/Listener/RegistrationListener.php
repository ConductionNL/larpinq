<?php

/**
 * Larpinq Registration Listener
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
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Listener;

use OCA\Larpinq\Kernel\Contracts\RegistrationServiceInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationWriteCheckInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Keeps registrations whole on every write.
 *
 * Before a registration is stored it gets its status from the capacity and
 * the approval setting, a character a player picks is checked, and its ticket
 * type, options and code are checked and priced. After it
 * is stored the event's participants follow it and a freed place goes to the
 * waiting list.
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-suppress UndefinedClass OpenRegister event classes are optional dependencies.
 *
 * @spec openspec/specs/event-registration/spec.md
 */
class RegistrationListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $config Config (the registration schema id).
	 * @param RegistrationServiceInterface $service Capacity, waiting list and participants.
	 * @param RegistrationWriteCheckInterface $writeCheck The character and the ticket choices, checked and priced.
	 * @param IUserSession $session Who is writing.
	 * @param IL10N $l10n Translations for refusals.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly RegistrationServiceInterface $service,
		private readonly RegistrationWriteCheckInterface $writeCheck,
		private readonly IUserSession $session,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an OpenRegister object event for a registration.
	 *
	 * The post-write work runs inline: the per-event lock taken before the
	 * write must be released in the same request, and the waiting list must
	 * move up under that same decision, or two background runs could both
	 * give away one freed place.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness: the capacity lock taken in the pre-write handler is
	 * released here, in the same request, and a freed place goes to the waiting list under the same
	 * per-event decision; deferring either would hold every sign-up of the event or double-book a place.
	 *
	 * @psalm-suppress MixedMethodCall  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress MixedAssignment  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress MixedArgument    OpenRegister event/entity classes are optional dependencies.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PreWriteEvent is a pure helper over the event it is handed.
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (PreWriteEvent::isPreWrite(event: $event) === true) {
			$this->beforeWrite(event: $event, entities: PreWriteEvent::entitiesOf(event: $event));
			return;
		}

		$this->afterWrite(event: $event);
	}//end handle()

	/**
	 * Hand a stored registration to the service once it was created or updated.
	 *
	 * @param Event $event The Created or Updated event; any other event is ignored.
	 *
	 * @return void
	 *
	 * @psalm-suppress MixedMethodCall  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress MixedAssignment  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress MixedArgument    OpenRegister event/entity classes are optional dependencies.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PreWriteEvent is a pure helper over the event it is handed.
	 */
	private function afterWrite(Event $event): void {
		if ($event instanceof \OCA\OpenRegister\Event\ObjectCreatedEvent && $this->isRegistration(entity: $event->getObject()) === true) {
			$this->service->afterWrite(new: PreWriteEvent::dataOf(entity: $event->getObject()), old: null);
			return;
		}

		if ($event instanceof \OCA\OpenRegister\Event\ObjectUpdatedEvent && $this->isRegistration(entity: $event->getNewObject()) === true) {
			$this->service->afterWrite(new: PreWriteEvent::dataOf(entity: $event->getNewObject()), old: $this->dataBefore(old: $event->getOldObject()));
		}
	}//end afterWrite()

	/**
	 * The stored data of the object before an update, null on a create.
	 *
	 * @param object|null $old The stored entity.
	 *
	 * @return array<string, mixed>|null The data.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PreWriteEvent is a pure helper over the event it is handed.
	 */
	private function dataBefore(?object $old): ?array {
		if ($old === null) {
			return null;
		}

		return PreWriteEvent::dataOf(entity: $old);
	}//end dataBefore()

	/**
	 * Decide the status and check the character before a registration is stored.
	 *
	 * @param object $event The Creating or Updating event.
	 * @param array{0: object, 1: object|null} $entities The registration as it will be stored, and the stored one (null on create).
	 *
	 * @return void
	 *
	 * @psalm-suppress MixedMethodCall OpenRegister event/entity classes are optional dependencies.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PreWriteEvent is a pure helper over the event it is handed.
	 */
	private function beforeWrite(object $event, array $entities): void {
		if ($this->isRegistration(entity: $entities[0]) === false) {
			return;
		}

		$new = PreWriteEvent::dataOf(entity: $entities[0]);
		$stored = self::storedData(entity: $entities[1]);

		$checked = $this->writeCheck->check(new: $new, stored: $stored);
		if ($checked['refusal'] !== null) {
			$this->refuse(event: $event, reason: $checked['refusal']);
			return;
		}

		$this->modify(event: $event, changes: array_merge($checked['changes'], $this->decided(new: $new, stored: $stored)));
	}//end beforeWrite()

	/**
	 * The data of the stored registration; null on create.
	 *
	 * @param object|null $entity The stored registration entity.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PreWriteEvent is a pure helper.
	 */
	private static function storedData(?object $entity): ?array {
		if ($entity === null) {
			return null;
		}

		return PreWriteEvent::dataOf(entity: $entity);
	}//end storedData()

	/**
	 * Add fields to the object the pre-write event is about to store.
	 *
	 * @param object               $event   The pre-write event.
	 * @param array<string, mixed> $changes The fields to set; none leaves the write as it is.
	 *
	 * @return void
	 */
	private function modify(object $event, array $changes): void {
		if ($changes !== []) {
			// @phpstan-ignore-next-line
			$event->setModifiedData(array_merge($event->getModifiedData(), $changes));
		}
	}//end modify()

	/**
	 * The status a registration gets: on create from capacity and approval, on update from the change.
	 *
	 * @param array<string, mixed> $new The registration as it will be.
	 * @param array<string, mixed>|null $stored The stored registration, or null on create.
	 *
	 * @return array<string, mixed> The fields to set.
	 */
	private function decided(array $new, ?array $stored): array {
		if ($stored === null) {
			return $this->service->beforeCreate(registration: $new);
		}

		return $this->service->beforeUpdate(new: $new, old: $stored, actingUid: $this->actingUid());
	}//end decided()

	/**
	 * Stop the write with a reason the player reads.
	 *
	 * @param object $event The Creating or Updating event.
	 * @param string $reason The untranslated reason.
	 *
	 * @return void
	 *
	 * @psalm-suppress MixedMethodCall OpenRegister event classes are optional dependencies.
	 */
	private function refuse(object $event, string $reason): void {
		// @phpstan-ignore-next-line
		$event->stopPropagation();
		// @phpstan-ignore-next-line
		$event->setErrors(['message' => $this->l10n->t($reason)]);
	}//end refuse()

	/**
	 * Whether the object is a registration.
	 *
	 * @param object $entity The OpenRegister object.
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
			$this->logger->debug('Larpinq: a registration changed without a signed-in user.');
			return '';
		}

		return $user->getUID();
	}//end actingUid()
}//end class
