<?php

/**
 * FormsFeedbackAnswers: who submitted a form, from Forms' submissions.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/events-post-event-survey/specs/event-feedback/spec.md#requirement-game-masters-see-who-answered-req-eps-004
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\FormsFeedbackAnswers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * REQ-EPS-003 and REQ-EPS-004 of events-post-event-survey, against a fake Forms reader.
 */
#[CoversClass(FormsFeedbackAnswers::class)]
class FormsFeedbackAnswersTest extends TestCase {

	/**
	 * A submission as Forms' mapper returns it.
	 *
	 * Forms' Submission is a Nextcloud Entity: getUserId() is a `@method`
	 * served by Entity::__call, not a declared method, and the double does the same.
	 *
	 * @param string $uid The submitting user.
	 *
	 * @return object
	 */
	private static function submission(string $uid): object {
		return new class($uid) {
			/**
			 * Constructor.
			 *
			 * @param string $userId The user.
			 */
			public function __construct(protected string $userId) {
			}

			/**
			 * Serve getX() for a declared property, as Entity::__call does.
			 *
			 * @param string            $name      The method.
			 * @param array<int, mixed> $arguments The arguments.
			 *
			 * @return mixed
			 */
			public function __call(string $name, array $arguments): mixed {
				$property = lcfirst(substr($name, 3));
				if (str_starts_with($name, 'get') === true && property_exists($this, $property) === true) {
					return $this->$property;
				}

				throw new \BadMethodCallException($name);
			}
		};
	}//end submission()

	/**
	 * The reader over a container holding this mapper, or none.
	 *
	 * @param object|null $mapper The fake SubmissionMapper; null when Forms is absent.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return FormsFeedbackAnswers
	 */
	private function reader(?object $mapper, ?LoggerInterface $logger = null): FormsFeedbackAnswers {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(function (mixed ...$args) use ($mapper): mixed {
			self::assertSame([FormsFeedbackAnswers::SUBMISSION_MAPPER], array_slice($args, 0, 1));
			return $mapper !== null;
		});
		$container->method('get')->willReturnCallback(function (mixed ...$args) use ($mapper): mixed {
			self::assertSame([FormsFeedbackAnswers::SUBMISSION_MAPPER], array_slice($args, 0, 1));
			return $mapper;
		});

		return new FormsFeedbackAnswers(container: $container, logger: $logger ?? $this->createMock(LoggerInterface::class));
	}//end reader()

	/**
	 * Anna answered twice and Sanne not at all: Anna is listed once; anonymous answers name nobody.
	 *
	 * @return void
	 */
	public function testTheUsersWhoSubmittedEachOnce(): void {
		$mapper = new class([self::submission('anna'), self::submission('anna'), self::submission('anon-user-4f2a'), self::submission(''), self::submission('pieter')]) {
			/**
			 * Constructor.
			 *
			 * @param list<object> $rows The submissions.
			 */
			public function __construct(private readonly array $rows) {
			}

			/** @var list<int> */
			public array $asked = [];

			/**
			 * The submissions of a form.
			 *
			 * @param int $formId The form.
			 *
			 * @return list<object>
			 */
			public function findByForm(int $formId): array {
				$this->asked[] = $formId;
				return $this->rows;
			}
		};

		$this->assertSame(expected: ['anna', 'pieter'], actual: $this->reader(mapper: $mapper)->answeredBy(formId: 12));
		$this->assertSame(expected: [12], actual: $mapper->asked);
	}//end testTheUsersWhoSubmittedEachOnce()

	/**
	 * Without Forms, or without a form, nobody is known to have answered: null, not an empty list.
	 *
	 * @return void
	 */
	public function testWithoutFormsTheAnswerIsUnknown(): void {
		$this->assertNull(actual: $this->reader(mapper: null)->answeredBy(formId: 12));
		$this->assertNull(actual: $this->reader(mapper: new \stdClass())->answeredBy(formId: 0));
	}//end testWithoutFormsTheAnswerIsUnknown()

	/**
	 * A Forms that fails to read is logged and unknown.
	 *
	 * @return void
	 */
	public function testAFailingReadIsUnknown(): void {
		$mapper = new class {
			/**
			 * The submissions of a form.
			 *
			 * @param int $formId The form.
			 *
			 * @return never
			 */
			public function findByForm(int $formId): array {
				throw new RuntimeException('Forms is broken ' . $formId);
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertNull(actual: $this->reader(mapper: $mapper, logger: $logger)->answeredBy(formId: 12));
	}//end testAFailingReadIsUnknown()

	/**
	 * A Forms that answers something other than a list of submissions is unknown.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNoListIsUnknown(): void {
		$mapper = new class {
			/**
			 * Not a list of submissions.
			 *
			 * @param int $formId The form.
			 *
			 * @return string
			 */
			public function findByForm(int $formId): string {
				return 'form ' . $formId;
			}
		};

		$this->assertNull(actual: $this->reader(mapper: $mapper)->answeredBy(formId: 12));
	}//end testAnAnswerThatIsNoListIsUnknown()

	/**
	 * Rows that are no submission, or carry no user, name nobody.
	 *
	 * @return void
	 */
	public function testRowsWithoutAUserAreSkipped(): void {
		$mapper = new class([['userId' => 'anna'], new \stdClass(), 'pieter', self::submission('sanne')]) {
			/**
			 * Constructor.
			 *
			 * @param list<mixed> $rows The rows.
			 */
			public function __construct(private readonly array $rows) {
			}

			/**
			 * The rows of a form.
			 *
			 * @param int $formId The form.
			 *
			 * @return list<mixed>
			 */
			public function findByForm(int $formId): array {
				return $this->rows;
			}
		};

		$this->assertSame(expected: ['sanne'], actual: $this->reader(mapper: $mapper)->answeredBy(formId: 12));
	}//end testRowsWithoutAUserAreSkipped()
}//end class
