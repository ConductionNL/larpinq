<?php

/**
 * ObjectListenerRegistrar wires each listener to the OpenRegister and Forms events it handles.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\AppInfo
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\AppInfo;

use OCA\Larpinq\AppInfo\Application;
use OCA\Larpinq\AppInfo\ObjectListenerRegistrar;
use OCA\Larpinq\Listener\AttendanceStampListener;
use OCA\Larpinq\Listener\CastingPreferenceListener;
use OCA\Larpinq\Listener\CharacterRequirementListener;
use OCA\Larpinq\Listener\RequirementOverrideStampListener;
use OCA\Larpinq\Listener\CharacterStatusListener;
use OCA\Larpinq\Listener\DeepLinkRegistrationListener;
use OCA\Larpinq\Listener\FactionMembershipListener;
use OCA\Larpinq\Listener\FormSubmissionListener;
use OCA\Larpinq\Listener\HelpMessageListener;
use OCA\Larpinq\Listener\PaymentRequestListener;
use OCA\Larpinq\Listener\PlayerCareListener;
use OCA\Larpinq\Listener\PlayerReviewListener;
use OCA\Larpinq\Listener\PortalProfileListener;
use OCA\Larpinq\Listener\RegistrationListener;
use OCA\Larpinq\Listener\SignupFormBindingListener;
use OCA\Larpinq\Listener\UniqueHolderListener;
use OCA\Larpinq\Listener\XpAwardProvenanceListener;
use OCA\Larpinq\Mcp\LarpinqScannableServices;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The OpenRegister and Forms event stubs are on the test autoloader, so every
 * guarded block registers.
 */
#[CoversClass(ObjectListenerRegistrar::class)]
class ObjectListenerRegistrarTest extends TestCase {

	private const CREATING = 'OCA\OpenRegister\Event\ObjectCreatingEvent';
	private const CREATED = 'OCA\OpenRegister\Event\ObjectCreatedEvent';
	private const UPDATING = 'OCA\OpenRegister\Event\ObjectUpdatingEvent';
	private const UPDATED = 'OCA\OpenRegister\Event\ObjectUpdatedEvent';

	/**
	 * Register and record every (event, listener) pair in order.
	 *
	 * @return list<array{string,string}>
	 */
	private function registrations(): array {
		require_once __DIR__ . '/fixtures/openregister-events.php';
		$pairs = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			function (string $event, string $listener) use (&$pairs): void {
				$pairs[] = [$event, $listener];
			}
		);

		(new ObjectListenerRegistrar())->register(context: $context);

		return $pairs;
	}

	/**
	 * The exact registrations, in order: component by component, which keeps the order within
	 * each schema (character guards before the portal profile, registration before its payment).
	 *
	 * @return void
	 */
	public function testEveryListenerIsRegisteredInOrder(): void {
		$this->assertSame(
			expected: [
				[self::CREATING, CharacterRequirementListener::class],
				[self::CREATING, RequirementOverrideStampListener::class],
				[self::UPDATING, CharacterRequirementListener::class],
				[self::UPDATING, RequirementOverrideStampListener::class],
				[self::CREATING, UniqueHolderListener::class],
				[self::CREATING, CharacterStatusListener::class],
				[self::UPDATING, UniqueHolderListener::class],
				[self::UPDATING, CharacterStatusListener::class],
				[self::CREATING, FactionMembershipListener::class],
				[self::CREATING, CastingPreferenceListener::class],
				[self::UPDATING, FactionMembershipListener::class],
				[self::UPDATING, CastingPreferenceListener::class],
				[self::CREATING, XpAwardProvenanceListener::class],
				[self::UPDATING, XpAwardProvenanceListener::class],
				[self::CREATING, AttendanceStampListener::class],
				[self::UPDATING, AttendanceStampListener::class],
				[self::UPDATING, PlayerReviewListener::class],
				[self::UPDATED, PlayerCareListener::class],
				[FormSubmissionListener::SUBMITTED_EVENT, FormSubmissionListener::class],
				[self::CREATING, PortalProfileListener::class],
				[self::CREATING, HelpMessageListener::class],
				[self::CREATED, PortalProfileListener::class],
				[self::CREATED, HelpMessageListener::class],
				['OCA\OpenRegister\Event\DeepLinkRegistrationEvent', DeepLinkRegistrationListener::class],
				[self::CREATING, SignupFormBindingListener::class],
				[self::UPDATING, SignupFormBindingListener::class],
				[self::CREATING, RegistrationListener::class],
				[self::UPDATING, RegistrationListener::class],
				[self::CREATED, RegistrationListener::class],
				[self::UPDATED, RegistrationListener::class],
				[self::CREATED, PaymentRequestListener::class],
				[self::UPDATED, PaymentRequestListener::class],
			],
			actual: $this->registrations()
		);
	}

	/**
	 * The player review listener only guards updates: a new player is not yet reviewed.
	 *
	 * @return void
	 */
	public function testPlayerReviewOnlyListensToUpdates(): void {
		$events = array_column(
			array_filter($this->registrations(), static fn (array $p): bool => $p[1] === PlayerReviewListener::class),
			0
		);

		$this->assertSame(expected: [self::UPDATING], actual: array_values($events));
	}

	/**
	 * Forms submissions go to the form submission listener only.
	 *
	 * @return void
	 */
	public function testFormsSubmissionsHaveOneListener(): void {
		$listeners = array_column(
			array_filter($this->registrations(), static fn (array $p): bool => $p[0] === 'OCA\Forms\Events\FormSubmittedEvent'),
			1
		);

		$this->assertSame(expected: [FormSubmissionListener::class], actual: array_values($listeners));
	}

	/**
	 * The curated MCP tool listing is aliased under larpinq's app id.
	 *
	 * @spec openspec/specs/rpg-system/spec.md
	 *
	 * @return void
	 */
	public function testTheMcpToolListingIsAliased(): void {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target) use (&$aliases): void {
				$aliases[] = [$alias, $target];
			}
		);

		(new ObjectListenerRegistrar())->register(context: $context);

		$this->assertSame(
			expected: [['OCA\OpenRegister\Mcp\IMcpScannableServices::' . Application::APP_ID, LarpinqScannableServices::class]],
			actual: $aliases
		);
	}
}
