<?php

/**
 * Larpinq Form Submission Listener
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

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Larpinq\Kernel\Contracts\RegisterObjectFetcherInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationServiceInterface;
use OCA\Larpinq\Service\FormSubmitWriter;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns a sign-up on an event's form into a registration.
 *
 * Nextcloud Forms dispatches `FormSubmittedEvent` after it stored an answer.
 * When an event takes sign-ups from that form (`event.signupForm`), the
 * submitting account gets one registration for the event, with its player
 * when one is linked. The answers stay in Forms. An anonymous answer, or a
 * second answer from the same account for the same event, creates nothing.
 * The registration is written with the app's authority: players may not
 * create registrations themselves. Where OpenRegister offers it, the write
 * goes through its form submit service, which validates the registration
 * against its schema and keeps the Forms submission id as idempotency key,
 * so an event fired twice creates one registration; a refused submit
 * creates nothing. An older OpenRegister keeps the direct write.
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-suppress UndefinedClass Nextcloud Forms is an optional dependency.
 *
 * @spec openspec/specs/event-registration/spec.md
 */
class FormSubmissionListener implements IEventListener {

	/**
	 * Nextcloud Forms' submit event, resolved at runtime.
	 *
	 * @var string
	 */
	public const SUBMITTED_EVENT = 'OCA\Forms\Events\FormSubmittedEvent';

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcherInterface $fetcher Reads events and players, writes the registration.
	 * @param IUserManager $users Tells an account from an anonymous answer.
	 * @param LoggerInterface $logger The logger.
	 * @param FormSubmitWriter|null $writer Writes through OpenRegister's submit service; null keeps the direct write.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcherInterface $fetcher,
		private readonly IUserManager $users,
		private readonly LoggerInterface $logger,
		private readonly ?FormSubmitWriter $writer = null,
	) {
	}//end __construct()

	/**
	 * Handle a Forms submission.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @psalm-suppress MixedMethodCall Nextcloud Forms classes are optional dependencies.
	 * @psalm-suppress MixedAssignment Nextcloud Forms classes are optional dependencies.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		$payload = $this->submittedPayload(event: $event);
		$formId = self::formIdOf(payload: $payload);
		$submission = (array)($payload['submission'] ?? []);
		if ($formId <= 0) {
			return;
		}

		try {
			$this->intake(formId: $formId, submission: $submission);
		} catch (Throwable $e) {
			$this->logger->error('Larpinq: a sign-up on form {form} did not become a registration.', ['form' => $formId, 'exception' => $e]);
		}
	}//end handle()

	/**
	 * The id of the form a submission payload names, 0 when it names none.
	 *
	 * @param array<string, mixed> $payload The submitted payload.
	 *
	 * @return int The form id.
	 */
	private static function formIdOf(array $payload): int {
		return (int)(((array)($payload['form'] ?? []))['id'] ?? 0);
	}//end formIdOf()

	/**
	 * The webhook payload of a Forms submission event; empty for any other event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array<array-key, mixed> The payload.
	 *
	 * @psalm-suppress MixedMethodCall Nextcloud Forms classes are optional dependencies.
	 */
	private function submittedPayload(Event $event): array {
		if (is_a($event, self::SUBMITTED_EVENT) === false || is_callable([$event, 'getWebhookSerializable']) === false) {
			return [];
		}

		// @phpstan-ignore-next-line Nextcloud Forms is optional; is_a() and is_callable() checked it above.
		return (array)$event->getWebhookSerializable();
	}//end submittedPayload()

	/**
	 * Create the registration for one submission, when it is due.
	 *
	 * @param int $formId The form.
	 * @param array<string, mixed> $submission The submission as Forms serialises it.
	 *
	 * @return void
	 */
	private function intake(int $formId, array $submission): void {
		$eventId = $this->signupEventId(formId: $formId);
		if ($eventId === null) {
			return;
		}

		$uid = (string)($submission['userId'] ?? '');
		if ($this->isFirstSignup(eventId: $eventId, uid: $uid) === false) {
			return;
		}

		$this->store(registration: $this->newRegistration(submission: $submission, eventId: $eventId), uid: $uid, formId: $formId);
	}//end intake()

	/**
	 * Whether a sign-up is an account's first for the event; an anonymous or repeated one is logged and skipped.
	 *
	 * @param string $eventId The event signed up for.
	 * @param string $uid     The account that signed up, or ''.
	 *
	 * @return bool Whether it becomes a registration.
	 */
	private function isFirstSignup(string $eventId, string $uid): bool {
		if ($this->isAccount(uid: $uid) === false) {
			$this->logger->info('Larpinq: an anonymous sign-up for event {event} is not a registration.', ['event' => $eventId]);
			return false;
		}

		if ($this->hasRegistration(eventId: $eventId, uid: $uid) === true) {
			$this->logger->info('Larpinq: {user} signed up for event {event} again; the first registration stands.', ['user' => $uid, 'event' => $eventId]);
			return false;
		}

		return true;
	}//end isFirstSignup()

	/**
	 * Store the registration through the write queue when there is one, else directly.
	 *
	 * @param array<string, mixed> $registration The new registration.
	 * @param string $uid The signed-up account.
	 * @param int $formId The form.
	 *
	 * @return void
	 */
	private function store(array $registration, string $uid, int $formId): void {
		if ($this->writer !== null && $this->writer->available() === true) {
			$this->writer->submit(
				objectType: 'registration',
				data: $registration,
				origin: ['uid' => $uid, 'scope' => 'forms:' . $formId, 'key' => 'forms-submission:' . $registration['submissionId']]
			);
			return;
		}

		$this->fetcher->saveObjectWithAppAuthority(objectType: 'registration', data: $registration);
	}//end store()

	/**
	 * The event that takes its sign-ups from this form.
	 *
	 * @param int $formId The form.
	 *
	 * @return string|null The event id, or null when no event uses the form.
	 */
	private function signupEventId(int $formId): ?string {
		$events = $this->fetcher->getObjectsWithAppAuthority(objectType: 'event', filters: ['signupForm' => $formId], limit: 1);
		if ($events === []) {
			return null;
		}

		return (string)($events[0]['id'] ?? '');
	}//end signupEventId()

	/**
	 * Whether a submitter uid is a real account here (not empty, not a Forms
	 * anonymous id, and known to Nextcloud).
	 *
	 * @param string $uid The submitter uid.
	 *
	 * @return bool True for a real account.
	 */
	private function isAccount(string $uid): bool {
		return $uid !== '' && str_starts_with($uid, 'anon-user-') === false && $this->users->userExists($uid) === true;
	}//end isAccount()

	/**
	 * Whether this account already has a registration for the event.
	 *
	 * @param string $eventId The event.
	 * @param string $uid The submitter uid.
	 *
	 * @return bool True when one exists.
	 */
	private function hasRegistration(string $eventId, string $uid): bool {
		$existing = $this->fetcher->getObjectsWithAppAuthority(
			objectType: 'registration',
			filters: ['event' => $eventId, 'submitterUid' => $uid],
			limit: 1
		);

		return $existing !== [];
	}//end hasRegistration()

	/**
	 * The pending registration a submission becomes, linked to the
	 * submitter's player when there is one.
	 *
	 * @param array<string, mixed> $submission The submission as Forms serialises it.
	 * @param string $eventId The event.
	 *
	 * @return array<string, mixed> The registration to save.
	 */
	private function newRegistration(array $submission, string $eventId): array {
		$uid = (string)($submission['userId'] ?? '');
		$registration = [
			'event' => $eventId,
			'submitterUid' => $uid,
			'status' => RegistrationServiceInterface::PENDING,
			'submissionId' => (int)($submission['id'] ?? 0),
			'submittedAt' => $this->submittedAt(submission: $submission),
		];
		$players = $this->fetcher->getObjectsWithAppAuthority(objectType: 'player', filters: ['userUid' => $uid], limit: 1);
		if ($players !== []) {
			$registration['player'] = (string)($players[0]['id'] ?? '');
		}

		return $registration;
	}//end newRegistration()

	/**
	 * When the answer was sent: Forms' own timestamp, so a repeated event
	 * carries the same registration; the current time when Forms gives none.
	 *
	 * @param array<string, mixed> $submission The submission as Forms serialises it.
	 *
	 * @return string The moment, ISO 8601.
	 */
	private function submittedAt(array $submission): string {
		$timestamp = (int)($submission['timestamp'] ?? 0);
		if ($timestamp > 0) {
			return (new DateTimeImmutable('@' . $timestamp))->format(DateTimeInterface::ATOM);
		}

		return (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
	}//end submittedAt()
}//end class
