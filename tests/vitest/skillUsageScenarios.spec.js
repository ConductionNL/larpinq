/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The skill usage chart's data, top-10 and empty-state scenarios.
 *
 * The chart is a built-in `chart` widget of the dashboard manifest; the
 * grouping, ranking and cutoff run in nextcloud-vue from the widget's
 * `aggregate` block. Larpinq's half of each scenario is that block, so these
 * tests pin it: a change that drops the donut kind, the per-skill count, the
 * top-10 cutoff or the "Other" slice breaks the scenario it names.
 *
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-skill-usage-chart-with-data
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-skill-usage-chart-with-many-skills-shows-top-10
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-skill-usage-chart-with-no-data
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

const widget = (manifest.pages || [])
	.flatMap((page) => (page.config && page.config.widgets) || [])
	.find((entry) => entry.id === 'skill-usage')

describe('skill usage chart scenarios (larping-skill-widget)', () => {
	it('counts characters per skill in a donut titled "Skill usage by characters"', () => {
		const { aggregate, register, schema } = widget.content.dataSource
		expect(widget.content.chartKind).toBe('donut')
		expect(widget.title).toBe('Skill usage by characters')
		expect(en[widget.title]).toBeDefined()
		// One slice per skill, its size the number of characters carrying it.
		expect([register, schema]).toEqual(['larpinq', 'character'])
		expect(aggregate.groupBy).toBe('skills')
		expect(aggregate.metric).toBe('count')
	})

	it('shows the ten most used skills and groups the rest into an "Other" slice', () => {
		const { aggregate } = widget.content.dataSource
		expect(aggregate.topN).toBe(10)
		expect(aggregate.otherBucket).toBe(true)
	})

	it('shows a message instead of an empty chart when no character has a skill', () => {
		expect(widget.content.emptyLabel).toBe('No skill data available')
		expect(en[widget.content.emptyLabel]).toBe('No skill data available')
	})
})
