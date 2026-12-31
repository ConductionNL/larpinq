<?php

/**
 * Messages from game masters to the participants of an event.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-messages/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use DateTimeImmutable;
use OCA\Larpinq\BackgroundJob\SendEventMessageJob;
use OCA\Larpinq\Kernel\Contracts\ParticipantContactInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves who a message goes to, keeps the message as a record of the event
 * and sends one mail per recipient on a queued job, 50 per run.
 *
 * The audience is read from the event's registrations, its ticket types and
 * its attendance with the app's authority, always scoped to the one event:
 * the controller has made the game-master check first.
 */
class EventMessageService {

	/**
	 * Upper bound on the rows read per schema for one event.
	 */
	private const MAX_ROWS = 2000;

	/**
	 * Mails sent per run of the queued job.
	 */
	public const BATCH_SIZE = 50;

	/**
	 * Names shown in a preview.
	 */
	private const PREVIEW_NAMES = 10;

	/**
	 * Registration statuses a message can be addressed to.
	 */
	public const STATUSES = ['accepted', 'waitlisted', 'pending'];

	/**
	 * Ticket roles a message can be addressed to.
	 */
	public const TICKET_ROLES = ['player', 'crew', 'npc'];

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $fetcher The OpenRegister reader and writer.
	 * @param EventAudienceRegistrations $registrations The registrations a message's audience selects.
	 * @param ParticipantContactInterface $contacts Who a registration's person is and their address.
	 * @param IMailer $mailer The platform mailer.
	 * @param IJobList $jobs The background job list.
	 * @param ITimeFactory $time The clock.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
		private readonly EventAudienceRegistrations $registrations,
		private readonly ParticipantContactInterface $contacts,
		private readonly IMailer $mailer,
		private readonly IJobList $jobs,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The audience of a message in its stored shape, from whatever the client
	 * sent: only known statuses and roles, booleans as booleans. Without a
	 * status the message goes to accepted registrations.
	 *
	 * @param array<string, mixed> $raw The audience as sent.
	 *
	 * @return array{statuses: list<string>, checkedIn: bool, paymentOpen: bool, ticketRoles: list<string>}
	 *
	 * @spec openspec/specs/event-messages/spec.md#requirement-game-masters-write-a-message-to-an-events-participants-req-cmp-001
	 */
	public function normaliseAudience(array $raw): array {
		return $this->registrations->normalise(raw: $raw);
	}//end normaliseAudience()

	/**
	 * Who a message for the event reaches: one entry per person with an
	 * address, and the people without one, each counted once however many
	 * registrations they hold.
	 *
	 * @param string $eventId The event UUID.
	 * @param array<string, mixed> $audience The audience (see normaliseAudience()).
	 *
	 * @return array{recipients: list<array{name: string, email: string}>, noAddress: list<array{name: string}>}
	 *
	 * @spec openspec/specs/event-messages/spec.md#requirement-the-recipients-are-shown-before-sending-req-cmp-002
	 */
	public function recipients(string $eventId, array $audience): array {
		$audience = $this->normaliseAudience(raw: $audience);
		$recipients = [];
		$noAddress = [];
		foreach ($this->people(registrations: $this->registrations->select(eventId: $eventId, audience: $audience)) as $person) {
			if ($person['email'] === '') {
				$noAddress[] = ['name' => $person['name']];
				continue;
			}

			$recipients[] = ['name' => $person['name'], 'email' => $person['email']];
		}

		return ['recipients' => $recipients, 'noAddress' => $noAddress];
	}//end recipients()

	/**
	 * The people behind registrations, each once: a person with two registrations gets one mail.
	 *
	 * @param list<array<string, mixed>> $registrations The registrations.
	 *
	 * @return list<array{key: string, name: string, email: string}>
	 */
	private function people(array $registrations): array {
		$people = [];
		foreach ($registrations as $registration) {
			$person = $this->contacts->forRegistration(registration: $registration);
			$people[$person['key']] = $people[$person['key']] ?? $person;
		}

		return array_values($people);
	}//end people()

	/**
	 * How many people a message would reach, the first ten names, and who has
	 * no address.
	 *
	 * @param string $eventId The event UUID.
	 * @param array<string, mixed> $audience The audience as sent.
	 *
	 * @return array{count: int, names: list<string>, noAddressCount: int, noAddressNames: list<string>}
	 *
	 * @spec openspec/specs/event-messages/spec.md#requirement-the-recipients-are-shown-before-sending-req-cmp-002
	 */
	public function preview(string $eventId, array $audience): array {
		$resolved = $this->recipients(eventId: $eventId, audience: $audience);
		$names = array_map(static fn (array $r): string => $r['name'], $resolved['recipients']);

		return [
			'count'          => count($resolved['recipients']),
			'names'          => array_slice($names, 0, self::PREVIEW_NAMES),
			'noAddressCount' => count($resolved['noAddress']),
			'noAddressNames' => array_map(static fn (array $r): string => $r['name'], $resolved['noAddress']),
		];
	}//end preview()

	/**
	 * Save a message for the event as a draft.
	 *
	 * @param string $eventId The event UUID.
	 * @param array<string, mixed> $input `{subject, body, audience}`.
	 * @param string $uid The game master writing it.
	 *
	 * @return array<string, mixed> The saved message.
	 *
	 * @spec openspec/specs/event-messages/spec.md#requirement-game-masters-write-a-message-to-an-events-participants-req-cmp-001
	 */
	public function createDraft(string $eventId, array $input, string $uid): array {
		return $this->fetcher->saveObject(
			objectType: 'eventmessage',
			data: [
				'event'    => $eventId,
				'subject'  => mb_substr(trim((string)($input['subject'] ?? '')), 0, 255),
				'body'     => (string)($input['body'] ?? ''),
				'audience' => $this->normaliseAudience(raw: $this->arrayField(data: $input, key: 'audience')),
				'state'    => 'draft',
				'sentBy'   => $uid,
			]
		);
	}//end createDraft()

	/**
	 * Queue a draft for sending: count its recipients now, mark it queued and
	 * add the job that sends it. A message is sent once.
	 *
	 * @param array<string, mixed> $message The stored message.
	 * @param array{event: array<string, mixed>, uid: string} $sending The message's event and the game master sending it.
	 *
	 * @return array<string, mixed> The queued message.
	 *
	 * @throws EventMessageRefusedException When the message is not a draft.
	 *
	 * @spec openspec/specs/event-messages/spec.md#requirement-each-recipient-gets-their-own-mail-req-cmp-003
	 */
	public function queue(array $message, array $sending): array {
		if (($message['state'] ?? '') !== 'draft') {
			throw new EventMessageRefusedException('This message was already sent; send a copy instead.');
		}

		$id = (string)($message['id'] ?? '');
		$saved = $this->fetcher->saveObject(
			objectType: 'eventmessage',
			data: $this->queuedData(message: $message, queuing: $this->queuing(message: $message, uid: $sending['uid'])),
			uuid: $id
		);

		$this->scheduleSending(event: $sending['event'], eventId: (string)($message['event'] ?? ''), messageId: $id);

		return $saved;
	}//end queue()

	/**
	 * Who queues a message and how many of its recipients have an address, counted now.
	 *
	 * @param array<string, mixed> $message The message.
	 * @param string               $uid     The game master queuing it.
	 *
	 * @return array{uid: string, recipientCount: int, noAddressCount: int}
	 */
	private function queuing(array $message, string $uid): array {
		$resolved = $this->recipients(eventId: (string)($message['event'] ?? ''), audience: $this->arrayField(data: $message, key: 'audience'));
		return ['uid' => $uid, 'recipientCount' => count($resolved['recipients']), 'noAddressCount' => count($resolved['noAddress'])];
	}//end queuing()

	/**
	 * Schedule the background job that sends a queued message.
	 *
	 * Only ids, names and counts travel with the job: a job argument is stored
	 * in a short column, and the body can be long.
	 *
	 * @param array<string, mixed> $event     The event.
	 * @param string               $eventId   The event id.
	 * @param string               $messageId The queued message id.
	 *
	 * @return void
	 */
	private function scheduleSending(array $event, string $eventId, string $messageId): void {
		$this->jobs->add(
			SendEventMessageJob::class,
			[
				'messageId' => $messageId,
				'eventId'   => $eventId,
				'eventName' => mb_substr((string)($event['name'] ?? ''), 0, 255),
				'eventDate' => (string)($event['startDate'] ?? ''),
				'offset'    => 0,
				'sent'      => 0,
				'failed'    => 0,
			]
		);

	}//end scheduleSending()

	/**
	 * The stored fields of a message that has just been queued.
	 *
	 * @param array<string, mixed> $message The stored message.
	 * @param array{uid: string, recipientCount: int, noAddressCount: int} $queuing The game master sending it and the audience counts.
	 *
	 * @return array<string, mixed>
	 */
	private function queuedData(array $message, array $queuing): array {
		return array_merge(
			$this->storedFields(message: $message),
			[
				'state'          => 'queued',
				'sentBy'         => $queuing['uid'],
				'recipientCount' => $queuing['recipientCount'],
				'noAddressCount' => $queuing['noAddressCount'],
				'sentCount'      => 0,
				'failedCount'    => 0,
			]
		);
	}//end queuedData()

	/**
	 * Send one batch of a queued message, then queue the next batch or, after
	 * the last one, store the counts and the final state. Runs without a
	 * session: every read and write uses the app's authority, scoped to the
	 * message's event.
	 *
	 * @param array<string, mixed> $argument `{messageId, eventId, eventName, eventDate, offset, sent, failed}`.
	 *
	 * @return array{sent: int, failed: int, done: bool} What this batch did.
	 *
	 * @spec openspec/specs/event-messages/spec.md#requirement-each-recipient-gets-their-own-mail-req-cmp-003
	 */
	public function sendBatch(array $argument): array {
		$eventId = (string)($argument['eventId'] ?? '');
		$message = $this->queuedMessage(eventId: $eventId, messageId: (string)($argument['messageId'] ?? ''));
		if ($message === null) {
			return $this->nothingQueued(argument: $argument);
		}

		$batch  = $this->batchOf(message: $message, argument: $argument);
		$counts = $this->sendSlice(recipients: $batch['recipients'], mail: $this->filledMail(message: $message, argument: $argument));

		return $this->continueOrFinish(message: $message, argument: $argument, counts: $counts, more: $batch['more']);
	}//end sendBatch()

	/**
	 * The recipients of this run, resolved now, and whether more are left after them.
	 *
	 * @param array<string, mixed> $message  The queued message.
	 * @param array<string, mixed> $argument The job argument, with `eventId` and `offset`.
	 *
	 * @return array{recipients: list<array{name: string, email: string}>, more: bool}
	 */
	private function batchOf(array $message, array $argument): array {
		$offset   = max(0, (int)($argument['offset'] ?? 0));
		$resolved = $this->recipients(eventId: (string)($argument['eventId'] ?? ''), audience: $this->arrayField(data: $message, key: 'audience'));
		return [
			'recipients' => array_slice($resolved['recipients'], $offset, self::BATCH_SIZE),
			'more' => ($offset + self::BATCH_SIZE) < count($resolved['recipients']),
		];
	}//end batchOf()

	/**
	 * The answer for a batch whose message is gone or no longer queued: nothing sent, done.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return array{sent: int, failed: int, done: bool}
	 */
	private function nothingQueued(array $argument): array {
		$this->logger->warning('Larpinq: a queued event message is gone or no longer queued; nothing sent.', ['message' => $argument['messageId'] ?? '']);
		return ['sent' => 0, 'failed' => 0, 'done' => true];
	}//end nothingQueued()

	/**
	 * The subject and the body of a message with its placeholders filled in.
	 *
	 * @param array<string, mixed> $message The stored message.
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return array{subject: string, body: string}
	 */
	private function filledMail(array $message, array $argument): array {
		return [
			'subject' => (string)($message['subject'] ?? ''),
			'body' => $this->fillPlaceholders(
				text: (string)($message['body'] ?? ''),
				eventName: (string)($argument['eventName'] ?? ''),
				eventDate: (string)($argument['eventDate'] ?? '')
			),
		];
	}//end filledMail()

	/**
	 * Queue the next batch when recipients remain, otherwise store the final state.
	 *
	 * @param array<string, mixed> $message The stored message.
	 * @param array<string, mixed> $argument The job argument.
	 * @param array{sent: int, failed: int} $counts The counts of this batch.
	 * @param bool $more Whether recipients remain after this batch.
	 *
	 * @return array{sent: int, failed: int, done: bool}
	 */
	private function continueOrFinish(array $message, array $argument, array $counts, bool $more): array {
		$totalSent = (int)($argument['sent'] ?? 0) + $counts['sent'];
		$totalFailed = (int)($argument['failed'] ?? 0) + $counts['failed'];
		if ($more === true) {
			$next = max(0, (int)($argument['offset'] ?? 0)) + self::BATCH_SIZE;
			$this->jobs->add(SendEventMessageJob::class, array_merge($argument, ['offset' => $next, 'sent' => $totalSent, 'failed' => $totalFailed]));
			return ['sent' => $counts['sent'], 'failed' => $counts['failed'], 'done' => false];
		}

		$this->storeFinalState(message: $message, totals: ['sent' => $totalSent, 'failed' => $totalFailed]);

		return ['sent' => $counts['sent'], 'failed' => $counts['failed'], 'done' => true];
	}//end continueOrFinish()

	/**
	 * Send the mail to each recipient of one batch.
	 *
	 * @param list<array{name: string, email: string}> $recipients The recipients of this batch.
	 * @param array{subject: string, body: string} $mail The subject and the filled-in body.
	 *
	 * @return array{sent: int, failed: int}
	 */
	private function sendSlice(array $recipients, array $mail): array {
		$sent = 0;
		$failed = 0;
		foreach ($recipients as $recipient) {
			if ($this->sendOne(recipient: $recipient, subject: $mail['subject'], body: $mail['body']) === true) {
				$sent++;
				continue;
			}

			$failed++;
		}

		return ['sent' => $sent, 'failed' => $failed];
	}//end sendSlice()

	/**
	 * Store the counts and the final state of a message whose last batch has been sent.
	 *
	 * @param array<string, mixed> $message The stored message.
	 * @param array{sent: int, failed: int} $totals The counts over every batch.
	 *
	 * @return void
	 */
	private function storeFinalState(array $message, array $totals): void {
		$message['sentCount'] = $totals['sent'];
		$message['failedCount'] = $totals['failed'];
		$message['state'] = 'sent';
		if ($totals['failed'] > 0 && $totals['sent'] === 0) {
			$message['state'] = 'failed';
		}

		$message['sentAt'] = $this->time->getDateTime()->format(DATE_ATOM);
		$this->fetcher->saveObjectWithAppAuthority(
			objectType: 'eventmessage',
			data: $this->storedFields(message: $message),
			uuid: (string)($message['id'] ?? '')
		);
	}//end storeFinalState()

	/**
	 * The queued message of the event with this id, read with the app's
	 * authority scoped to the event, or null when it is gone or not queued.
	 *
	 * @param string $eventId The event UUID.
	 * @param string $messageId The message UUID.
	 *
	 * @return array<string, mixed>|null
	 */
	private function queuedMessage(string $eventId, string $messageId): ?array {
		if (in_array('', [$eventId, $messageId], true) === true) {
			return null;
		}

		$messages = $this->fetcher->getObjectsWithAppAuthority(objectType: 'eventmessage', filters: ['event' => $eventId], limit: self::MAX_ROWS);
		$message  = self::withId(messages: $messages, messageId: $messageId);
		if ($message === null || ($message['state'] ?? '') !== 'queued') {
			return null;
		}

		return $message;
	}//end queuedMessage()

	/**
	 * The message with this id, its id set from `@self` when needed; null when none has it.
	 *
	 * @param array<int, array<string, mixed>> $messages  The event's messages.
	 * @param string                           $messageId The message UUID.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function withId(array $messages, string $messageId): ?array {
		foreach ($messages as $message) {
			$id = (string)($message['id'] ?? ($message['@self']['id'] ?? ''));
			if ($id === $messageId) {
				return array_merge($message, ['id' => $id]);
			}
		}

		return null;
	}//end withId()

	/**
	 * The body with the event's name and date in place of `{event}` and `{date}`.
	 *
	 * @param string $text The body as written.
	 * @param string $eventName The event's name.
	 * @param string $eventDate The event's start, ISO-8601.
	 *
	 * @return string The body to send.
	 *
	 * @spec openspec/specs/event-messages/spec.md#requirement-each-recipient-gets-their-own-mail-req-cmp-003
	 */
	public function fillPlaceholders(string $text, string $eventName, string $eventDate): string {
		$date = $eventDate;
		try {
			if ($eventDate !== '') {
				$date = (new DateTimeImmutable($eventDate))->format('Y-m-d');
			}
		} catch (Throwable $e) {
			$date = $eventDate;
		}

		return strtr($text, ['{event}' => $eventName, '{date}' => $date]);
	}//end fillPlaceholders()

	/**
	 * Send one mail to one recipient, addressed to them only.
	 *
	 * @param array{name: string, email: string} $recipient The recipient.
	 * @param string $subject The subject.
	 * @param string $body The plain-text body.
	 *
	 * @return bool Whether the mailer accepted it.
	 */
	private function sendOne(array $recipient, string $subject, string $body): bool {
		try {
			$mail = $this->mailer->createMessage();
			$mail->setTo([$recipient['email'] => $recipient['name']]);
			$mail->setSubject($subject);
			$mail->setPlainBody($body);
			$refused = $this->mailer->send($mail);

			return $refused === [];
		} catch (Throwable $e) {
			$this->logger->warning('Larpinq: an event message could not be handed to the mailer.', ['exception' => $e]);
			return false;
		}
	}//end sendOne()

	/**
	 * The fields of a message as stored, without OpenRegister's own keys.
	 *
	 * @param array<string, mixed> $message The message.
	 *
	 * @return array<string, mixed>
	 */
	private function storedFields(array $message): array {
		$keys = ['event', 'subject', 'body', 'audience', 'state', 'recipientCount', 'sentCount', 'failedCount', 'noAddressCount', 'sentBy', 'sentAt'];

		return array_intersect_key($message, array_flip($keys));
	}//end storedFields()

	/**
	 * A field of a record that must be an array, or [] when it is not one.
	 *
	 * @param array<string, mixed> $data The record.
	 * @param string $key The field.
	 *
	 * @return array<array-key, mixed>
	 */
	private function arrayField(array $data, string $key): array {
		$value = $data[$key] ?? null;
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end arrayField()
}//end class
