import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

const POLL_INTERVAL_MS = 3000
const MAX_WAIT_MS = 5 * 60 * 1000

export interface ExtractionStatus {
	configured: boolean
	provider?: string
	source?: 'own' | 'assistant'
}

export interface ExtractionData {
	[key: string]: unknown
	confidence?: number
	extractionNotes?: string
}

export interface ExtractionResult {
	success?: boolean
	data?: ExtractionData
	error?: string
	isScanned?: boolean
	pageCount?: number
	pending?: boolean
	taskId?: number
}

function abortError(): Error {
	const error = new Error('Aborted')
	error.name = 'AbortError'
	return error
}

// Resolves after ms, rejects early when the signal fires.
function wait(ms: number, signal?: AbortSignal): Promise<void> {
	return new Promise((resolve, reject) => {
		if (signal?.aborted) {
			reject(abortError())
			return
		}
		const onAbort = () => {
			clearTimeout(timer)
			reject(abortError())
		}
		const timer = setTimeout(() => {
			signal?.removeEventListener('abort', onAbort)
			resolve()
		}, ms)
		signal?.addEventListener('abort', onAbort, { once: true })
	})
}

// Callers see one abort kind: axios cancellation and a signal that fired during the await both become AbortError.
async function request<T>(call: () => Promise<T>, signal?: AbortSignal): Promise<T> {
	let response: T
	try {
		response = await call()
	} catch (e) {
		if (axios.isCancel(e) || signal?.aborted) throw abortError()
		throw e
	}
	if (signal?.aborted) throw abortError()
	return response
}

export default {
	// Polls with the latest task id while the backend answers "pending" (Nextcloud assistant).
	async extractFromPdf(filePath: string, signal?: AbortSignal): Promise<ExtractionResult> {
		const response = await request(() => axios.post<ExtractionResult>(
			generateUrl('/apps/contractmanager/api/extraction/extract'),
			{ filePath },
			{ signal },
		), signal)
		const first = response.data
		if (!first.pending || first.taskId === undefined) {
			return first
		}

		let taskId = first.taskId
		let waited = 0
		while (waited < MAX_WAIT_MS) {
			await wait(POLL_INTERVAL_MS, signal)
			waited += POLL_INTERVAL_MS
			const poll = await request(() => axios.post<ExtractionResult>(
				generateUrl('/apps/contractmanager/api/extraction/poll/' + taskId),
				null,
				{ signal },
			), signal)
			if (poll.data.pending) {
				taskId = poll.data.taskId ?? taskId
				continue
			}
			return { ...poll.data, isScanned: first.isScanned, pageCount: first.pageCount }
		}
		return {
			success: false,
			error: t('contractmanager', 'Die Analyse dauert zu lange. Bitte versuche es später noch einmal.'),
		}
	},

	async getStatus(): Promise<ExtractionStatus> {
		const response = await axios.get<ExtractionStatus>(
			generateUrl('/apps/contractmanager/api/extraction/status'),
		)
		return response.data
	},
}
