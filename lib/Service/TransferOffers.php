<?php

/**
 * Larpinq Transfer Offers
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

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use OCA\Larpinq\Kernel\Contracts\TransferOffersInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Handing a registration to another player (registration-cancel-transfer-refund
 * REQ-RCT-004). The participant offers it to another player's account; it
 * becomes that player's only when they accept. The place, ticket, price lines
 * and payment stay with the registration; the character is cleared so the new
 * player picks their own. An offer lapses after 7 days or at the cancel-by
 * date, whichever comes first: on accept, and in the daily payments job.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @spec openspec/specs/event-registration/spec.md
 */
class TransferOffers implements TransferOffersInterface {

	public const OFFERED = 'offered';

	/**
	 * How long an offer stands.
	 *
	 * @var string
	 */
	private const STANDS_FOR = 'P7D';

	/**
	 * Open offers one daily run reads (hydra ADR-058, bounded).
	 *
	 * @var integer
	 */
	private const PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $fetcher Reads and writes the register.
	 * @param CancellationPolicy $policy Who may hand over, and until when.
	 * @param ITimeFactory $time The clock.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
		private readonly CancellationPolicy $policy,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Offer a registration to another player's account.
	 *
	 * @param array{registrationId: string, recipientUid: string} $offer The registration and the account of the player it goes to.
	 * @param string $actingUid The participant making the offer: the signed-in caller.
	 *
	 * @return array<string, mixed> The stored registration.
	 *
	 * @throws RegistrationChangeRefusedException When it cannot be offered.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegistrationReads is a pure helper; the fetcher is passed in.
	 */
	#[\Override]
	public function offer(array $offer, string $actingUid): array {
		$registrationId = $offer['registrationId'];
		$registration = RegistrationReads::registration(fetcher: $this->fetcher, registrationId: $registrationId);
		$this->assertCanOffer(registration: $registration, actingUid: $actingUid);

		$recipientUid = trim($offer['recipientUid']);

		return $this->save(
			registrationId: $registrationId,
			fields: [
				'transferTo' => $this->recipientPlayerId(recipientUid: $recipientUid, actingUid: $actingUid),
				'transferToUid' => $recipientUid,
				'transferStatus' => self::OFFERED,
				'transferOfferedAt' => $this->time->now()->format(DateTimeInterface::ATOM),
			]
		);
	}//end offer()

	/**
	 * The player id of the account an offer goes to.
	 *
	 * @param string $recipientUid The account the offer goes to.
	 * @param string $actingUid    The account making the offer.
	 *
	 * @return string The recipient's player id.
	 *
	 * @throws RegistrationChangeRefusedException When that account has no other player.
	 */
	private function recipientPlayerId(string $recipientUid, string $actingUid): string {
		$players = $this->recipients(recipientUid: $recipientUid, actingUid: $actingUid);
		if ($players === []) {
			throw new RegistrationChangeRefusedException('There is no other player with that account.', 404);
		}

		return (string)($players[0]['id'] ?? '');
	}//end recipientPlayerId()

	/**
	 * Refuse an offer by someone who is not the player, or on a registration that cannot move.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param string               $actingUid    The account making the offer.
	 *
	 * @return void
	 *
	 * @throws RegistrationChangeRefusedException When it cannot be offered.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegistrationReads is a pure helper; the fetcher is passed in.
	 */
	private function assertCanOffer(array $registration, string $actingUid): void {
		if ($this->policy->isParticipant(registration: $registration, uid: $actingUid) === false) {
			throw new RegistrationChangeRefusedException('Only the player can offer this registration to someone else.', 403);
		}

		$open = $this->policy->isOpen(event: RegistrationReads::event(fetcher: $this->fetcher, registration: $registration), now: $this->time->now());
		if ((string)($registration['status'] ?? '') !== 'accepted' || $open === false) {
			throw new RegistrationChangeRefusedException('Only an accepted registration can be handed over, before the cancel-by date.', 409);
		}
	}//end assertCanOffer()

	/**
	 * The player for the account an offer goes to; none for an empty account or the caller's own.
	 *
	 * @param string $recipientUid The account the offer goes to.
	 * @param string $actingUid    The account making the offer.
	 *
	 * @return array<int, array<string, mixed>> At most one player.
	 */
	private function recipients(string $recipientUid, string $actingUid): array {
		if ($recipientUid === '' || $recipientUid === $actingUid) {
			return [];
		}

		return $this->fetcher->getObjectsWithAppAuthority(objectType: 'player', filters: ['userUid' => $recipientUid], limit: 1);
	}//end recipients()

	/**
	 * Accept an offered registration: it becomes the caller's.
	 *
	 * @param string $registrationId The registration.
	 * @param string $actingUid The account it was offered to.
	 *
	 * @return array<string, mixed> The stored registration.
	 *
	 * @throws RegistrationChangeRefusedException When there is no open offer for the caller.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegistrationReads is a pure helper; the fetcher is passed in.
	 */
	#[\Override]
	public function accept(string $registrationId, string $actingUid): array {
		$registration = RegistrationReads::registration(fetcher: $this->fetcher, registrationId: $registrationId);
		$this->assertOpenOfferFor(registration: $registration, actingUid: $actingUid);

		return $this->save(registrationId: $registrationId, fields: $this->acceptedFields(registration: $registration, actingUid: $actingUid));
	}//end accept()

	/**
	 * The fields that move a registration to the player who accepted its offer.
	 *
	 * @param array<string, mixed> $registration The registration on offer.
	 * @param string               $actingUid    The player accepting it.
	 *
	 * @return array<string, mixed> The fields to store.
	 */
	private function acceptedFields(array $registration, string $actingUid): array {
		return [
			'player' => (string)($registration['transferTo'] ?? ''),
			'playerUid' => $actingUid,
			'character' => '',
			'bookedByUid' => '',
			'transferredFrom' => (string)($registration['player'] ?? ''),
			'transferredAt' => $this->time->now()->format(DateTimeInterface::ATOM),
			'transferStatus' => 'accepted',
			'transferToUid' => '',
		];
	}//end acceptedFields()

	/**
	 * Refuse unless the registration has an open, unlapsed offer made to the caller.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param string $actingUid The caller.
	 *
	 * @return void
	 *
	 * @throws RegistrationChangeRefusedException When there is no open offer, it is for someone else, or it has lapsed.
	 */
	private function assertOpenOfferFor(array $registration, string $actingUid): void {
		if ((string)($registration['transferStatus'] ?? '') !== self::OFFERED) {
			throw new RegistrationChangeRefusedException('There is no open offer on this registration.', 409);
		}

		if ($this->isOfferedTo(registration: $registration, actingUid: $actingUid) === false) {
			throw new RegistrationChangeRefusedException('This registration is offered to someone else.', 403);
		}

		if ($this->hasLapsed(registration: $registration, now: $this->time->now()) === true) {
			throw new RegistrationChangeRefusedException('This offer has lapsed.', 409);
		}
	}//end assertOpenOfferFor()

	/**
	 * Whether a registration is offered to the acting user.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param string               $actingUid    The acting user, '' when nobody is signed in.
	 *
	 * @return bool True when it is offered to them.
	 */
	private function isOfferedTo(array $registration, string $actingUid): bool {
		return $actingUid !== '' && (string)($registration['transferToUid'] ?? '') === $actingUid;
	}//end isOfferedTo()

	/**
	 * Withdraw an open offer: the participant or a game master.
	 *
	 * @param string $registrationId The registration.
	 * @param string $actingUid Who withdraws.
	 *
	 * @return array<string, mixed> The stored registration.
	 *
	 * @throws RegistrationChangeRefusedException When there is no open offer, or not theirs.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegistrationReads is a pure helper; the fetcher is passed in.
	 */
	#[\Override]
	public function withdraw(string $registrationId, string $actingUid): array {
		$registration = RegistrationReads::registration(fetcher: $this->fetcher, registrationId: $registrationId);
		$participant = $this->policy->isParticipant(registration: $registration, uid: $actingUid);
		if ($participant === false && $this->policy->isGameMaster(uid: $actingUid) === false) {
			throw new RegistrationChangeRefusedException('Only the player or a game master can withdraw this offer.', 403);
		}

		if ((string)($registration['transferStatus'] ?? '') !== self::OFFERED) {
			throw new RegistrationChangeRefusedException('There is no open offer on this registration.', 409);
		}

		return $this->save(registrationId: $registrationId, fields: ['transferStatus' => 'withdrawn', 'transferToUid' => '']);
	}//end withdraw()

	/**
	 * The daily pass: lapse every offer that stood 7 days or reached the cancel-by date.
	 *
	 * @param DateTimeImmutable $now The moment of the run.
	 *
	 * @return int How many offers lapsed.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	#[\Override]
	public function lapse(DateTimeImmutable $now): int {
		$lapsed = 0;
		$open = $this->fetcher->getObjectsWithAppAuthority(objectType: 'registration', filters: ['transferStatus' => self::OFFERED], limit: self::PAGE);
		foreach ($open as $registration) {
			if ($this->hasLapsed(registration: $registration, now: $now) === true) {
				$lapsed += $this->lapseOffer(registration: $registration);
			}
		}

		return $lapsed;
	}//end lapse()

	/**
	 * Lapse the offer on one registration.
	 *
	 * @param array<string, mixed> $registration The registration.
	 *
	 * @return int 1 when the offer lapsed, 0 when storing it failed.
	 */
	private function lapseOffer(array $registration): int {
		try {
			$this->save(registrationId: (string)($registration['id'] ?? ''), fields: ['transferStatus' => 'lapsed', 'transferToUid' => '']);
			return 1;
		} catch (Throwable $e) {
			$this->logger->error(
				'Larpinq: the transfer offer on registration {id} did not lapse.',
				['id' => (string)($registration['id'] ?? ''), 'exception' => $e]
			);
			return 0;
		}
	}//end lapseOffer()

	/**
	 * Whether an offer stood 7 days, or the cancel-by date came.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param DateTimeImmutable $now The moment.
	 *
	 * @return bool True when it lapsed.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegistrationReads is a pure helper; the fetcher is passed in.
	 */
	private function hasLapsed(array $registration, DateTimeImmutable $now): bool {
		if ($this->policy->isOpen(event: RegistrationReads::event(fetcher: $this->fetcher, registration: $registration), now: $now) === false) {
			return true;
		}

		try {
			$offeredAt = new DateTimeImmutable((string)($registration['transferOfferedAt'] ?? ''));
		} catch (Throwable $e) {
			return true;
		}

		return $now > $offeredAt->add(new DateInterval(self::STANDS_FOR));
	}//end hasLapsed()

	/**
	 * Write fields onto a registration with the app's authority, through the listeners.
	 *
	 * @param string $registrationId The registration.
	 * @param array<string, mixed> $fields The fields.
	 *
	 * @return array<string, mixed> The stored registration.
	 *
	 * @psalm-suppress UnusedReturnValue Psalm 7 misses the caller that returns this value; the call inside try discards it on purpose.
	 */
	private function save(string $registrationId, array $fields): array {
		return $this->fetcher->saveObjectWithAppAuthority(objectType: 'registration', data: $fields, uuid: $registrationId);
	}//end save()
}//end class
