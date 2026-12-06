import { describe, expect, it } from 'vitest'
import { accessToOptions, optionsToPayload, searchResultToOption } from './contractAccess'

describe('contractAccess', () => {
	it('turns stored entries into picker options with group labels', () => {
		const options = accessToOptions([
			{ type: 'user', id: 'dora', displayName: 'Dora D.' },
			{ type: 'group', id: 'einkauf', displayName: 'Einkauf' },
			{ type: 'user', id: 'gone' },
		])
		expect(options?.map((o) => o.id)).toEqual(['user:dora', 'group:einkauf', 'user:gone'])
		expect(options?.[0].label).toBe('Dora D.')
		expect(options?.[1].label).toContain('Einkauf')
		expect(options?.[2].label).toBe('gone')
	})

	it('keeps "not loaded" apart from "no entries"', () => {
		expect(accessToOptions(undefined)).toBeNull()
		expect(accessToOptions(null)).toBeNull()
		expect(accessToOptions([])).toEqual([])
	})

	it('leaves the field out when nothing was loaded, so the server keeps the stored entries', () => {
		expect(optionsToPayload(null)).toEqual({})
		expect(optionsToPayload([])).toEqual({ access: [] })
	})

	it('sends type and id of every option', () => {
		const options = [
			searchResultToOption({ type: 'user', uid: 'dora', displayName: 'Dora' }),
			searchResultToOption({ type: 'group', gid: 'einkauf', displayName: 'Einkauf' }),
		]
		expect(optionsToPayload(options)).toEqual({ access: [{ type: 'user', id: 'dora' }, { type: 'group', id: 'einkauf' }] })
	})

	it('round-trips stored entries unchanged', () => {
		const stored = [{ type: 'group' as const, id: 'einkauf', displayName: 'Einkauf' }]
		expect(optionsToPayload(accessToOptions(stored))).toEqual({ access: [{ type: 'group', id: 'einkauf' }] })
	})
})
