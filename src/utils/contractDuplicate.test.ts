import { describe, expect, it } from 'vitest'
import type { Contract } from '../store/contracts'
import { contractForDuplicate } from './contractDuplicate'

/** A cancelled, archived contract: exactly the case reported in #307. */
const cancelled: Contract = {
	id: 42,
	name: 'Stromvertrag',
	vendor: 'Stadtwerke',
	vendorContactUid: 'abc-123',
	status: 'cancelled',
	categoryId: 7,
	startDate: '2019-03-01',
	endDate: '2026-02-28',
	cancelledOn: '2026-08-01',
	cancelledTo: '2026-02-28',
	cancellationPeriod: '3 months',
	contractType: 'auto_renewal',
	renewalPeriod: '12 months',
	cost: '84.50',
	currency: 'EUR',
	costInterval: 'monthly',
	reminderEnabled: true,
	reminderDays: 30,
	notes: 'Kundennummer 12345',
	isPrivate: true,
	archived: true,
}

describe('contractForDuplicate (#307)', () => {
	it('clears the term dates so the picker opens on the current month', () => {
		const copy = contractForDuplicate(cancelled, 'Kopie')

		expect(copy.startDate).toBeNull()
		expect(copy.endDate).toBeNull()
	})

	it('drops the cancellation of the original, which never applied to the copy', () => {
		const copy = contractForDuplicate(cancelled, 'Kopie')

		expect(copy.cancelledOn).toBeNull()
		expect(copy.cancelledTo).toBeNull()
		expect(copy.status).toBe('active')
	})

	it('never marks a new contract as archived or trashed', () => {
		const copy = contractForDuplicate(cancelled, 'Kopie')

		expect(copy.archived).toBe(false)
		expect(copy.deletedAt).toBeNull()
	})

	it('keeps everything worth reusing for a follow-up contract', () => {
		const copy = contractForDuplicate(cancelled, 'Kopie')

		expect(copy.vendor).toBe('Stadtwerke')
		expect(copy.vendorContactUid).toBe('abc-123')
		expect(copy.categoryId).toBe(7)
		expect(copy.cost).toBe('84.50')
		expect(copy.currency).toBe('EUR')
		expect(copy.costInterval).toBe('monthly')
		expect(copy.cancellationPeriod).toBe('3 months')
		expect(copy.contractType).toBe('auto_renewal')
		expect(copy.renewalPeriod).toBe('12 months')
		expect(copy.reminderEnabled).toBe(true)
		expect(copy.reminderDays).toBe(30)
		expect(copy.notes).toBe('Kundennummer 12345')
	})

	it('keeps the private flag so a copy is never more visible than its original', () => {
		expect(contractForDuplicate(cancelled, 'Kopie').isPrivate).toBe(true)
		expect(contractForDuplicate({ ...cancelled, isPrivate: false }, 'Kopie').isPrivate).toBe(false)
	})

	it('marks the copy as new and appends the translated suffix', () => {
		const copy = contractForDuplicate(cancelled, 'Kopie')

		expect(copy.id).toBeNull()
		expect(copy.name).toBe('Stromvertrag (Kopie)')
		expect(contractForDuplicate(cancelled, 'copy').name).toBe('Stromvertrag (copy)')
	})

	it('leaves the original untouched', () => {
		contractForDuplicate(cancelled, 'Kopie')

		expect(cancelled.startDate).toBe('2019-03-01')
		expect(cancelled.cancelledOn).toBe('2026-08-01')
		expect(cancelled.archived).toBe(true)
	})
})

describe('contractForDuplicate responsible group', () => {
	const grouped: Contract = { ...cancelled, responsibleUser: null, responsibleGroup: 'buchhaltung' }

	it('drops the group when groups are not available, so saving the copy is not a new assignment', () => {
		expect(contractForDuplicate(grouped, 'Kopie', false).responsibleGroup).toBeNull()
		expect(contractForDuplicate(grouped, 'Kopie').responsibleGroup).toBeNull()
	})

	it('keeps the group when groups are available', () => {
		expect(contractForDuplicate(grouped, 'Kopie', true).responsibleGroup).toBe('buchhaltung')
	})

	it('keeps the responsible person as is', () => {
		const person: Contract = { ...cancelled, responsibleUser: 'anna', responsibleGroup: null }
		expect(contractForDuplicate(person, 'Kopie', false).responsibleUser).toBe('anna')
	})
})

describe('contractForDuplicate: Freigaben', () => {
	const shared: Contract = { ...cancelled, isPrivate: true, access: [{ type: 'group', id: 'einkauf', displayName: 'Einkauf' }] }

	it('copies no access entries without WerkPlus, so the server has nothing new to refuse', () => {
		expect(contractForDuplicate(shared, 'Kopie', false, false).access).toEqual([])
		expect(contractForDuplicate(shared, 'Kopie').access).toEqual([])
	})

	it('keeps the access entries with WerkPlus', () => {
		expect(contractForDuplicate(shared, 'Kopie', false, true).access).toEqual(shared.access)
	})
})
