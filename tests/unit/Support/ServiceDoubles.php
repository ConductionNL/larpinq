<?php

/**
 * Interfaces for test doubles of services larpinq reaches without a type
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://larpingapp.com
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Support;

/*
 * OpenRegister's object service and mappers, and the document app's template
 * and PDF services, are fetched from the container by name, so larpinq has no
 * type to mock. PHPUnit 12 removed MockBuilder::addMethods(), which the tests
 * used to add these methods to a stdClass mock; they mock these interfaces now.
 */

/**
 * The mapper OpenRegister's object service hands out.
 */
interface OpenRegisterMapperDouble {

	/**
	 * Find one object.
	 *
	 * @param mixed ...$arguments The lookup.
	 *
	 * @return mixed The object.
	 */
	public function find(mixed ...$arguments): mixed;

	/**
	 * Find objects.
	 *
	 * @param mixed ...$arguments The query.
	 *
	 * @return mixed The objects.
	 */
	public function findAll(mixed ...$arguments): mixed;
}

/**
 * OpenRegister's object service.
 */
interface OpenRegisterObjectServiceDouble {

	/**
	 * The mapper for a register and schema.
	 *
	 * @param mixed ...$arguments The register and schema.
	 *
	 * @return mixed The mapper.
	 */
	public function getMapper(mixed ...$arguments): mixed;
}

/**
 * The document app's template service.
 */
interface DocumentTemplateServiceDouble {

	/**
	 * One template.
	 *
	 * @param mixed ...$arguments The template id.
	 *
	 * @return mixed The template.
	 */
	public function getTemplate(mixed ...$arguments): mixed;

	/**
	 * The templates in a namespace.
	 *
	 * @param mixed ...$arguments The namespace.
	 *
	 * @return mixed The templates.
	 */
	public function getTemplatesByNamespace(mixed ...$arguments): mixed;
}

/**
 * The document app's PDF service.
 */
interface DocumentPdfServiceDouble {

	/**
	 * Render a PDF.
	 *
	 * @param mixed ...$arguments The content, context and options.
	 *
	 * @return mixed The PDF.
	 */
	public function renderPdf(mixed ...$arguments): mixed;
}
