<?php

/**
 * ComponentListenersTest
 *
 * Each functional component's listener list names real listeners on the
 * OpenRegister events, and every listener class of the app is registered by
 * exactly one list (#1459).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://larpingapp.com
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Listener;

use OCA\Larpinq\AppInfo\ObjectListenerRegistrar;
use OCA\Larpinq\Listener\CastingListeners;
use OCA\Larpinq\Listener\CharacterListeners;
use OCA\Larpinq\Listener\EventListeners;
use OCA\Larpinq\Listener\FormSubmissionListener;
use OCA\Larpinq\Listener\ObjectEvents;
use OCA\Larpinq\Listener\RegistrationListeners;
use OCA\Larpinq\Listener\XpListeners;
use OCP\EventDispatcher\IEventListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(CharacterListeners::class)]
#[CoversClass(CastingListeners::class)]
#[CoversClass(XpListeners::class)]
#[CoversClass(EventListeners::class)]
#[CoversClass(RegistrationListeners::class)]
#[CoversClass(ObjectEvents::class)]
final class ComponentListenersTest extends TestCase {

	/**
	 * Every component list with its pairs, plus the registrar's own app-wide list.
	 *
	 * @return array<string, list<array{0: string, 1: string}>>
	 */
	private static function lists(): array {
		$app = (new ReflectionClass(ObjectListenerRegistrar::class))->getReflectionConstant('APP_LISTENERS');

		return [
			'characters'   => CharacterListeners::LISTENERS,
			'casting'      => CastingListeners::LISTENERS,
			'xp'           => XpListeners::LISTENERS,
			'events'       => EventListeners::LISTENERS,
			'registration' => RegistrationListeners::LISTENERS,
			'app'          => $app->getValue(),
		];
	}//end lists()

	/**
	 * Each pair names a listener class on a known event.
	 *
	 * @return void
	 */
	public function testEveryPairNamesAListenerOnAKnownEvent(): void {
		$known = array_values((new ReflectionClass(ObjectEvents::class))->getConstants());
		$known[] = FormSubmissionListener::SUBMITTED_EVENT;

		foreach (self::lists() as $name => $pairs) {
			$this->assertNotSame(expected: [], actual: $pairs, message: $name . ' lists no listener');
			foreach ($pairs as [$event, $listener]) {
				$this->assertContains(needle: $event, haystack: $known, message: $name . ': unknown event ' . $event);
				$this->assertTrue(
					condition: is_subclass_of($listener, IEventListener::class),
					message: $name . ': ' . $listener . ' is not an event listener'
				);
			}
		}
	}//end testEveryPairNamesAListenerOnAKnownEvent()

	/**
	 * Every listener class in lib/Listener is in exactly one list, so moving one cannot drop or double it.
	 *
	 * @return void
	 */
	public function testEveryListenerClassBelongsToOneList(): void {
		$owner = [];
		foreach (self::lists() as $name => $pairs) {
			foreach (array_unique(array_column($pairs, 1)) as $listener) {
				$this->assertArrayNotHasKey(key: $listener, array: $owner, message: $listener . ' is in two lists');
				$owner[$listener] = $name;
			}
		}

		$classes = [];
		foreach (glob(__DIR__ . '/../../../lib/Listener/*Listener.php') as $file) {
			$class = 'OCA\\Larpinq\\Listener\\' . basename($file, '.php');
			if (is_subclass_of($class, IEventListener::class) === true && (new ReflectionClass($class))->isAbstract() === false) {
				$classes[] = $class;
			}
		}

		sort($classes);
		$listed = array_keys($owner);
		sort($listed);
		$this->assertSame(expected: $classes, actual: $listed);
	}//end testEveryListenerClassBelongsToOneList()

	/**
	 * Within the registration component the payment follows the registration on each event.
	 *
	 * @return void
	 */
	public function testThePaymentFollowsTheRegistration(): void {
		$order = array_map(static fn (array $p): string => $p[0] . ' ' . $p[1], RegistrationListeners::LISTENERS);

		foreach ([ObjectEvents::CREATED, ObjectEvents::UPDATED] as $event) {
			$registration = array_search($event . ' OCA\\Larpinq\\Listener\\RegistrationListener', $order, true);
			$payment = array_search($event . ' OCA\\Larpinq\\Listener\\PaymentRequestListener', $order, true);
			$this->assertIsInt(actual: $registration);
			$this->assertIsInt(actual: $payment);
			$this->assertLessThan(maximum: $payment, actual: $registration);
		}
	}//end testThePaymentFollowsTheRegistration()
}//end class
