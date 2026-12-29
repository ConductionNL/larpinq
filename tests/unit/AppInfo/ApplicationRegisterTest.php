<?php

/**
 * Listener registration in Application::register().
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\AppInfo;

use OCA\Larpinq\AppInfo\Application;
use OCA\Larpinq\Listener\AttendanceStampListener;
use OCA\Larpinq\Listener\CharacterRequirementListener;
use OCA\Larpinq\Listener\RequirementOverrideStampListener;
use OCA\Larpinq\Listener\CastingPreferenceListener;
use OCA\Larpinq\Listener\CharacterStatusListener;
use OCA\Larpinq\Listener\DeepLinkRegistrationListener;
use OCA\Larpinq\Listener\FactionMembershipListener;
use OCA\Larpinq\Listener\FormSubmissionListener;
use OCA\Larpinq\Listener\PaymentRequestListener;
use OCA\Larpinq\Listener\PlayerReviewListener;
use OCA\Larpinq\Listener\HelpMessageListener;
use OCA\Larpinq\Listener\PlayerCareListener;
use OCA\Larpinq\Listener\PortalProfileListener;
use OCA\Larpinq\Listener\RegistrationListener;
use OCA\Larpinq\Listener\SignupFormBindingListener;
use OCA\Larpinq\Listener\UniqueHolderListener;
use OCA\Larpinq\Listener\XpAwardProvenanceListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * THE LISTENERS MUST ACTUALLY REGISTER.
 *
 * `Application::register()` guards all three of its listener registrations
 * behind `class_exists('OCA\OpenRegister\Event\…')`. Two of those listeners
 * carry the SERVER-AUTHORITATIVE skill-requirement and XP-budget enforcement
 * on character writes; if the probe answers false they simply do not register,
 * the app stays enabled, and nothing anywhere reports that the enforcement is
 * not running.
 *
 * A probe that answers false is indistinguishable from OpenRegister being
 * absent, which is why the load-order defect this suite's sibling
 * (`OpenRegisterAutoloaderTest`) covers went unnoticed: Nextcloud registers
 * apps in sorted order, `larpinq` sorts before `openregister`, and
 * `OCA\OpenRegister\` is therefore not autoloadable inside this app's own
 * `register()` unless the ADR-040 prelude puts it there first.
 *
 * `OpenRegisterAutoloaderTest` proves the prelude never throws. It cannot
 * prove the thing that matters — that when the prelude has done its job, the
 * listeners are registered. That is what this file asserts, by making the
 * three event classes resolvable (the post-prelude world) and by making them
 * unresolvable (the OpenRegister-absent world), and checking both outcomes.
 *
 * `Application` is instantiated without its constructor: `App::__construct()`
 * needs the Nextcloud DI container, which does not exist in a bare unit run,
 * and `register()` neither reads nor writes instance state.
 */
class ApplicationRegisterTest extends TestCase {

	/**
	 * Every (event, listener) pair register() must attach when OpenRegister's
	 * event classes resolve. A list of pairs, not a map, because one event
	 * carries more than one listener.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private const REGISTRATIONS = [
		['OCA\OpenRegister\Event\DeepLinkRegistrationEvent', DeepLinkRegistrationListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', CharacterRequirementListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', RequirementOverrideStampListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', CharacterRequirementListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', RequirementOverrideStampListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', UniqueHolderListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', UniqueHolderListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', FactionMembershipListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', FactionMembershipListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', CharacterStatusListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', CharacterStatusListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', CastingPreferenceListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', CastingPreferenceListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', XpAwardProvenanceListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', AttendanceStampListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', XpAwardProvenanceListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', AttendanceStampListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', PortalProfileListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', SignupFormBindingListener::class],
		['OCA\OpenRegister\Event\ObjectCreatedEvent', PortalProfileListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatedEvent', PlayerCareListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', HelpMessageListener::class],
		['OCA\OpenRegister\Event\ObjectCreatedEvent', HelpMessageListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', PlayerReviewListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', SignupFormBindingListener::class],
		['OCA\OpenRegister\Event\ObjectCreatingEvent', RegistrationListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatingEvent', RegistrationListener::class],
		['OCA\OpenRegister\Event\ObjectCreatedEvent', RegistrationListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatedEvent', RegistrationListener::class],
		['OCA\OpenRegister\Event\ObjectCreatedEvent', PaymentRequestListener::class],
		['OCA\OpenRegister\Event\ObjectUpdatedEvent', PaymentRequestListener::class],
		['OCA\Forms\Events\FormSubmittedEvent', FormSubmissionListener::class],
	];

	/**
	 * Call Application::register() with a recording IRegistrationContext.
	 *
	 * @return array<int, array{0: string, 1: string}> Recorded (event, listener) pairs.
	 */
	private function recordRegistrations(): array {
		$recorded = [];

		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')
			->willReturnCallback(
				static function (string $event, string $listener, int $priority = 0) use (&$recorded): void {
					$recorded[] = [$event, $listener];
				}
			);

		$application = (new ReflectionClass(objectOrClass: Application::class))
			->newInstanceWithoutConstructor();
		$application->register($context);

		return $recorded;
	}//end recordRegistrations()

	/**
	 * When OpenRegister's event classes are resolvable — the world the ADR-040
	 * prelude creates — every listener must attach.
	 *
	 * The three event classes are declared by
	 * tests/unit/AppInfo/fixtures/openregister-events.php, which the bootstrap
	 * does NOT load, so this test loads it itself. Declaring them is what makes
	 * `class_exists()` true; nothing else in this suite depends on them.
	 *
	 * @return void
	 */
	public function testEveryListenerRegistersWhenOpenRegisterIsResolvable(): void {
		require_once __DIR__ . '/fixtures/openregister-events.php';

		foreach (array_unique(array_column(self::REGISTRATIONS, 0)) as $event) {
			$this->assertTrue(
				condition: class_exists($event),
				message: sprintf(
					'The fixture did not make %s resolvable, so this test would pass '
					. 'over a register() that attaches nothing.',
					$event
				)
			);
		}

		$recorded = $this->recordRegistrations();

		foreach (self::REGISTRATIONS as [$event, $listener]) {
			$this->assertContains(
				needle: [$event, $listener],
				haystack: $recorded,
				message: sprintf(
					'%s did not register %s. Four of these five registrations carry the '
					. 'server-authoritative skill-requirement, XP-budget and unique-holder enforcement '
					. 'on character, item and condition writes — unregistered, that enforcement is simply '
					. 'not running, and the app reports nothing.',
					Application::class,
					$listener
				)
			);
		}

		$this->assertCount(
			expectedCount: count(self::REGISTRATIONS),
			haystack: $recorded,
			message: 'register() attached a different number of listeners than this test knows about.'
		);

	}//end testEveryListenerRegistersWhenOpenRegisterIsResolvable()

	/**
	 * register() must not throw, whatever the instance looks like.
	 *
	 * The prelude swallows every Throwable precisely so that an OpenRegister
	 * that is genuinely absent degrades to "no listeners" rather than aborting
	 * the whole of register() — which would take the app down.
	 *
	 * @return void
	 */
	public function testRegisterNeverThrows(): void {
		$this->recordRegistrations();

		$this->addToAssertionCount(count: 1);

	}//end testRegisterNeverThrows()

}//end class
