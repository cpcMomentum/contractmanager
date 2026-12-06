import { costForApi, normalizeCostInput } from './costFormat'
import { monthlyCost } from './costInterval'

// The sign is the only truth: a negative amount is an income, no separate flag is stored.

interface Amounted {
	cost?: string | null
	costInterval?: string | null
}

export function isIncome(contract: Amounted): boolean {
	const amount = parseFloat(String(contract.cost ?? ''))
	return Number.isFinite(amount) && amount < 0
}

export function splitSignedCost(value: string | number | null | undefined): { amount: string, income: boolean } {
	const normalized = normalizeCostInput(value)
	const amount = Number(normalized)
	if (normalized === '' || !Number.isFinite(amount)) {
		return { amount: normalized, income: false }
	}
	return { amount: Math.abs(amount).toFixed(2), income: amount < 0 }
}

export function signedCostForApi(value: string | number | null | undefined, income: boolean): string | null {
	const api = costForApi(value)
	if (api === null) {
		return null
	}
	const amount = Number(api)
	if (!Number.isFinite(amount)) {
		return api
	}
	const negative = (income || amount < 0) && amount !== 0
	return (negative ? -Math.abs(amount) : amount).toFixed(2)
}

export function formatContractAmount(cost: string | number | null | undefined, currency: string | null | undefined, locale: string): { text: string, income: boolean } {
	const amount = parseFloat(String(cost ?? ''))
	if (!Number.isFinite(amount)) {
		return { text: '', income: false }
	}
	const income = amount < 0
	const text = new Intl.NumberFormat(locale, {
		style: 'currency',
		currency: currency || 'EUR',
		signDisplay: income ? 'always' : 'auto',
	}).format(Math.abs(amount))
	return { text, income }
}

export function monthlyTotals(contracts: Amounted[]): { costs: number, income: number, incomeCount: number } {
	let costs = 0
	let income = 0
	let incomeCount = 0
	for (const contract of contracts) {
		const amount = parseFloat(String(contract.cost ?? ''))
		if (!Number.isFinite(amount)) continue
		const monthly = monthlyCost(amount, contract.costInterval)
		if (monthly === null) continue
		if (monthly < 0) {
			income -= monthly
			incomeCount++
		} else {
			costs += monthly
		}
	}
	return { costs, income, incomeCount }
}
