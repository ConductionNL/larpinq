<?php

/**
 * Tests for the requirement override stamp listener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Listener
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Listener;

use OCA\Larpinq\Listener\RequirementOverrideStampListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An OpenRegister object entity with a schema and a payload.
 */
class StampTestEntity extends ObjectEntity {
	/**
	 * Build an entity for a schema id and payload.
	 *
	 * @param string              $schema The schema id.
	 * @param array<string,mixed> $data   The object payload.
	 */
	public function __construct(string $schema, array $data) {
		$this->schema = $schema;
		$this->object = $data;
	}
}

/**
 * The listener stamps the overrides of an accepted character write.
 */
#[CoversClass(RequirementOverrideStampListener::class)]
#[UsesClass(\OCA\Larpinq\Listener\RequirementOverrideStamp::class)]
#[UsesClass(\OCA\Larpinq\Listener\PreWriteEvent::class)]
class RequirementOverrideStampListenerTest extends TestCase {
	private const SCHEMA_ID = 'char-schema-uuid';

	/**
	 * The listener for a configured character schema and a signed-in user.
	 *
	 * @param ?string $uid The user id, or null when nobody is signed in.
	 *
	 * @return RequirementOverrideStampListener The listener.
	 */
	private function makeListener(?string $uid): RequirementOverrideStampListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn(self::SCHEMA_ID);
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		return new RequirementOverrideStampListener(config: $config, userSession: $session, logger: $this->createMock(LoggerInterface::class));
	}

	/**
	 * An accepted override is stamped with the game master and the write time.
	 *
	 * @return void
	 */
	public function testAcceptedOverrideIsStampedWithTheGrantor(): void {
		$entity = new StampTestEntity(self::SCHEMA_ID, ['requirementOverrides' => [['skill' => 'adv', 'reason' => 'respec']]]);
		$event = new ObjectCreatingEvent($entity);

		$this->makeListener(uid: 'gm1')->handle($event);

		$stamped = $event->getModifiedData()['requirementOverrides'][0];
		$this->assertSame(expected: 'gm1', actual: $stamped['overriddenBy']);
		$this->assertNotFalse(condition: \DateTimeImmutable::createFromFormat(\DATE_ATOM, $stamped['overriddenAt']));
	}

	/**
	 * A write another listener refused is not stamped.
	 *
	 * @return void
	 */
	public function testRefusedWriteIsNotStamped(): void {
		$entity = new StampTestEntity(self::SCHEMA_ID, ['requirementOverrides' => [['skill' => 'adv', 'reason' => 'sneaky']]]);
		$event = new ObjectCreatingEvent($entity);
		$event->stopPropagation();

		$this->makeListener(uid: 'gm1')->handle($event);

		$this->assertArrayNotHasKey(key: 'requirementOverrides', array: $event->getModifiedData());
	}

	/**
	 * Another schema, or nobody signed in, gives no stamp.
	 *
	 * @return void
	 */
	public function testOtherSchemaAndAnonymousWritesAreLeftAlone(): void {
		$other = new ObjectCreatingEvent(new StampTestEntity('other-schema', ['requirementOverrides' => [['skill' => 'a', 'reason' => 'r']]]));
		$this->makeListener(uid: 'gm1')->handle($other);
		$this->assertArrayNotHasKey(key: 'requirementOverrides', array: $other->getModifiedData());

		$anonymous = new ObjectCreatingEvent(new StampTestEntity(self::SCHEMA_ID, ['requirementOverrides' => [['skill' => 'a', 'reason' => 'r']]]));
		$this->makeListener(uid: null)->handle($anonymous);
		$this->assertArrayNotHasKey(key: 'requirementOverrides', array: $anonymous->getModifiedData());
	}

	/**
	 * A failure while stamping is logged and the write goes on unstamped, never thrown at the writer.
	 *
	 * @return void
	 */
	public function testAFailureWhileStampingIsLoggedAndTheWriteGoesOnUnstamped(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willThrowException(new \RuntimeException('session store down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('stamping the requirement overrides failed'));
		$listener = new RequirementOverrideStampListener(config: $this->createMock(IAppConfig::class), userSession: $session, logger: $logger);
		$event = new ObjectCreatingEvent(new StampTestEntity(self::SCHEMA_ID, ['requirementOverrides' => [['skill' => 'a', 'reason' => 'r']]]));

		$listener->handle($event);

		$this->assertArrayNotHasKey(key: 'requirementOverrides', array: $event->getModifiedData());
	}
}
