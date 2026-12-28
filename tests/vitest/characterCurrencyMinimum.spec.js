import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const register = JSON.parse(readFileSync('lib/Settings/larpinq_register.json', 'utf8'))
const properties = register.components.schemas.character.properties

describe('character currency (CHAR-032)', () => {
	it.each(['gold', 'silver', 'copper'])('%s is an integer that cannot go below zero', (key) => {
		expect(properties[key].type).toBe('integer')
		expect(properties[key].minimum).toBe(0)
		expect(properties[key].default).toBe(0)
	})
})
