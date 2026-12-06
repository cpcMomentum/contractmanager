/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import ContractForm from './ContractForm.vue'
import { userDefaults } from '../userPreferences'
import ContractService from '../services/ContractService'

// Die echten Komponenten ziehen ihr CSS mit, das der Test-Runner nicht laedt.
vi.mock('@nextcloud/vue/components/NcModal', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcSelect', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcCheckboxRadioSwitch', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({ default: {} }))
vi.mock('@nextcloud/dialogs', () => ({ getFilePickerBuilder: vi.fn(), showSuccess: vi.fn(), showError: vi.fn(), showWarning: vi.fn() }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'admin' }) }))
vi.mock('@nextcloud/initial-state', () => ({ loadState: (_app: string, _key: string, fallback: unknown) => fallback }))

const FAKE_NOW = new Date('2026-06-15T08:00:00Z')
const day = (offset: number) => {
	const d = new Date(FAKE_NOW)
	d.setDate(d.getDate() + offset)
	return d.toISOString().slice(0, 10)
}

const summaryChip = (ContractForm.computed as unknown as Record<string, (this: Record<string, unknown>) => unknown>).summaryChip

const chipFor = (payload: Record<string, unknown>) => summaryChip.call({
	formToPayload: () => ({ id: 1, ...payload }),
	defaultReminderDays: 14,
	form: { contractType: payload.contractType },
})

describe('ContractForm: Status im Kopf', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		vi.setSystemTime(FAKE_NOW)
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it.each([
		[{ status: 'active', contractType: 'fixed', startDate: day(10), endDate: day(400) }, 'planned', 'Geplant'],
		[{ status: 'active', contractType: 'auto_renewal', endDate: day(20), cancellationPeriod: '7 days', renewalPeriod: '12 months' }, 'soon', 'Kündigungsfrist endet'],
		[{ status: 'active', contractType: 'fixed', endDate: day(5) }, 'soon', 'endet'],
		[{ status: 'active', contractType: 'fixed', endDate: day(-3) }, 'ended', 'Beendet'],
		[{ status: 'cancelled', contractType: 'auto_renewal', endDate: day(60), cancelledOn: day(-5), cancelledTo: day(60) }, 'cancelled', 'Gekündigt'],
		[{ status: 'active', contractType: 'fixed', endDate: day(200) }, 'active-fixed', 'Laufend'],
		[{ status: 'active', contractType: 'auto_renewal', endDate: day(200), cancellationPeriod: '1 months', renewalPeriod: '12 months' }, 'active', 'Laufend'],
	])('%j → %s / %s', (payload, cls, label) => {
		expect(chipFor(payload)).toEqual({ cls, label })
	})
})

describe('ContractForm: Vorgaben für neue Verträge', () => {
	const methods = ContractForm.methods as unknown as Record<string, (this: unknown, ...args: unknown[]) => Record<string, unknown>>

	afterEach(() => {
		userDefaults.defaultCurrency = 'EUR'
		userDefaults.defaultAmountType = 'netto'
	})

	it('startet mit Leitwährung und Betragsart aus den Einstellungen', () => {
		userDefaults.defaultCurrency = 'CHF'
		userDefaults.defaultAmountType = 'brutto'
		const form = methods.getInitialForm.call({})
		expect(form.currency).toBe('CHF')
		expect(form.amountType).toBe('brutto')
	})
})

describe('ContractForm: Gruppen als Verantwortliche', () => {
	type Ctx = Record<string, unknown>
	const methods = ContractForm.methods as unknown as Record<string, (this: Ctx, ...args: unknown[]) => unknown>
	const computedFns = ContractForm.computed as unknown as Record<string, (this: Ctx) => unknown>
	const group = { id: 'group:buchhaltung', gid: 'buchhaltung', displayName: 'Buchhaltung', type: 'group' }
	const user = { id: 'user:anna', uid: 'anna', displayName: 'Anna', type: 'user' }

	afterEach(() => {
		vi.restoreAllMocks()
	})

	const payloadFor = (principal: unknown) => {
		const form = { ...(methods.getInitialForm.call({}) as Ctx), name: 'X', vendor: 'Y', responsiblePrincipal: principal }
		return methods.formToPayload.call({ form, formatDateForApi: (d: string) => d, formatPeriod: methods.formatPeriod }) as Ctx
	}

	it('schickt immer beide Felder, ohne Auswahl beide leer', () => {
		const p = payloadFor(null)
		expect(p).toHaveProperty('responsibleUser', null)
		expect(p).toHaveProperty('responsibleGroup', null)
	})

	it('Gruppe wählen setzt responsibleGroup und leert responsibleUser', () => {
		const p = payloadFor(group)
		expect(p.responsibleGroup).toBe('buchhaltung')
		expect(p.responsibleUser).toBeNull()
	})

	it('Person wählen setzt responsibleUser und leert responsibleGroup', () => {
		const p = payloadFor(user)
		expect(p.responsibleUser).toBe('anna')
		expect(p.responsibleGroup).toBeNull()
	})

	it('zeigt beim Öffnen die gespeicherte Gruppe', () => {
		const form = methods.getInitialForm.call({}) as Ctx
		expect(form.responsiblePrincipal).toBeNull()
		const ctx: Ctx = { parsePeriodForForm: () => ({ value: '1', unit: 'months' }) }
		const loaded = methods.contractToForm.call(ctx, { id: 1, name: 'X', vendor: 'Y', responsibleGroup: 'buchhaltung' }) as Ctx
		expect(loaded.responsiblePrincipal).toMatchObject({ type: 'group', gid: 'buchhaltung' })
	})

	it('zeigt beim Öffnen den Anzeigenamen der Gruppe, gespeichert bleibt die Kennung', () => {
		const ctx: Ctx = { parsePeriodForForm: () => ({ value: '1', unit: 'months' }) }
		const loaded = methods.contractToForm.call(ctx, { id: 1, name: 'X', vendor: 'Y', responsibleGroup: 'buchhaltung', responsibleGroupName: 'Buchhaltung & Finanzen' }) as Ctx
		expect(loaded.responsiblePrincipal).toMatchObject({ gid: 'buchhaltung', label: 'Buchhaltung & Finanzen (Gruppe)' })
	})

	it('mischt Personen und Gruppen im Picker, Gruppen mit Kennzeichnung', () => {
		const options = computedFns.responsibleOptions.call({ responsibleSearchResults: [user, group] }) as { label: string }[]
		expect(options[0].label).toBe('Anna')
		expect(options[1].label).toContain('Buchhaltung')
		expect(options[1].label).toContain('Gruppe')
	})

	it('sucht Gruppen mit, wenn WerkPlus sie freigibt', async () => {
		vi.spyOn(ContractService, 'searchUsers').mockResolvedValue([user])
		const spy = vi.spyOn(ContractService, 'searchGroups').mockResolvedValue([group])
		const ctx: Ctx = { groupResponsibleAvailable: true, responsibleSearchResults: [], responsibleSearching: false }
		await methods.fetchResponsibleUsers.call(ctx, 'a')
		expect(spy).toHaveBeenCalledWith('a')
		expect((ctx.responsibleSearchResults as unknown[]).length).toBe(2)
	})

	it('bietet ohne Freigabe nur Personen an und fragt keine Gruppen ab', async () => {
		vi.spyOn(ContractService, 'searchUsers').mockResolvedValue([user])
		const spy = vi.spyOn(ContractService, 'searchGroups').mockResolvedValue([group])
		const ctx: Ctx = { groupResponsibleAvailable: false, responsibleSearchResults: [], responsibleSearching: false }
		await methods.fetchResponsibleUsers.call(ctx, '')
		expect(spy).not.toHaveBeenCalled()
		expect(ctx.responsibleSearchResults).toEqual([user])
	})

	it('zeigt den WerkPlus-Hinweis nur ohne Freigabe und mit gewählter Gruppe', () => {
		const hint = computedFns.showGroupLicenseHint
		expect(hint.call({ groupResponsibleAvailable: false, form: { responsiblePrincipal: group } })).toBe(true)
		expect(hint.call({ groupResponsibleAvailable: true, form: { responsiblePrincipal: group } })).toBe(false)
		expect(hint.call({ groupResponsibleAvailable: false, form: { responsiblePrincipal: user } })).toBe(false)
		expect(hint.call({ groupResponsibleAvailable: false, form: { responsiblePrincipal: null } })).toBe(false)
	})
})

describe('ContractForm: Freigaben für weitere Personen und Gruppen', () => {
	type Ctx = Record<string, unknown>
	const methods = ContractForm.methods as unknown as Record<string, (this: Ctx, ...args: unknown[]) => unknown>
	const computedFns = ContractForm.computed as unknown as Record<string, (this: Ctx) => unknown>
	const stored = [{ id: 'user:dora', type: 'user', uid: 'dora', displayName: 'Dora', label: 'Dora' }]

	afterEach(() => {
		vi.restoreAllMocks()
	})

	it('zeigt das Feld bei eingeschränkten Verträgen mit WerkPlus', () => {
		const show = computedFns.showAccessField
		expect(show.call({ contractAccessAvailable: true, readOnly: false, form: { isPrivate: true, access: [] } })).toBe(true)
		expect(show.call({ contractAccessAvailable: true, readOnly: false, form: { isPrivate: false, access: stored } })).toBe(false)
	})

	it('blendet das leere Feld ohne WerkPlus aus, zeigt gespeicherte Freigaben aber weiter', () => {
		const show = computedFns.showAccessField
		expect(show.call({ contractAccessAvailable: false, readOnly: false, form: { isPrivate: true, access: [] } })).toBe(false)
		expect(show.call({ contractAccessAvailable: false, readOnly: false, form: { isPrivate: true, access: stored } })).toBe(true)
	})

	it('zeigt keine Auswahl, solange die Freigaben nicht geladen sind', () => {
		expect(computedFns.showAccessField.call({ contractAccessAvailable: true, readOnly: false, form: { isPrivate: true, access: null } })).toBe(false)
	})

	it('nennt WerkPlus nur bei gespeicherten Freigaben ohne Freischaltung', () => {
		const hint = computedFns.showAccessLicenseHint
		expect(hint.call({ contractAccessAvailable: false, form: { access: stored } })).toBe(true)
		expect(hint.call({ contractAccessAvailable: false, form: { access: [] } })).toBe(false)
		expect(hint.call({ contractAccessAvailable: true, form: { access: stored } })).toBe(false)
	})

	it('bietet ohne WerkPlus nichts zum Hinzufügen an und fragt den Server nicht', async () => {
		const users = vi.spyOn(ContractService, 'searchUsers').mockResolvedValue([])
		const ctx: Ctx = { contractAccessAvailable: false, accessSearchResults: [{ id: 'x' }], accessSearching: false }
		await methods.fetchAccessCandidates.call(ctx, 'a')
		expect(users).not.toHaveBeenCalled()
		expect(ctx.accessSearchResults).toEqual([])
		expect(computedFns.accessOptions.call({ contractAccessAvailable: false, accessSearchResults: stored })).toEqual([])
	})

	it('sucht mit WerkPlus Personen und Gruppen für die Freigabe', async () => {
		vi.spyOn(ContractService, 'searchUsers').mockResolvedValue([{ id: 'user:dora', uid: 'dora', displayName: 'Dora', type: 'user' }])
		const groups = vi.spyOn(ContractService, 'searchGroups').mockResolvedValue([{ id: 'group:einkauf', gid: 'einkauf', displayName: 'Einkauf', type: 'group' }])
		const ctx: Ctx = { contractAccessAvailable: true, accessSearchResults: [], accessSearching: false }
		await methods.fetchAccessCandidates.call(ctx, 'e')
		expect(groups).toHaveBeenCalledWith('e', 'access')
		expect((ctx.accessSearchResults as Array<{ id: string }>).map((o) => o.id)).toEqual(['user:dora', 'group:einkauf'])
	})

	it('schickt die Freigaben beim Speichern mit, und eine leere Liste nach dem Entfernen', () => {
		const payload = (access: unknown) => {
			const form = { ...(methods.getInitialForm.call({}) as Ctx), name: 'X', vendor: 'Y', isPrivate: true, access }
			return methods.formToPayload.call({ form, formatDateForApi: (d: string) => d, formatPeriod: methods.formatPeriod }) as Ctx
		}
		expect(payload(stored).access).toEqual([{ type: 'user', id: 'dora' }])
		expect(payload([]).access).toEqual([])
		expect(payload(null)).not.toHaveProperty('access')
	})
})

describe('ContractForm: Einnahmen (#411)', () => {
	type Ctx = Record<string, unknown>
	const methods = ContractForm.methods as unknown as Record<string, (this: Ctx, ...args: unknown[]) => unknown>

	const ctx = () => ({ formatDateForApi: (d: string) => d, formatPeriod: methods.formatPeriod, parsePeriodForForm: methods.parsePeriodForForm })

	const payloadFor = (cost: string, isIncome: boolean) => {
		const form = { ...(methods.getInitialForm.call({}) as Ctx), name: 'X', vendor: 'Y', cost, isIncome }
		return methods.formToPayload.call({ ...ctx(), form }) as Ctx
	}

	it('speichert eine Einnahme als negativen Betrag', () => {
		expect(payloadFor('50,5', true).cost).toBe('-50.50')
		expect(payloadFor('50,5', false).cost).toBe('50.50')
	})

	it('zeigt einen negativen Bestandsbetrag als Einnahme ohne Minus', () => {
		const form = methods.contractToForm.call(ctx(), { id: 1, name: 'Miete', vendor: 'M', cost: '-800.00', costInterval: 'monthly' }) as Ctx
		expect(form.cost).toBe('800.00')
		expect(form.isIncome).toBe(true)
	})

	it('stellt beim Verlassen des Felds ein getipptes Minus auf Einnahme um', () => {
		const self = { form: { cost: '-20', isIncome: false } }
		methods.normalizeCostField.call(self)
		expect(self.form).toEqual({ cost: '20.00', isIncome: true })
	})

	it('übernimmt aus der KI-Analyse das Vorzeichen als Einnahme', () => {
		const self = { form: { ...(methods.getInitialForm.call({}) as Ctx), isIncome: false } as Ctx }
		methods.applyExtractedData.call(self, { cost: '-850.00' })
		expect(self.form.cost).toBe('850.00')
		expect(self.form.isIncome).toBe(true)

		methods.applyExtractedData.call(self, { cost: '49.9' })
		expect(self.form.cost).toBe('49.90')
		expect(self.form.isIncome).toBe(true)
	})

	it('nennt im Kopf eine getippte Einnahme schon vor dem Verlassen des Felds Einnahme', () => {
		const label = (ContractForm.computed as unknown as Record<string, (this: Ctx) => unknown>).summaryCostKind
		expect(label.call({ form: { cost: '-50', isIncome: false } })).toBe('Einnahme')
		expect(label.call({ form: { cost: '50', isIncome: true } })).toBe('Einnahme')
		expect(label.call({ form: { cost: '50', isIncome: false } })).toBe('Kosten')
	})

	it('ein neuer Vertrag ist keine Einnahme', () => {
		expect((methods.getInitialForm.call({}) as Ctx).isIncome).toBe(false)
	})
})
