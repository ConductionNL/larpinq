<?php

/**
 * Larpinq Requirement Override Stamp Listener
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  Listener
 * @package   OCA\Larpinq\Listener
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Listener;

use DateTimeImmutable;
use OCA\Larpinq\Support\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Stamps the requirement overrides of an accepted character write with their grantor and time.
 *
 * Registered after CharacterRequirementListener, which refuses the write
 * (and stops propagation) when the caller may not author overrides.
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */
class RequirementOverrideStampListener implements IEventListener {
	/**
	 * Constructor for RequirementOverrideStampListener.
	 *
	 * @param IAppConfig      $config      Config (schema id resolution).
	 * @param IUserSession    $userSession The current user session.
	 * @param LoggerInterface $logger      The logger.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Stamp the overrides of an accepted character write.
	 *
	 * @param Event $event The dispatched event (Creating or Updating).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-gm-override-must-be-explicit-and-audited
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PreWriteEvent is a pure helper over the event it is handed.
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (PreWriteEvent::isPreWrite(event: $event) === false || $event->isPropagationStopped() === true) {
			return;
		}

		try {
			$this->stamp(event: $event);
		} catch (\Throwable $e) {
			$this->logger->error('Larpinq: stamping the requirement overrides failed; the write goes on unstamped.', ['exception' => $e]);
		}
	}//end handle()

	/**
	 * Merge the stamped overrides into a character write by a signed-in user.
	 *
	 * @param Event $event The accepted pre-write event.
	 *
	 * @return void
	 *
	 * @psalm-suppress MixedMethodCall  OpenRegister event/entity classes are optional dependencies.
	 * @psalm-suppress MixedAssignment  OpenRegister event/entity classes are optional dependencies.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PreWriteEvent is a pure helper over the event it is handed.
	 */
	private function stamp(Event $event): void {
		$uid = $this->userSession->getUser()?->getUID();
		[$newEntity, $oldEntity] = PreWriteEvent::entitiesOf(event: $event);
		if ($uid === null || $this->isCharacter(entity: $newEntity) === false) {
			return;
		}

		$stamp = new RequirementOverrideStamp(uid: $uid, time: (new DateTimeImmutable())->format(DATE_ATOM));
		PreWriteEvent::mergeModified(
			event: $event,
			data: $stamp->fields(candidate: (array)$newEntity->getObject(), old: (array)($oldEntity?->getObject() ?? []))
		);
	}//end stamp()

	/**
	 * Whether the entity belongs to the configured character schema.
	 *
	 * @param object $entity The OpenRegister object.
	 *
	 * @return bool True for a character.
	 *
	 * @psalm-suppress MixedMethodCall OpenRegister entity is an optional dependency.
	 */
	private function isCharacter(object $entity): bool {
		$schema = $this->config->getValueString(AppIdentity::APP_ID, 'character_schema', '');
		return $schema !== '' && (string)$entity->getSchema() === $schema;
	}//end isCharacter()
}//end class
