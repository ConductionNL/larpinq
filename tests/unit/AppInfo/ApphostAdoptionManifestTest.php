<?php

/**
 * Unit tests for the manifest and Application source the apphost-adoption capability pins.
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
 * Reads src/manifest.json and lib/AppInfo/Application.php and asserts what the
 * apphost-adoption spec says about the health block and the partial adoption.
 */
class ApphostAdoptionManifestTest extends TestCase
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
     * The manifest declares the two health checks, so the endpoint never answers ok over an empty set.
     *
     * @spec openspec/specs/apphost-adoption/spec.md#scenario-health-reports-the-declared-checks-never-an-empty-set
     *
     * @return void
     */
    public function testManifestDeclaresTheDatabaseAndOpenRegisterHealthChecks(): void
    {
        $manifest = json_decode((string) file_get_contents($this->appFile('src/manifest.json')), true, 512, JSON_THROW_ON_ERROR);
        $health = $manifest['observability']['health'];

        $this->assertSame('adr006', $health['statusCodePolicy']);
        $checks = [];
        foreach ($health['checks'] as $check) {
            $checks[$check['id']] = $check;
        }

        $this->assertSame(['database', 'openregister'], array_keys($checks));
        $this->assertSame('database', $checks['database']['type']);
        $this->assertSame('critical', $checks['database']['severity']);
        $this->assertSame('orAvailable', $checks['openregister']['type']);
        $this->assertSame('degraded', $checks['openregister']['severity']);
    }

    /**
     * No app-specific metric descriptor is declared: the engine adds larpinq_info and larpinq_up itself.
     *
     * @spec openspec/specs/apphost-adoption/spec.md#scenario-metrics-endpoint-is-admin-gated
     *
     * @return void
     */
    public function testManifestDeclaresNoAppSpecificMetrics(): void
    {
        $manifest = json_decode((string) file_get_contents($this->appFile('src/manifest.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayNotHasKey('metrics', $manifest['observability']);
    }

    /**
     * Application never calls Bootstrap::register(), so Larpinq's own controllers keep their names.
     *
     * @spec openspec/specs/apphost-adoption/spec.md#requirement-larpinq-keeps-its-own-boilerplate-and-does-not-adopt-bootstrapregister
     *
     * @return void
     */
    public function testApplicationDoesNotCallTheAppHostBootstrapRegister(): void
    {
        $source = (string) file_get_contents($this->appFile('lib/AppInfo/Application.php'));
        $code = preg_replace('#//[^\n]*|/\*.*?\*/#s', '', $source);

        $this->assertDoesNotMatchRegularExpression('/Bootstrap::register\s*\(/', (string) $code);
        $this->assertMatchesRegularExpression('/GenericHealthController/', (string) $code);
        $this->assertMatchesRegularExpression('/GenericMetricsController/', (string) $code);
        $this->assertMatchesRegularExpression('/class_exists/', (string) $code);
    }
}
