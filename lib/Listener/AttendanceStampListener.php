<?php

/**
 * AttendanceStampListener for Larpinq
 *
 * Keeps an attendance record's check-in and check-out stamps server-made on
 * every write path, the MCP attendance update included
 * (larpinq-mcp-adoption REQ-004).
 *
 * @category  Listener
 * @package   OCA\Larpinq\Listener
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/larpinq-mcp-adoption/spec.md#requirement-req-004-attendance-exposes-search-get-and-a-bounded-update
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Listener;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Larpinq\Service\AttendanceTransition;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserSession;

/**
 * The roster endpoints stamp `checkedInAt`/`checkedInBy` and
 * `checkedOutAt`/`checkedOutBy` themselves, but OpenRegister's own object
 * API and the derived MCP `update` tool write the record directly. This
 * listener applies the roster's rules to those writes as well: a status
 * change is stamped for the acting user now, an unchanged status keeps the
 * stored stamps, and a stamp sent by the client never lands. A write with
 * nobody signed in (an import, a repair step) keeps what it carries.
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-suppress UndefinedClass OpenRegister event classes are an optional dependency.
 *
 * @spec openspec/specs/larpinq-mcp-adoption/spec.md#requirement-req-004-attendance-exposes-search-get-and-a-bounded-update
 */
class AttendanceStampListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession The user session.
	 * @param IAppConfig   $config      Config (attendance schema id).
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IAppConfig $config,
	) {
	}//end __construct()

	/**
	 * Handle an OpenRegister pre-write event.
	 *
	 * @param Event $event The dispatched event (Creating or Updating).
	 *
	 * @return void
	 *
	 * @psalm-suppress MixedMethodCall  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress MixedAssignment  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress UndefinedMethod  The OpenRegister event accessors are resolved at runtime.
	 *
	 * @spec openspec/specs/larpinq-mcp-adoption/spec.md#requirement-req-004-attendance-exposes-search-get-and-a-bounded-update
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof \OCA\OpenRegister\Event\ObjectUpdatingEvent) {
			$prior = [];
			// @phpstan-ignore-next-line
			$old = $event->getOldObject();
			if ($old !== null) {
				$prior = (array)$old->getObject();
			}

			// @phpstan-ignore-next-line
			$this->stamp(event: $event, entity: $event->getNewObject(), prior: $prior);
			return;
		}

		if ($event instanceof \OCA\OpenRegister\Event\ObjectCreatingEvent) {
			// @phpstan-ignore-next-line
			$this->stamp(event: $event, entity: $event->getObject(), prior: []);
		}
	}//end handle()

	/**
	 * Write the stamps the record must carry over what the write sent.
	 *
	 * @param Event               $event  The pre-write event.
	 * @param object              $entity The object as written.
	 * @param array<string,mixed> $prior  The stored record, or an empty array on create.
	 *
	 * @return void
	 *
	 * @psalm-suppress MixedMethodCall  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress UndefinedMethod  The OpenRegister event accessors are resolved at runtime.
	 */
	private function stamp(Event $event, object $entity, array $prior): void {
		$user = $this->userSession->getUser();
		if ($user === null || (new ConfiguredSchema(config: $this->config, key: 'attendance_schema'))->matches(entity: $entity) === false) {
			return;
		}

		$fields = (new AttendanceTransition())->stamps(
			prior: $prior,
			// @phpstan-ignore-next-line
			data: (array)$entity->getObject(),
			stamp: ['uid' => $user->getUID(), 'at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM)]
		);
		if ($fields !== []) {
			// @phpstan-ignore-next-line
			$event->setModifiedData(array_merge($event->getModifiedData(), $fields));
		}
	}//end stamp()
}//end class
