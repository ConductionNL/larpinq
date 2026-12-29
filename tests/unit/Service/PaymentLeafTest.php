<?php

/**
 * Larpinq Payment Leaf Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\PaymentLeaf;
use OCA\Larpinq\Service\PaymentRequestRefusedException;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Shillinq's payment request leaf as larpinq reaches it: present, absent or failing.
 */
#[CoversClass(PaymentLeaf::class)]
class PaymentLeafTest extends TestCase {

	/**
	 * A leaf over a registry that hands out the given provider, with the register and schema configured.
	 *
	 * @param object|null $provider The leaf shillinq registers, or null when the registry has none.
	 * @param bool        $hasRegistry Whether OpenRegister's registry is in the container.
	 *
	 * @return PaymentLeaf
	 */
	private function leaf(?object $provider, bool $hasRegistry = true): PaymentLeaf {
		$registry = new class ($provider) {

			/**
			 * Keep the provider.
			 *
			 * @param object|null $provider The leaf.
			 */
			public function __construct(private readonly ?object $provider) {
			}//end __construct()

			/**
			 * The leaf by id.
			 *
			 * @param string $id The leaf id.
			 *
			 * @return object|null
			 */
			public function get(string $id): ?object {
				if ($id === PaymentLeaf::LEAF_ID) {
					return $this->provider;
				}

				return null;
			}//end get()
		};

		$container = $this->createStub(type: ContainerInterface::class);
		$container->method('has')->willReturn($hasRegistry);
		$container->method('get')->willReturn($registry);

		$config = $this->createStub(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'registration_register' => 'reg-1',
				'registration_schema'   => 'sch-1',
				default                 => $default,
			}
		);

		return new PaymentLeaf(container: $container, config: $config, logger: new NullLogger());
	}//end leaf()

	/**
	 * A leaf that records what it is asked and answers, or fails.
	 *
	 * @param array<string, mixed> $listed The list answer.
	 * @param bool                 $fails  Whether every call throws.
	 *
	 * @return object
	 */
	private function provider(array $listed = [], bool $fails = false): object {
		return new class ($listed, $fails) {

			/**
			 * The calls made.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Keep the answers.
			 *
			 * @param array<string, mixed> $listed The list answer.
			 * @param bool                 $fails  Whether calls throw.
			 */
			public function __construct(private readonly array $listed, private readonly bool $fails) {
			}//end __construct()

			/**
			 * Raise a request.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param string               $id       The registration.
			 * @param array<string, mixed> $payload  The payload.
			 *
			 * @return array<string, mixed>
			 */
			public function create(string $register, string $schema, string $id, array $payload): array {
				$this->calls[] = [$register, $schema, $id, $payload];
				if ($this->fails === true) {
					throw new RuntimeException('no money');
				}

				return ['id' => 'pr-1', 'paymentLink' => 'https://pay.example/1'];
			}//end create()

			/**
			 * List the requests.
			 *
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 * @param string $id       The registration.
			 *
			 * @return array<string, mixed>
			 */
			public function list(string $register, string $schema, string $id): array {
				$this->calls[] = [$register, $schema, $id];
				if ($this->fails === true) {
					throw new RuntimeException('unreadable');
				}

				return $this->listed;
			}//end list()
		};
	}//end provider()

	/**
	 * The leaf is there only when the registry is in the container and knows shillinq's leaf.
	 *
	 * @return void
	 */
	public function testTheLeafIsAvailableOnlyWhenRegistered(): void {
		$this->assertTrue(condition: $this->leaf(provider: $this->provider())->available());
		$this->assertFalse(condition: $this->leaf(provider: null)->available());
		$this->assertFalse(condition: $this->leaf(provider: $this->provider(), hasRegistry: false)->available());
	}//end testTheLeafIsAvailableOnlyWhenRegistered()

	/**
	 * A request is raised on the configured register and schema and the leaf's answer is returned.
	 *
	 * @return void
	 */
	public function testARequestIsRaisedOnTheRegistration(): void {
		$provider = $this->provider();

		$created = $this->leaf(provider: $provider)->create(registrationId: 'r-7', payload: ['amount' => 25]);

		$this->assertSame(expected: ['id' => 'pr-1', 'paymentLink' => 'https://pay.example/1'], actual: $created);
		$this->assertSame(expected: [['reg-1', 'sch-1', 'r-7', ['amount' => 25]]], actual: $provider->calls);
	}//end testARequestIsRaisedOnTheRegistration()

	/**
	 * Without shillinq, raising a request is refused with a conflict and nothing is called.
	 *
	 * @return void
	 */
	public function testARequestWithoutShillinqIsRefusedAsAConflict(): void {
		try {
			$this->leaf(provider: null)->create(registrationId: 'r-7', payload: []);
			$this->fail(message: 'expected a refusal');
		} catch (PaymentRequestRefusedException $e) {
			$this->assertSame(expected: 409, actual: $e->getStatus());
			$this->assertStringContainsString(needle: 'Shillinq is not installed', haystack: $e->getMessage());
		}
	}//end testARequestWithoutShillinqIsRefusedAsAConflict()

	/**
	 * When shillinq throws, the refusal carries its reason and answers 502.
	 *
	 * @return void
	 */
	public function testAFailingLeafIsRefusedAsABadGateway(): void {
		try {
			$this->leaf(provider: $this->provider(fails: true))->create(registrationId: 'r-7', payload: []);
			$this->fail(message: 'expected a refusal');
		} catch (PaymentRequestRefusedException $e) {
			$this->assertSame(expected: 502, actual: $e->getStatus());
			$this->assertStringContainsString(needle: 'no money', haystack: $e->getMessage());
		}
	}//end testAFailingLeafIsRefusedAsABadGateway()

	/**
	 * The requests of a registration are the leaf's items that are arrays, re-indexed.
	 *
	 * @return void
	 */
	public function testTheRequestsAreTheListedItems(): void {
		$provider = $this->provider(listed: ['items' => [5 => ['id' => 'a'], 6 => 'junk', 7 => ['id' => 'b']]]);

		$requests = $this->leaf(provider: $provider)->requests(registrationId: 'r-7');

		$this->assertSame(expected: [['id' => 'a'], ['id' => 'b']], actual: $requests);
		$this->assertSame(expected: [['reg-1', 'sch-1', 'r-7']], actual: $provider->calls);
	}//end testTheRequestsAreTheListedItems()

	/**
	 * Without the leaf, or when it cannot be read, there are no requests rather than an error.
	 *
	 * @return void
	 */
	public function testNoRequestsWhenTheLeafIsAbsentOrUnreadable(): void {
		$this->assertSame(expected: [], actual: $this->leaf(provider: null)->requests(registrationId: 'r-7'));
		$this->assertSame(expected: [], actual: $this->leaf(provider: $this->provider(fails: true))->requests(registrationId: 'r-7'));
		$this->assertSame(expected: [], actual: $this->leaf(provider: $this->provider())->requests(registrationId: 'r-7'));
	}//end testNoRequestsWhenTheLeafIsAbsentOrUnreadable()

	/**
	 * A subject is a registration of this instance only with an id and larpinq's register and schema.
	 *
	 * @return void
	 */
	public function testOnlyOurRegistrationsAreRegistrationSubjects(): void {
		$leaf = $this->leaf(provider: null);

		$this->assertSame(expected: ['register' => 'reg-1', 'schema' => 'sch-1', 'id' => 'r-7'], actual: $leaf->subject(registrationId: 'r-7'));
		$this->assertTrue(condition: $leaf->isRegistrationSubject(subject: $leaf->subject(registrationId: 'r-7')));
		$this->assertFalse(condition: $leaf->isRegistrationSubject(subject: ['register' => 'reg-1', 'schema' => 'sch-1', 'id' => '']));
		$this->assertFalse(condition: $leaf->isRegistrationSubject(subject: ['register' => 'other', 'schema' => 'sch-1', 'id' => 'r-7']));
		$this->assertFalse(condition: $leaf->isRegistrationSubject(subject: ['register' => 'reg-1', 'schema' => 'other', 'id' => 'r-7']));
		$this->assertFalse(condition: $leaf->isRegistrationSubject(subject: 'r-7'));
	}//end testOnlyOurRegistrationsAreRegistrationSubjects()
}//end class
