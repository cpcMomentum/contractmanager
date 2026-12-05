import { describe, expect, it } from 'vitest'
import { principalFromContract, principalToPayload, saveErrorMessage } from './responsible'

describe('principalFromContract', () => {
	it('liefert null ohne Verantwortliche', () => {
		expect(principalFromContract({})).toBeNull()
	})

	it('baut eine Person', () => {
		expect(principalFromContract({ responsibleUser: 'anna' })).toMatchObject({ id: 'user:anna', uid: 'anna', type: 'user', label: 'anna' })
	})

	it('baut eine Gruppe mit Gruppen-Kennzeichnung im Label', () => {
		const p = principalFromContract({ responsibleGroup: 'buchhaltung' })
		expect(p).toMatchObject({ id: 'group:buchhaltung', gid: 'buchhaltung', type: 'group' })
		expect(p?.label).toContain('buchhaltung')
		expect(p?.label).toContain('Gruppe')
	})

	it('nimmt den Anzeigenamen der Gruppe ins Label und behält die Kennung', () => {
		const p = principalFromContract({ responsibleGroup: 'fin-01' }, 'Finanzen')
		expect(p).toMatchObject({ id: 'group:fin-01', gid: 'fin-01', displayName: 'Finanzen', type: 'group' })
		expect(p?.label).toContain('Finanzen')
		expect(p?.label).not.toContain('fin-01')
	})

	it('maskiert Sonderzeichen im Gruppennamen nicht als HTML', () => {
		expect(principalFromContract({ responsibleGroup: 'x' }, 'Forschung & Entwicklung')?.label).toBe('Forschung & Entwicklung (Gruppe)')
	})

	it('bevorzugt die Gruppe nicht vor der Person, wenn beides käme', () => {
		expect(principalFromContract({ responsibleUser: 'anna', responsibleGroup: 'x' })?.type).toBe('user')
	})
})

describe('principalToPayload', () => {
	it('schickt immer beide Felder', () => {
		expect(principalToPayload(null)).toEqual({ responsibleUser: null, responsibleGroup: null })
	})

	it('Person leert die Gruppe', () => {
		expect(principalToPayload({ id: 'user:anna', uid: 'anna', type: 'user' })).toEqual({ responsibleUser: 'anna', responsibleGroup: null })
	})

	it('Gruppe leert die Person', () => {
		expect(principalToPayload({ id: 'group:buchhaltung', gid: 'buchhaltung', type: 'group' })).toEqual({ responsibleUser: null, responsibleGroup: 'buchhaltung' })
	})

	it('leitet die ID aus dem id-Feld ab, wenn uid/gid fehlen', () => {
		expect(principalToPayload({ id: 'group:a:b', type: 'group' })).toEqual({ responsibleUser: null, responsibleGroup: 'a:b' })
		expect(principalToPayload({ id: 'user:anna', type: 'user' })).toEqual({ responsibleUser: 'anna', responsibleGroup: null })
	})
})

describe('saveErrorMessage', () => {
	it('zeigt die Servermeldung bei 402', () => {
		expect(saveErrorMessage({ response: { status: 402, data: { error: 'Gruppen gehören zu WerkPlus.' } } }, 'Fallback')).toBe('Gruppen gehören zu WerkPlus.')
	})

	it('zeigt den Feldfehler bei 400', () => {
		expect(saveErrorMessage({ response: { status: 400, data: { errors: { responsibleGroup: 'Die Gruppe existiert nicht.' } } } }, 'Fallback')).toBe('Die Gruppe existiert nicht.')
	})

	it('fällt sonst zurück', () => {
		expect(saveErrorMessage(new Error('x'), 'Fallback')).toBe('Fallback')
		expect(saveErrorMessage({ response: { status: 500, data: {} } }, 'Fallback')).toBe('Fallback')
	})
})
