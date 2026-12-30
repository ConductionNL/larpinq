<?php

/**
 * Unit tests for the static metadata the beta-alignment capability pins.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\AppInfo
 *
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2024 Ruben Linde
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Ruben Linde <ruben@larpingapp.com>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

/**
 * Reads appinfo/info.xml, src/manifest.json and docs/readme.md and asserts
 * what the beta-alignment spec says they must contain.
 */
class BetaAlignmentMetadataTest extends TestCase
{
    /**
     * Absolute path of a file in the app root.
     *
     * @param string $relative Path relative to the app root.
     *
     * @return string The absolute path.
     */
    private function appFile(string $relative): string
    {
        return dirname(__DIR__, 3).'/'.$relative;
    }

    /**
     * The Dutch summary is its own text, not a copy of the English one.
     *
     * @spec openspec/specs/beta-alignment/spec.md#scenario-dutch-summary-is-real-dutch
     *
     * @return void
     */
    public function testDutchSummaryDiffersFromEnglishAndNamesTheFeatures(): void
    {
        $info = simplexml_load_file($this->appFile('appinfo/info.xml'));
        $this->assertNotFalse($info);

        $summaries = [];
        foreach ($info->summary as $summary) {
            $summaries[(string) $summary['lang']] = trim((string) $summary);
        }

        $this->assertArrayHasKey('en', $summaries);
        $this->assertArrayHasKey('nl', $summaries);
        $this->assertNotSame($summaries['en'], $summaries['nl']);
        $this->assertStringContainsString('Karakter', $summaries['nl']);
        $this->assertStringContainsString('LARP', $summaries['nl']);
        $this->assertStringNotContainsString('management for', $summaries['nl']);
    }

    /**
     * The licence, website, bugs and repository entries are filled in.
     *
     * @spec openspec/specs/beta-alignment/spec.md#requirement-infoxml-metadata-is-bilingual-and-accurate
     *
     * @return void
     */
    public function testInfoXmlDeclaresLicenceAndRemoteMatchingTheRepository(): void
    {
        $info = simplexml_load_file($this->appFile('appinfo/info.xml'));
        $this->assertNotFalse($info);

        $this->assertSame('EUPL-1.2', trim((string) $info->licence));
        $this->assertStringStartsWith('EUROPEAN UNION PUBLIC LICENCE', (string) file_get_contents($this->appFile('LICENSE')));
        $this->assertSame('https://github.com/ConductionNL/larpinq', trim((string) $info->website));
        $this->assertSame('https://github.com/ConductionNL/larpinq/issues', trim((string) $info->bugs));
        $this->assertSame('https://github.com/ConductionNL/larpinq', trim((string) $info->repository));
    }

    /**
     * The manifest lists openregister; info.xml names it only in a comment.
     *
     * @spec openspec/specs/beta-alignment/spec.md#scenario-declared-openregister-dependency
     *
     * @return void
     */
    public function testOpenRegisterDependencyIsDeclaredInTheManifestAndNotAsAnAppElement(): void
    {
        $manifest = json_decode((string) file_get_contents($this->appFile('src/manifest.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertContains('openregister', $manifest['dependencies']);

        $raw = (string) file_get_contents($this->appFile('appinfo/info.xml'));
        $this->assertStringContainsString('App dependency: openregister', $raw);

        $info = simplexml_load_file($this->appFile('appinfo/info.xml'));
        $this->assertNotFalse($info);
        $this->assertCount(0, $info->dependencies->app);
    }

    /**
     * The docs landing page holds a real description, not placeholder text.
     *
     * @spec openspec/specs/beta-alignment/spec.md#scenario-no-placeholder-content-in-docs-landing-page
     *
     * @return void
     */
    public function testDocsLandingPageHoldsARealDescription(): void
    {
        $readme = (string) file_get_contents($this->appFile('docs/readme.md'));

        $this->assertStringContainsString('Larpinq', $readme);
        $this->assertStringContainsString('live-action role-play', $readme);
        $this->assertGreaterThan(200, strlen($readme));
        $this->assertDoesNotMatchRegularExpression('/lorem ipsum|TODO|placeholder|coming soon/i', $readme);
    }
}
