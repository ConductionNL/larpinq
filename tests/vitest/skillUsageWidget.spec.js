/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard's skill usage chart.
 *
 * The bespoke SkillUsageChart component (GraphQL facet buckets processed in
 * larpinq) was dissolved into a built-in `chart` manifest widget in ADR-049
 * Phase 4. Bucket grouping, sorting and label resolution now run in
 * nextcloud-vue's chart widget from the manifest's `aggregate` block, so
 * larpinq's half of the facet-processing scenarios is that block. These
 * tests pin it: a change that drops the grouping, the count metric, the
 * label lookup or the empty text breaks the chart the scenarios describe.
 *
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-one-aggregate-declaration-drives-the-chart
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-bucket-labels-are-skill-names
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-the-largest-buckets-are-kept
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-no-skill-data-shows-the-empty-label
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const en = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n/en.json'), 'utf8'),
).translations

/**
 * Every widget definition on every page of the manifest.
 *
 * @return {Array<object>} The widget definitions.
 */
function allWidgets() {
	return (manifest.pages || []).flatMap(
		(page) => (page.config && page.config.widgets) || [],
	)
}

const widget = allWidgets().find((entry) => entry.id === 'skill-usage')

describe('skill usage chart (larping-skill-widget)', () => {
	it('is a built-in chart widget placed on the dashboard', () => {
		expect(widget).toBeDefined()
		expect(widget.type).toBe('chart')
		const placed = (manifest.pages || []).some((page) =>
			((page.config && page.config.layout) || []).some(
				(cell) => cell.widgetId === 'skill-usage',
			),
		)
		expect(placed).toBe(true)
	})

	it('groups characters by their skills and counts them, most used first', () => {
		const source = widget.content.dataSource
		expect(source.register).toBe('larpinq')
		expect(source.schema).toBe('character')
		// One bucket per skill, its size the number of characters carrying it;
		// topN keeps the largest buckets, so the chart is ordered by count.
		expect(source.aggregate.groupBy).toBe('skills')
		expect(source.aggregate.metric).toBe('count')
		expect(source.aggregate.topN).toBeGreaterThan(0)
	})

	it('labels each bucket with the skill name, not its UUID', () => {
		const resolve = widget.content.dataSource.aggregate.labelResolve
		// The seed key, not `skill`: pipelinq also registers a `skill` schema.
		expect(resolve.schema).toBe('larping_skill')
		expect(resolve.labelField).toBe('name')
	})

	it('shows a translated empty text when there are no buckets', () => {
		expect(widget.content.emptyLabel).toBe('No skill data available')
		expect(en[widget.content.emptyLabel]).toBe('No skill data available')
		expect(en[widget.title]).toBeDefined()
	})
})
