import { describe, expect, it } from 'vitest'
import { formatContractAmount, isIncome, monthlyTotals, signedCostForApi, splitSignedCost } from './income'

describe('splitSignedCost (#411)', () => {
	it('reads a negative amount as income without the minus', () => {
		expect(splitSignedCost('-50.00')).toEqual({ amount: '50.00', income: true })
		expect(splitSignedCost('-0.5')).toEqual({ amount: '0.50', income: true })
	})

	it('keeps costs, zero and empty values as they are', () => {
		expect(splitSignedCost('49.9')).toEqual({ amount: '49.90', income: false })
		expect(splitSignedCost('0.00')).toEqual({ amount: '0.00', income: false })
		expect(splitSignedCost('-0')).toEqual({ amount: '0.00', income: false })
		expect(splitSignedCost(null)).toEqual({ amount: '', income: false })
		expect(splitSignedCost('')).toEqual({ amount: '', income: false })
	})
})

describe('signedCostForApi (#411)', () => {
	it('puts the minus in front of an income', () => {
		expect(signedCostForApi('50,5', true)).toBe('-50.50')
		expect(signedCostForApi('50.50', false)).toBe('50.50')
	})

	it('treats a typed minus as income even before the switch caught up', () => {
		expect(signedCostForApi('-50', false)).toBe('-50.00')
		expect(signedCostForApi('-50', true)).toBe('-50.00')
	})

	it('sends no amount and no negative zero', () => {
		expect(signedCostForApi('', true)).toBeNull()
		expect(signedCostForApi(null, true)).toBeNull()
		expect(signedCostForApi('0', true)).toBe('0.00')
	})

	it('leaves unreadable input for the validation to report', () => {
		expect(signedCostForApi('abc', true)).toBe('abc')
	})
})

describe('isIncome (#411)', () => {
	it('is true only for a negative amount', () => {
		expect(isIncome({ cost: '-10.00' })).toBe(true)
		expect(isIncome({ cost: '10.00' })).toBe(false)
		expect(isIncome({ cost: '0.00' })).toBe(false)
		expect(isIncome({ cost: null })).toBe(false)
		expect(isIncome({})).toBe(false)
	})
})

describe('formatContractAmount (#411)', () => {
	it('shows an income with a plus and marks it', () => {
		expect(formatContractAmount('-50', 'EUR', 'de-DE')).toEqual({ text: '+50,00 €', income: true })
	})

	it('shows a cost as before', () => {
		expect(formatContractAmount('50', 'EUR', 'de-DE')).toEqual({ text: '50,00 €', income: false })
		expect(formatContractAmount('12.5', 'USD', 'en-US')).toEqual({ text: '$12.50', income: false })
	})

	it('has no text without an amount', () => {
		expect(formatContractAmount(null, 'EUR', 'de-DE')).toEqual({ text: '', income: false })
		expect(formatContractAmount('', 'EUR', 'de-DE')).toEqual({ text: '', income: false })
	})
})

describe('monthlyTotals (#411)', () => {
	it('adds costs and incomes separately on the month', () => {
		const totals = monthlyTotals([
			{ cost: '120', costInterval: 'yearly' },
			{ cost: '30', costInterval: 'monthly' },
			{ cost: '-60', costInterval: 'quarterly' },
			{ cost: '-5', costInterval: 'monthly' },
		])
		expect(totals.costs).toBeCloseTo(40, 10)
		expect(totals.income).toBeCloseTo(25, 10)
		expect(totals.incomeCount).toBe(2)
	})

	it('skips amounts without a monthly value', () => {
		expect(monthlyTotals([{ cost: '-500', costInterval: 'one_time' }, { cost: null, costInterval: 'monthly' }]))
			.toEqual({ costs: 0, income: 0, incomeCount: 0 })
	})
})
