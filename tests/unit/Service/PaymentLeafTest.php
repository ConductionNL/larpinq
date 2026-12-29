<?php

/**
 * Unit tests for PaymentLeaf, larpinq's reach to shillinq's payment requests leaf.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\PaymentLeaf;
use OCA\Larpinq\Service\PaymentRequestRefusedException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The leaf is optional: without shillinq it reports unavailable, reads nothing and refuses to raise a request.
 *
 * @covers \OCA\Larpinq\Service\PaymentLeaf
 */
class PaymentLeafTest extends TestCase {

	/**
	 * The leaf over a provider, or over no registry when the provider is null.
	 *
	 * @param object|null $provider The leaf shillinq registers, or null for none.
	 * @param bool        $hasRegistry Whether OpenRegister's registry is in the container.
	 *
	 * @return PaymentLeaf
	 */
	private function leaf(?object $provider, bool $hasRegistry = true): PaymentLeaf {
		$registry = new class ($provider) {
			/**
			 * @param object|null $provider The leaf.
			 */
			public function __construct(private readonly ?object $provider) {
			}

			/**
			 * @param string $id The leaf id.
			 *
			 * @return object|null The leaf.
			 */
			public function get(string $id): ?object {
				if ($id === PaymentLeaf::LEAF_ID) {
					return $this->provider;
				}

				return null;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn($hasRegistry);
		$container->method('get')->willReturn($registry);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'registration_register' => 'reg-1',
				'registration_schema' => 'schema-1',
				default => $default,
			}
		);

		return new PaymentLeaf(container: $container, config: $config, logger: $this->createMock(LoggerInterface::class));
	}//end leaf()

	/**
	 * A provider that answers `list` and `create` as given.
	 *
	 * @param array<string, mixed>|\Throwable $listed  The `list` answer, or what it throws.
	 * @param array<string, mixed>|\Throwable $created The `create` answer, or what it throws.
	 *
	 * @return object
	 */
	private function provider(array|\Throwable $listed = [], array|\Throwable $created = []): object {
		return new class ($listed, $created) {
			/**
			 * @var array<int, array<int, mixed>>
			 */
			public array $seen = [];

			/**
			 * @param array<string, mixed>|\Throwable $listed  The list answer.
			 * @param array<string, mixed>|\Throwable $created The create answer.
			 */
			public function __construct(private readonly array|\Throwable $listed, private readonly array|\Throwable $created) {
			}

			/**
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 * @param string $id       The registration.
			 *
			 * @return array<string, mixed>
			 */
			public function list(string $register, string $schema, string $id): array {
				$this->seen[] = [$register, $schema, $id];
				if ($this->listed instanceof \Throwable) {
					throw $this->listed;
				}

				return $this->listed;
			}

			/**
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param string               $id       The registration.
			 * @param array<string, mixed> $payload  The payload.
			 *
			 * @return array<string, mixed>
			 */
			public function create(string $register, string $schema, string $id, array $payload): array {
				$this->seen[] = [$register, $schema, $id, $payload];
				if ($this->created instanceof \Throwable) {
					throw $this->created;
				}

				return $this->created;
			}
		};
	}//end provider()

	/**
	 * The leaf is available only when OpenRegister's registry holds shillinq's leaf.
	 *
	 * @return void
	 */
	public function testAvailableOnlyWithTheLeaf(): void {
		$this->assertTrue(condition: $this->leaf(provider: $this->provider())->available());
		$this->assertFalse(condition: $this->leaf(provider: null)->available());
		$this->assertFalse(condition: $this->leaf(provider: $this->provider(), hasRegistry: false)->available());
	}//end testAvailableOnlyWithTheLeaf()

	/**
	 * Raising a request passes the configured register and schema and returns the created request.
	 *
	 * @return void
	 */
	public function testCreateRaisesTheRequestOnTheConfiguredSchema(): void {
		$provider = $this->provider(created: ['id' => 'req-1', 'paymentLink' => 'https://pay.example/1']);

		$created = $this->leaf(provider: $provider)->create('reg-77', ['amount' => 25]);

		$this->assertSame(expected: ['id' => 'req-1', 'paymentLink' => 'https://pay.example/1'], actual: $created);
		$this->assertSame(expected: [['reg-1', 'schema-1', 'reg-77', ['amount' => 25]]], actual: $provider->seen);
	}//end testCreateRaisesTheRequestOnTheConfiguredSchema()

	/**
	 * Without shillinq a request is refused with a conflict, so the state is set by hand.
	 *
	 * @return void
	 */
	public function testCreateRefusedWithoutShillinq(): void {
		try {
			$this->leaf(provider: null)->create('reg-77', []);
			$this->fail(message: 'A missing leaf must refuse the request.');
		} catch (PaymentRequestRefusedException $e) {
			$this->assertSame(expected: 409, actual: $e->getStatus());
			$this->assertStringContainsString(needle: 'Shillinq is not installed', haystack: $e->getMessage());
		}
	}//end testCreateRefusedWithoutShillinq()

	/**
	 * A failure inside shillinq surfaces as a bad gateway that names the cause.
	 *
	 * @return void
	 */
	public function testCreateWrapsAShillinqFailure(): void {
		$leaf = $this->leaf(provider: $this->provider(created: new RuntimeException('no ledger')));

		try {
			$leaf->create('reg-77', []);
			$this->fail(message: 'A failing leaf must refuse the request.');
		} catch (PaymentRequestRefusedException $e) {
			$this->assertSame(expected: 502, actual: $e->getStatus());
			$this->assertStringContainsString(needle: 'no ledger', haystack: $e->getMessage());
		}
	}//end testCreateWrapsAShillinqFailure()

	/**
	 * Reading keeps only the array items of the listed requests, in order.
	 *
	 * @return void
	 */
	public function testRequestsKeepsTheArrayItems(): void {
		$provider = $this->provider(listed: ['items' => [['id' => 'a'], 'junk', ['id' => 'b']]]);

		$this->assertSame(expected: [['id' => 'a'], ['id' => 'b']], actual: $this->leaf(provider: $provider)->requests('reg-77'));
		$this->assertSame(expected: [['reg-1', 'schema-1', 'reg-77']], actual: $provider->seen);
	}//end testRequestsKeepsTheArrayItems()

	/**
	 * Reading returns nothing without the leaf, or when it cannot be read.
	 *
	 * @return void
	 */
	public function testRequestsIsEmptyWhenUnavailableOrFailing(): void {
		$this->assertSame(expected: [], actual: $this->leaf(provider: null)->requests('reg-77'));
		$this->assertSame(expected: [], actual: $this->leaf(provider: $this->provider(listed: new RuntimeException('down')))->requests('reg-77'));
		$this->assertSame(expected: [], actual: $this->leaf(provider: $this->provider(listed: []))->requests('reg-77'));
	}//end testRequestsIsEmptyWhenUnavailableOrFailing()

	/**
	 * A subject is a registration only with an id and larpinq's own register and schema.
	 *
	 * @return void
	 */
	public function testIsRegistrationSubject(): void {
		$leaf = $this->leaf(provider: null);

		$this->assertTrue(condition: $leaf->isRegistrationSubject(['register' => 'reg-1', 'schema' => 'schema-1', 'id' => 'x']));
		$this->assertFalse(condition: $leaf->isRegistrationSubject(['register' => 'reg-1', 'schema' => 'schema-1', 'id' => '']));
		$this->assertFalse(condition: $leaf->isRegistrationSubject(['register' => 'other', 'schema' => 'schema-1', 'id' => 'x']));
		$this->assertFalse(condition: $leaf->isRegistrationSubject(['register' => 'reg-1', 'schema' => 'other', 'id' => 'x']));
		$this->assertFalse(condition: $leaf->isRegistrationSubject('not-an-array'));
	}//end testIsRegistrationSubject()

	/**
	 * The subject shillinq gets names the configured register and schema and the registration.
	 *
	 * @return void
	 */
	public function testSubjectNamesTheRegistration(): void {
		$subject = $this->leaf(provider: null)->subject('reg-77');

		$this->assertSame(expected: ['register' => 'reg-1', 'schema' => 'schema-1', 'id' => 'reg-77'], actual: $subject);
	}//end testSubjectNamesTheRegistration()
}//end class
