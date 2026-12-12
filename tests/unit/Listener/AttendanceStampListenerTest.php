<?php

/**
 * Attendance stamps are server-made on every write path (larpinq-mcp-adoption REQ-004).
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Listener
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/larpinq-mcp-adoption/spec.md#requirement-req-004-attendance-exposes-search-get-and-a-bounded-update
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Listener;

use OCA\Larpinq\Listener\AttendanceStampListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * An ObjectEntity with a schema and a payload.
 */
class AttendanceObjectEntity extends ObjectEntity {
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
 * The listener over the real OpenRegister pre-write events.
 */
class AttendanceStampListenerTest extends TestCase {

	private const SCHEMA_ID = 'attendance-schema-id';

	/** @var ?string The signed-in user. */
	private ?string $signedIn = 'anna';

	/**
	 * The listener with the configured attendance schema and the signed-in user.
	 *
	 * @return AttendanceStampListener The listener.
	 */
	private function listener(): AttendanceStampListener {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'attendance_schema' => self::SCHEMA_ID,
				default => $default,
			}
		);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturnCallback(
			function (): ?IUser {
				if ($this->signedIn === null) {
					return null;
				}

				$user = $this->createMock(originalClassName: IUser::class);
				$user->method('getUID')->willReturn($this->signedIn);
				return $user;
			}
		);

		return new AttendanceStampListener(userSession: $session, config: $config);
	}//end listener()

	/**
	 * A check-in through the object API or MCP gets the acting user and the
	 * time, not the stamps the call sent.
	 *
	 * @return void
	 */
	public function testACheckInGetsTheActingUserAndTheTime(): void {
		$old = new AttendanceObjectEntity(self::SCHEMA_ID, ['event' => 'e1', 'character' => 'c1', 'status' => 'registered']);
		$new = new AttendanceObjectEntity(
			self::SCHEMA_ID,
			['event' => 'e1', 'character' => 'c1', 'status' => 'checked-in', 'checkedInAt' => '2000-01-01T00:00:00+00:00', 'checkedInBy' => 'forged']
		);
		$event = new ObjectUpdatingEvent($new, $old);
		$event->setModifiedData(['kept' => 1]);
		$before = time();
		$this->listener()->handle($event);

		$modified = $event->getModifiedData();
		$this->assertSame(expected: 1, actual: $modified['kept']);
		$this->assertSame(expected: 'anna', actual: $modified['checkedInBy']);
		$this->assertGreaterThanOrEqual(expected: $before, actual: strtotime($modified['checkedInAt']));
	}//end testACheckInGetsTheActingUserAndTheTime()

	/**
	 * A create with forged stamps gets the server's.
	 *
	 * @return void
	 */
	public function testACreateIsStamped(): void {
		$event = new ObjectCreatingEvent(
			new AttendanceObjectEntity(self::SCHEMA_ID, ['event' => 'e1', 'character' => 'c1', 'status' => 'checked-in', 'checkedInBy' => 'forged'])
		);
		$this->listener()->handle($event);

		$this->assertSame(expected: 'anna', actual: $event->getModifiedData()['checkedInBy']);
	}//end testACreateIsStamped()

	/**
	 * Other schemas, and a write with nobody signed in, are left alone.
	 *
	 * @return void
	 */
	public function testOtherObjectsAndSystemWritesAreLeftAlone(): void {
		$other = new ObjectCreatingEvent(new AttendanceObjectEntity('character-schema', ['status' => 'checked-in', 'checkedInBy' => 'x']));
		$this->listener()->handle($other);
		$this->assertSame(expected: [], actual: $other->getModifiedData());

		$this->signedIn = null;
		$seed = new ObjectCreatingEvent(new AttendanceObjectEntity(self::SCHEMA_ID, ['status' => 'checked-in', 'checkedInBy' => 'joris']));
		$this->listener()->handle($seed);
		$this->assertSame(expected: [], actual: $seed->getModifiedData());
	}//end testOtherObjectsAndSystemWritesAreLeftAlone()
}//end class
