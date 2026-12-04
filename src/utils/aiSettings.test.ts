import { describe, expect, it } from 'vitest'
import defaultUrls from '../../tests/fixtures/ai-default-urls.json'
import defaultModels from '../../tests/fixtures/ai-default-models.json'
import { AI_DEFAULT_MODELS, AI_DEFAULT_URLS, aiStatusKind, isAiActive, normalizeAiSource, urlAfterProviderSwitch } from './aiSettings'

describe('isAiActive (#151)', () => {
	it('is inactive without a provider', () => {
		expect(isAiActive({ aiProvider: '', aiApiKey: '' })).toBe(false)
		expect(isAiActive({ aiProvider: '', aiApiKey: 'sk-real-key' })).toBe(false)
	})

	it('is inactive with a provider but no key — the confusing "looks configured" case', () => {
		// A provider is chosen (URL/model placeholders would show) but no key is
		// stored, so analysis cannot run. Must read as inactive, not active.
		expect(isAiActive({ aiProvider: 'claude', aiApiKey: '' })).toBe(false)
	})

	it('is active with a provider and a stored (masked) key', () => {
		expect(isAiActive({ aiProvider: 'claude', aiApiKey: '••••••••' })).toBe(true)
	})

	it('is active with a provider and a freshly entered clear-text key', () => {
		expect(isAiActive({ aiProvider: 'openai_compatible', aiApiKey: 'sk-abc123' })).toBe(true)
	})

	it('treats null/undefined as absent', () => {
		expect(isAiActive({ aiProvider: null, aiApiKey: null })).toBe(false)
		expect(isAiActive({ aiProvider: 'claude', aiApiKey: null })).toBe(false)
		expect(isAiActive({})).toBe(false)
	})
})

describe('isAiActive with own server (#544)', () => {
	it('is active without key when an own server URL is set', () => {
		expect(isAiActive({ aiProvider: 'openai_compatible', aiApiKey: '', aiApiUrl: 'http://192.168.10.63:1234/v1' })).toBe(true)
		expect(isAiActive({ aiProvider: 'claude', aiApiKey: '', aiApiUrl: 'http://proxy.intern:8080' })).toBe(true)
	})

	it('still needs a key for the provider default URL', () => {
		expect(isAiActive({ aiProvider: 'openai_compatible', aiApiKey: '', aiApiUrl: 'https://api.openai.com/v1' })).toBe(false)
		expect(isAiActive({ aiProvider: 'openai_compatible', aiApiKey: '', aiApiUrl: 'https://api.openai.com/v1/' })).toBe(false)
		expect(isAiActive({ aiProvider: 'claude', aiApiKey: '', aiApiUrl: 'https://api.anthropic.com' })).toBe(false)
		expect(isAiActive({ aiProvider: 'openai_compatible', aiApiKey: '', aiApiUrl: '' })).toBe(false)
	})

	it('stays inactive without provider even with own URL', () => {
		expect(isAiActive({ aiProvider: '', aiApiKey: '', aiApiUrl: 'http://192.168.10.63:1234/v1' })).toBe(false)
	})
})

describe('urlAfterProviderSwitch (#544)', () => {
	it('clears the previous provider default', () => {
		expect(urlAfterProviderSwitch('https://api.openai.com/v1', 'openai_compatible')).toBe('')
		expect(urlAfterProviderSwitch('https://api.anthropic.com/', 'claude')).toBe('')
	})

	it('keeps an own server URL and handles no previous provider', () => {
		expect(urlAfterProviderSwitch('http://192.168.10.63:1234/v1', 'openai_compatible')).toBe('http://192.168.10.63:1234/v1')
		expect(urlAfterProviderSwitch('https://api.openai.com/v1', '')).toBe('https://api.openai.com/v1')
	})
})

// SettingsServiceTest checks the PHP list against the same file.
describe('AI default URLs', () => {
	it('match the shared fixture', () => {
		expect(AI_DEFAULT_URLS).toEqual(defaultUrls)
	})
})

// SettingsServiceTest checks the PHP list against the same file.
describe('AI default models', () => {
	it('match the shared fixture', () => {
		expect(AI_DEFAULT_MODELS).toEqual(defaultModels)
	})
})

describe('Quelle Nextcloud-Assistent (#565)', () => {
	it('normalisiert die Quelle, Standard ist eigene Eintragung', () => {
		expect(normalizeAiSource(undefined)).toBe('own')
		expect(normalizeAiSource('')).toBe('own')
		expect(normalizeAiSource('quatsch')).toBe('own')
		expect(normalizeAiSource('assistant')).toBe('assistant')
		expect(normalizeAiSource('own')).toBe('own')
	})

	it('eigene Eintragung verhält sich wie bisher', () => {
		expect(isAiActive({ aiSource: 'own', aiProvider: 'claude', aiApiKey: 'k' })).toBe(true)
		expect(isAiActive({ aiProvider: 'claude', aiApiKey: 'k' })).toBe(true)
		expect(isAiActive({ aiSource: 'own', aiProvider: 'claude', aiApiKey: '' })).toBe(false)
	})

	it('Assistent ist aktiv, wenn ein Text-Anbieter eingerichtet ist, unabhängig von den eigenen Feldern', () => {
		expect(isAiActive({ aiSource: 'assistant', aiAssistant: { text: true, ocr: false } })).toBe(true)
		expect(isAiActive({ aiSource: 'assistant', aiAssistant: { text: false, ocr: true } })).toBe(false)
		expect(isAiActive({ aiSource: 'assistant' })).toBe(false)
		expect(isAiActive({ aiSource: 'assistant', aiProvider: 'claude', aiApiKey: 'k' })).toBe(false)
	})

	it('Statustext nennt Quelle und fehlende Teile', () => {
		expect(aiStatusKind({ aiSource: 'assistant', aiAssistant: { text: true, ocr: true } })).toBe('assistant-ready')
		expect(aiStatusKind({ aiSource: 'assistant', aiAssistant: { text: true, ocr: false } })).toBe('assistant-ready')
		expect(aiStatusKind({ aiSource: 'assistant', aiAssistant: { text: false, ocr: false } })).toBe('assistant-missing')
		expect(aiStatusKind({ aiSource: 'own', aiProvider: 'claude', aiApiKey: 'k' })).toBe('own-active')
		expect(aiStatusKind({ aiSource: 'own', aiProvider: 'claude', aiApiKey: '' })).toBe('own-no-key')
		expect(aiStatusKind({ aiSource: 'own', aiProvider: '' })).toBe('own-disabled')
	})
})
