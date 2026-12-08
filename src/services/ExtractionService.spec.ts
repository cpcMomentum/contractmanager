/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import axios from '@nextcloud/axios'
import ExtractionService from './ExtractionService'

const EXTRACT = '/apps/contractmanager/api/extraction/extract'
const poll = (id: number) => `/apps/contractmanager/api/extraction/poll/${id}`

type Answer = { data: unknown } | (() => Promise<unknown>)

// extract and poll are both POST; the URL tells them apart. The last poll answer repeats.
function answer(first: Answer, ...polls: Answer[]) {
	const run = (a: Answer) => typeof a === 'function' ? a() : Promise.resolve(a)
	vi.mocked(axios.post).mockImplementation(async (url: string) => {
		if (url === EXTRACT) return run(first)
		return run(polls.length > 1 ? polls.shift() as Answer : polls[0])
	})
}

const pollCalls = () => vi.mocked(axios.post).mock.calls.filter(c => c[0] !== EXTRACT)

describe('ExtractionService.extractFromPdf (#565)', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		vi.mocked(axios.get).mockReset()
		vi.mocked(axios.post).mockReset()
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('gibt eine sofortige Antwort unverändert zurück, ohne nachzufragen', async () => {
		answer({ data: { success: true, data: { name: 'X' }, isScanned: false, pageCount: 2 } })

		const result = await ExtractionService.extractFromPdf('/a.pdf')

		expect(axios.post).toHaveBeenCalledWith(EXTRACT, { filePath: '/a.pdf' }, { signal: undefined })
		expect(pollCalls()).toHaveLength(0)
		expect(result).toEqual({ success: true, data: { name: 'X' }, isScanned: false, pageCount: 2 })
	})

	it('fragt per POST nach, nie per GET (die Abfrage kann die Analyse einreihen)', async () => {
		answer(
			{ data: { success: true, pending: true, taskId: 7 } },
			{ data: { success: true, data: { name: 'X' } } },
		)

		const promise = ExtractionService.extractFromPdf('/a.pdf')
		await vi.advanceTimersByTimeAsync(3000)
		await promise

		expect(axios.get).not.toHaveBeenCalled()
		expect(pollCalls().map(c => c[0])).toEqual([poll(7)])
	})

	it('fragt bei pending alle 3 Sekunden nach und liefert das Ergebnis', async () => {
		answer(
			{ data: { success: true, pending: true, taskId: 7, isScanned: false, pageCount: 3 } },
			{ data: { success: true, pending: true, taskId: 7 } },
			{ data: { success: true, data: { name: 'Fertig' } } },
		)

		const promise = ExtractionService.extractFromPdf('/a.pdf')
		await vi.advanceTimersByTimeAsync(2999)
		expect(pollCalls()).toHaveLength(0)
		await vi.advanceTimersByTimeAsync(1)
		expect(pollCalls()).toHaveLength(1)
		await vi.advanceTimersByTimeAsync(3000)

		const result = await promise
		expect(pollCalls()).toHaveLength(2)
		expect(result.success).toBe(true)
		expect(result.data).toEqual({ name: 'Fertig' })
		expect(result.isScanned).toBe(false)
		expect(result.pageCount).toBe(3)
	})

	it('fragt mit der zuletzt gelieferten taskId weiter (Scan: zweite Aufgabe)', async () => {
		answer(
			{ data: { success: true, pending: true, taskId: 1, isScanned: true, pageCount: 4 } },
			{ data: { success: true, pending: true, taskId: 2 } },
			{ data: { success: true, pending: true, taskId: 2 } },
			{ data: { success: true, data: { name: 'Scan' } } },
		)

		const promise = ExtractionService.extractFromPdf('/scan.pdf')
		await vi.advanceTimersByTimeAsync(9000)
		const result = await promise

		expect(pollCalls().map(c => c[0])).toEqual([poll(1), poll(2), poll(2)])
		expect(result.data).toEqual({ name: 'Scan' })
		expect(result.isScanned).toBe(true)
	})

	it('bricht nach 5 Minuten mit verständlicher Meldung ab', async () => {
		answer(
			{ data: { success: true, pending: true, taskId: 5 } },
			{ data: { success: true, pending: true, taskId: 5 } },
		)

		const promise = ExtractionService.extractFromPdf('/a.pdf')
		await vi.advanceTimersByTimeAsync(5 * 60 * 1000 + 3000)
		const result = await promise

		expect(result.success).toBe(false)
		expect(result.error).toContain('zu lange')
		const calls = pollCalls().length
		await vi.advanceTimersByTimeAsync(30000)
		expect(pollCalls().length).toBe(calls)
	})

	it('reicht Fehler der Abfrage als axios-Fehler weiter (Aufrufer liest response.data.error)', async () => {
		const error = { response: { data: { error: 'Anbieter nicht erreichbar' } } }
		answer(
			{ data: { success: true, pending: true, taskId: 5 } },
			() => Promise.reject(error),
		)

		const promise = ExtractionService.extractFromPdf('/a.pdf')
		const assertion = expect(promise).rejects.toBe(error)
		await vi.advanceTimersByTimeAsync(3000)
		await assertion
	})

	it('bricht per AbortSignal ab und fragt danach nicht mehr nach', async () => {
		answer(
			{ data: { success: true, pending: true, taskId: 5 } },
			{ data: { success: true, pending: true, taskId: 5 } },
		)
		const controller = new AbortController()

		const promise = ExtractionService.extractFromPdf('/a.pdf', controller.signal)
		const assertion = expect(promise).rejects.toMatchObject({ name: 'AbortError' })
		await vi.advanceTimersByTimeAsync(3000)
		const calls = pollCalls().length
		controller.abort()
		await assertion
		await vi.advanceTimersByTimeAsync(30000)
		expect(pollCalls().length).toBe(calls)
	})

	it('reicht das Signal an axios weiter', async () => {
		answer(
			{ data: { success: true, pending: true, taskId: 5 } },
			{ data: { success: true, data: { name: 'X' } } },
		)
		const controller = new AbortController()

		const promise = ExtractionService.extractFromPdf('/a.pdf', controller.signal)
		await vi.advanceTimersByTimeAsync(3000)
		await promise

		expect(axios.post).toHaveBeenCalledWith(EXTRACT, { filePath: '/a.pdf' }, { signal: controller.signal })
		expect(axios.post).toHaveBeenCalledWith(poll(5), null, { signal: controller.signal })
	})

	it('wirft AbortError, wenn während der ersten Anfrage abgebrochen wurde', async () => {
		const controller = new AbortController()
		answer(async () => {
			controller.abort()
			return { data: { success: true, data: { name: 'X' } } }
		})

		await expect(ExtractionService.extractFromPdf('/a.pdf', controller.signal)).rejects.toMatchObject({ name: 'AbortError' })
	})

	it('wirft AbortError, wenn während der Abfrage abgebrochen wurde', async () => {
		const controller = new AbortController()
		answer(
			{ data: { success: true, pending: true, taskId: 5 } },
			async () => {
				controller.abort()
				return { data: { success: true, data: { name: 'X' } } }
			},
		)

		const promise = ExtractionService.extractFromPdf('/a.pdf', controller.signal)
		const assertion = expect(promise).rejects.toMatchObject({ name: 'AbortError' })
		await vi.advanceTimersByTimeAsync(3000)
		await assertion
	})

	it('wirft AbortError statt des Serverfehlers, wenn zugleich abgebrochen wurde', async () => {
		const controller = new AbortController()
		answer(async () => {
			controller.abort()
			throw Object.assign(new Error('Bad Gateway'), { response: { status: 502, data: { error: 'x' } } })
		})

		await expect(ExtractionService.extractFromPdf('/a.pdf', controller.signal)).rejects.toMatchObject({ name: 'AbortError' })
	})

	it('bildet den Abbruch von axios auf AbortError ab', async () => {
		const canceled = Object.assign(new Error('canceled'), { name: 'CanceledError', code: 'ERR_CANCELED' })
		answer(() => Promise.reject(canceled))

		await expect(ExtractionService.extractFromPdf('/a.pdf')).rejects.toMatchObject({ name: 'AbortError' })
	})
})
