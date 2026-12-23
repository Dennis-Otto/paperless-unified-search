/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// js/settings.js, run in a context of its own with a small stand-in for the page of the
// settings and a fetch that answers as the test says: what the page shows and sends for
// each answer of Nextcloud, from a saved setting to the HTML page of maintenance mode.
// scripts/check-project.sh runs it with the coverage of every line and branch.

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { Script, createContext } from 'node:vm'

const url = new URL('../../js/settings.js', import.meta.url)
// The file URL as its name, so that the coverage of the test runner counts the script.
const script = new Script(readFileSync(url, 'utf8'), { filename: url.href })

const SAVE_URL = '/apps/paperless_unified_search/settings'
const CLEAR_URL = '/apps/paperless_unified_search/settings/diagnostics'
const TRY_URL = '/apps/paperless_unified_search/settings/try'
const ACCOUNT_URL = '/apps/paperless_unified_search/settings/account'
const STATE_URL = '/apps/paperless_unified_search/settings/state'
const USERS_URL = '/apps/paperless_unified_search/settings/users'
const GROUPS_URL = USERS_URL.replace('users', 'groups')
const STORED = 'https://paperless.example.com'
const SUCCESS = 'paperless-unified-search-status--success'
const WARNING = 'paperless-unified-search-status--warning'
const ERROR = 'paperless-unified-search-status--error'
const PENDING = 'paperless-unified-search-status--pending'

class ClassList {
	#names = new Set()

	add(name) {
		this.#names.add(name)
	}

	toggle(name, force) {
		if (force) {
			this.#names.add(name)
		} else {
			this.#names.delete(name)
		}
	}

	contains(name) {
		return this.#names.has(name)
	}

	toString() {
		return [...this.#names].sort().join(' ')
	}
}

// An element with what the script uses of it.
class Element {
	constructor(id, properties = {}) {
		this.id = id
		this.classList = new ClassList()
		this.dataset = {}
		this.attributes = new Map()
		this.children = []
		this.listeners = new Map()
		this.textContent = ''
		this.value = ''
		this.defaultValue = ''
		this.checked = false
		this.disabled = false
		this.required = false
		this.placeholder = ''
		this.hidden = false
		this.open = false
		Object.assign(this, properties)
	}

	addEventListener(type, listener) {
		this.listeners.set(type, [...(this.listeners.get(type) ?? []), listener])
	}

	setAttribute(name, value) {
		this.attributes.set(name, String(value))
	}

	getAttribute(name) {
		return this.attributes.get(name) ?? null
	}

	replaceChildren(...children) {
		this.children = children
	}

	scrollIntoView(options) {
		this.scrolled = structuredClone(options)
	}

	append(...children) {
		this.children.push(...children)
	}

	querySelectorAll(selector) {
		assert.equal(selector, this.id === 'form' ? 'input' : '[data-verdict]')
		return this.children
	}

	focus() {
		this.document.activeElement = this
	}

	// The submit button of the form, pressed by a script.
	requestSubmit() {
		return this.dispatch('submit')
	}

	// Runs the listeners of the event and waits for them, as the page would until the
	// server has answered.
	async dispatch(type, properties = {}) {
		const event = { type, defaultPrevented: false, preventDefault() { this.defaultPrevented = true }, ...properties }
		await Promise.all((this.listeners.get(type) ?? []).map((listener) => listener(event)))
		return event
	}

	// A click of a button, which a disabled one ignores, as in the browser.
	click() {
		return this.disabled ? undefined : this.dispatch('click')
	}
}

// The fields of the form of the settings.
const CHECKBOXES = ['allow-local', 'always-search', 'users-always-search', 'new-document-alerts', 'document-tab', 'document-tab-complete', 'document-tab-notes', 'view-new', 'view-existing']
const TEXTS = ['url', 'token', 'superuser-token', 'archive-owner', 'public-url', 'link-group']

// The page as templates/settings.php renders it for $stored, the settings that Nextcloud
// keeps; `history: false` leaves out the button of the history, as without problems, and
// `sync` names the Paperless of Paperless Sync, which the template names while none is stored.
function page({ url = '', tokenConfigured = false, history = true, sync } = {}) {
	const ids = [
		'form', 'url', 'allow-local', 'token', 'token-unreadable', 'token-warnings', 'always-search', 'users-always-search', 'new-document-alerts', 'archive-owner',
		'document-tab', 'document-tab-complete', 'document-tab-notes', 'public-url', 'link-group', 'link-group-groups', 'public-url-error', 'link-group-error',
		'archive-owner-missing', 'per-user-archives', 'save', 'reset', 'status', 'diagnostics',
		'superuser-token', 'view-new', 'view-existing', 'create-account',
		'try-form', 'try-term', 'try-user', 'try', 'try-status', 'try-result', 'try-reasons',
		'url-error', 'allow-local-error', 'token-error', 'superuser-token-error', 'archive-owner-error',
		'state-connection', 'state-connection-text', 'state-archive', 'state-archive-text', 'state-searches', 'state-searches-text',
		'shares', 'shares-summary', 'shares-warnings', 'archive-owner-users', 'try-user-users',
	]
	const elements = new Map(ids.map((id) => [`paperless-unified-search-${id}`, new Element(id)]))
	const inputs = [...CHECKBOXES, ...TEXTS].map((id) => Object.assign(elements.get(`paperless-unified-search-${id}`), { type: CHECKBOXES.includes(id) ? 'checkbox' : 'text' }))
	elements.get('paperless-unified-search-form').children = inputs
	const root = new Element('settings')
	root.dataset = {
		saveUrl: SAVE_URL,
		resetUrl: SAVE_URL,
		clearDiagnosticsUrl: CLEAR_URL,
		tryUrl: TRY_URL,
		accountUrl: ACCOUNT_URL,
		stateUrl: STATE_URL,
		usersUrl: USERS_URL,
		groupsUrl: GROUPS_URL,
		syncUrl: sync?.url ?? '',
		syncAllowLocal: sync?.allowLocal ? 'true' : 'false',
		tokenConfigured: tokenConfigured ? 'true' : 'false',
	}
	// Both choices of the search account start on.
	elements.get('paperless-unified-search-view-new').checked = true
	elements.get('paperless-unified-search-view-existing').checked = true
	elements.set('paperless-unified-search-settings', root)
	// The template of the warning about the archives of Paperless Sync for each user, whose
	// content each copy names.
	const perUserArchivesText = new Element('per-user-archives-text', { tagName: 'TEMPLATE', copies: 0 })
	perUserArchivesText.content = {
		cloneNode(deep) {
			assert.equal(deep, true)
			perUserArchivesText.copies++
			return { copy: perUserArchivesText.copies, text: 'Paperless Sync puts the documents of each user into their own files. What you can do' }
		},
	}
	elements.set('paperless-unified-search-per-user-archives-text', perUserArchivesText)
	const field = elements.get('paperless-unified-search-url')
	field.value = url
	field.defaultValue = url
	// As the template renders it: off while nothing is stored.
	elements.get('paperless-unified-search-reset').disabled = !tokenConfigured && url === ''
	if (history) {
		elements.set('paperless-unified-search-clear-diagnostics', new Element('clear-diagnostics'))
	}
	elements.get('paperless-unified-search-diagnostics').children = ['table']
	elements.get('paperless-unified-search-try-reasons').children = ['writable', 'writable_mount', 'not_shared', 'not_owned', 'other_owner', 'no_file', 'not_tagged', 'not_given']
		.map((verdict) => new Element(verdict, { dataset: { verdict } }))
	return elements
}

function json(body, status = 200, headers = {}) {
	return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json; charset=utf-8', ...headers } })
}

function html(status, headers = {}, bytes = 14488) {
	return new Response(`<!DOCTYPE html><html><body>${'x'.repeat(bytes)}</body></html>`, {
		status,
		headers: { 'Content-Type': 'text/html; charset=UTF-8', ...headers },
	})
}

// The headers with which Nextcloud answers in maintenance mode (lib/base.php and
// ocs/v1.php), and with which it shows the page of a pending upgrade.
const MAINTENANCE = { 'X-Nextcloud-Maintenance-Mode': '1', 'Retry-After': '120' }
const UPGRADE = { 'Retry-After': '120' }

const CONFIG = {
	url: STORED,
	tokenConfigured: true,
	alwaysSearch: false,
	archiveOwner: '',
	syncAccount: 'sync',
	tokenUnreadable: false,
	archiveOwnerMissing: false,
	allowLocal: false,
	personalAlwaysSearch: true,
	newDocumentAlerts: false,
	documentTab: true,
	documentTabComplete: false,
	documentTabNotes: false,
	publicUrl: '',
	linkGroup: '',
}
const EMPTY = { ...CONFIG, url: '', tokenConfigured: false, syncAccount: '' }

// What the route of the state at a glance answers while all is well.
const WELL = {
	state: {
		connection: { level: 'ok', text: 'Paperless-ngx 3.6.3 answers.' },
		archive: { level: 'ok', text: 'Shared read-only: 1 user.' },
		searches: { level: 'ok', text: 'No search has failed.' },
	},
	shares: { summary: 'Shared read-only: 1 user.', warnings: [] },
}

// Loads the script into a page of `elements`. `answers` are what fetch answers in turn,
// a Response, or an error that it throws, but for the questions of the page of its own
// accord: `states` are the answers to the one for the state at a glance, WELL by default,
// and `users` those to the one for the accounts or the groups of a name; `t` stands for the translation of Nextcloud,
// `confirm` for the answer of the browser's dialog, `password` for OC.PasswordConfirmation.
function load(elements, { answers = [], states = [], users = [], t, confirm = true, password } = {}) {
	const requests = []
	const questions = []
	const timers = new Map()
	const statuses = []
	const tries = []
	const listeners = []
	const window = {
		OC: { requestToken: 'request-token', PasswordConfirmation: password },
		t,
		confirm(message) {
			window.confirmed = message
			return confirm
		},
		setTimeout(callback, milliseconds) {
			timers.set(timers.size + 1, { callback, milliseconds })
			return timers.size
		},
		clearTimeout(timer) {
			timers.delete(timer)
		},
		async fetch(target, options) {
			const own = target === STATE_URL ? states : target.startsWith(USERS_URL) || target.startsWith(GROUPS_URL) ? users : null
			if (own !== null) {
				questions.push(target)
				assert.equal(options.method, 'GET')
				const answer = await (own.shift() ?? json(WELL))
				if (answer instanceof Error) {
					throw answer
				}
				return answer
			}
			const status = elements.get('paperless-unified-search-status')
			// What the page shows while it waits for the answer.
			statuses.push({ text: status.textContent, kind: status.classList.toString() })
			const tryStatus = elements.get('paperless-unified-search-try-status')
			tries.push({
				text: tryStatus.textContent,
				kind: tryStatus.classList.toString(),
				busy: elements.get('paperless-unified-search-try-form').getAttribute('aria-busy'),
				button: elements.get('paperless-unified-search-try').disabled ? 'disabled' : 'enabled',
				result: elements.get('paperless-unified-search-try-result').children.length,
			})
			// A copy in the realm of the test, which compares it with its own objects.
			requests.push({ url: target, ...structuredClone(options), body: options.body === undefined ? undefined : JSON.parse(options.body) })
			const answer = answers.shift()
			if (answer instanceof Error) {
				throw answer
			}
			return answer
		},
	}
	const document = {
		getElementById: (id) => elements.get(id) ?? null,
		addEventListener: (type, listener) => listeners.push(listener),
		createElement: (tag) => new Element(tag, { tagName: tag.toUpperCase() }),
		body: new Element('body'),
	}
	document.activeElement = document.body
	for (const element of elements.values()) {
		element.document = document
	}
	script.runInContext(createContext({ window, document, URL }))
	for (const listener of listeners) {
		listener()
	}
	const get = (id) => elements.get(`paperless-unified-search-${id}`)
	// Runs the timers that are still set, as after a pause in typing.
	const pause = () => Promise.all([...timers.values()].map(({ callback }) => callback()))
	return { window, document, requests, questions, timers, pause, statuses, tries, get }
}

// Lets what the page asks of its own accord come back.
const settled = () => new Promise((resolve) => setImmediate(resolve))

function state(get) {
	return {
		status: get('status').textContent,
		kind: get('status').classList.toString(),
		disconnect: get('reset').disabled ? 'disabled' : 'enabled',
		save: get('save').disabled ? 'disabled' : 'enabled',
		busy: get('form').getAttribute('aria-busy'),
	}
}

test('a page without the settings is left alone', function() {
	const elements = new Map()
	const { requests } = load(elements)
	assert.deepEqual(requests, [])
})

test('the token field asks for the token unless the stored one goes to the same server', function() {
	const { get } = load(page({ url: STORED, tokenConfigured: true }))
	assert.equal(get('token').required, false)
	assert.equal(get('token').placeholder, 'Configured — leave blank to keep it')
	assert.equal(get('reset').disabled, false)

	for (const [typed, required] of [
		[`${STORED}/paperless/`, false],
		['HTTPS://Paperless.Example.com', false],
		['http://paperless.example.com', true],
		['https://paperless.example.com:8443', true],
		['not a URL', true],
	]) {
		get('url').value = typed
		get('url').listeners.get('input')[0]()
		assert.equal(get('token').required, required, typed)
		assert.equal(get('token').placeholder, required ? 'Required for a new server' : 'Configured — leave blank to keep it', typed)
	}
})

test('a fresh install asks for the token and keeps Disconnect off', function() {
	const { get } = load(page())
	assert.equal(get('token').required, true)
	assert.equal(get('token').placeholder, 'Required')
	assert.equal(get('reset').disabled, true)
})

test('saving sends the form, shows the progress, and then the settings as stored', async function() {
	const { get, requests, statuses } = load(page(), {
		answers: [json({ ...CONFIG, url: STORED, allowLocal: true, alwaysSearch: true, archiveOwner: 'archive', personalAlwaysSearch: false, newDocumentAlerts: true, documentTabComplete: true, documentTabNotes: true, publicUrl: 'https://dms.example.com', linkGroup: 'office' })],
	})
	get('url').value = ` ${STORED}/ `
	get('allow-local').checked = true
	get('token').value = 'secret-token'
	get('always-search').checked = true
	// The personal choice of the users, which the page shows as stored, on by default.
	get('users-always-search').checked = false
	// Whether users may ask for notifications, which the page shows as stored.
	get('new-document-alerts').checked = true
	get('archive-owner').value = 'Archive'
	// The tab in the sidebar of Files, and who gets its link to Paperless.
	get('document-tab').checked = true
	get('document-tab-complete').checked = true
	get('document-tab-notes').checked = true
	get('public-url').value = 'https://dms.example.com/'
	get('link-group').value = ' office '

	const event = await get('form').dispatch('submit')

	assert.equal(event.defaultPrevented, true)
	assert.deepEqual(requests, [{
		url: SAVE_URL,
		method: 'POST',
		credentials: 'same-origin',
		headers: { Accept: 'application/json', 'Content-Type': 'application/json', requesttoken: 'request-token' },
		body: { url: ` ${STORED}/ `, allowLocal: true, token: 'secret-token', alwaysSearch: true, personalAlwaysSearch: false, newDocumentAlerts: true, archiveOwner: 'Archive', documentTab: true, documentTabComplete: true, documentTabNotes: true, publicUrl: 'https://dms.example.com/', linkGroup: ' office ' },
	}])
	assert.deepEqual(statuses, [{ text: 'Testing the Paperless connection…', kind: PENDING }])
	assert.deepEqual(state(get), { status: 'Connection successful. Settings saved.', kind: SUCCESS, disconnect: 'enabled', save: 'enabled', busy: 'false' })
	// The URL as the server stored it, which the token now belongs to.
	assert.equal(get('url').value, STORED)
	assert.equal(get('url').defaultValue, STORED)
	assert.equal(get('token').value, '')
	assert.equal(get('token').required, false)
	assert.equal(get('allow-local').checked, true)
	assert.equal(get('always-search').checked, true)
	assert.equal(get('users-always-search').checked, false)
	assert.equal(get('new-document-alerts').checked, true)
	assert.equal(get('archive-owner').value, 'archive')
	assert.equal(get('token-unreadable').textContent, '')
	assert.equal(get('token-warnings').textContent, '')
	assert.equal(get('archive-owner-missing').textContent, '')
})

test('the form is busy while the server works', async function() {
	let release
	const answer = new Promise((resolve) => {
		release = resolve
	})
	const elements = page({ url: STORED, tokenConfigured: true })
	const { get } = load(elements, { answers: [answer] })

	const saving = get('form').dispatch('submit')
	await new Promise((resolve) => setImmediate(resolve))
	assert.deepEqual(state(get), { status: 'Testing the Paperless connection…', kind: PENDING, disconnect: 'disabled', save: 'disabled', busy: 'true' })

	release(json(CONFIG))
	await saving
	assert.deepEqual(state(get), { status: 'Connection successful. Settings saved.', kind: SUCCESS, disconnect: 'enabled', save: 'enabled', busy: 'false' })
})

// The page while the server works on what the button with this ID, or the form, sent it, and a
// function that lets the server answer.
async function waiting(button, answered) {
	let release
	const answer = new Promise((resolve) => {
		release = () => resolve(json(answered))
	})
	const { get } = load(page({ url: STORED, tokenConfigured: true }), { answers: [answer] })
	const working = button === 'form' ? get('form').dispatch('submit') : get(button).click()
	await settled()
	return { get, finish: () => release() ?? working }
}

test('what the administrator changes while the connection is tested stays, and the page says that it isn\'t saved', async function() {
	const { get, finish } = await waiting('form', { ...CONFIG, archiveOwner: 'archive', personalAlwaysSearch: false })
	get('url').value = 'https://dms.example.com'
	get('token').value = 'next-token'
	get('link-group').value = 'office'
	get('always-search').checked = true
	await finish()

	assert.deepEqual(state(get), { status: 'Connection successful. Settings saved. What you changed in the meantime is not saved yet.', kind: WARNING, disconnect: 'enabled', save: 'enabled', busy: 'false' })
	assert.deepEqual([get('url').value, get('token').value, get('link-group').value, get('always-search').checked], ['https://dms.example.com', 'next-token', 'office', true])
	// The stored URL is still the one of the answer, so the token of the other server is asked for.
	assert.equal(get('url').defaultValue, STORED)
	assert.equal(get('token').required, true)
	// The fields that nobody touched show what the server stored.
	assert.deepEqual([get('archive-owner').value, get('users-always-search').checked], ['archive', false])

	// The next save sends the changes, and then nothing is left to say.
	const again = load(page({ url: STORED, tokenConfigured: true }), { answers: [json(CONFIG), json({ ...CONFIG, linkGroup: 'office' })] })
	await again.get('form').dispatch('submit')
	again.get('link-group').value = 'office'
	await again.get('form').dispatch('submit')
	assert.equal(again.get('status').textContent, 'Connection successful. Settings saved.')
	assert.equal(again.requests[1].body.linkGroup, 'office')
})

test('what the administrator changes stays as well when the test fails, or while the search account is made or removed', async function() {
	const failed = await waiting('form', { ...CONFIG, connectionFailure: { message: 'Paperless did not answer in time.', code: 'timeout' } })
	failed.get('archive-owner').value = 'archive'
	await failed.finish()
	assert.equal(failed.get('archive-owner').value, 'archive')
	assert.deepEqual([failed.get('status').textContent, failed.get('status').classList.toString()], ['Paperless did not answer in time. What you changed in the meantime is not saved yet.', WARNING])

	const created = await waiting('create-account', { ...CONFIG, searchAccount: { username: 'nextcloud-search' } })
	created.get('superuser-token').value = 'another-token'
	await created.finish()
	assert.equal(created.get('superuser-token').value, 'another-token')
	assert.equal(created.get('status').textContent, 'Created the account nextcloud-search in Paperless and saved the settings with its token. What you changed in the meantime is not saved yet.')

	const disconnected = await waiting('reset', EMPTY)
	disconnected.get('url').value = 'https://dms.example.com'
	await disconnected.finish()
	assert.equal(disconnected.get('url').value, 'https://dms.example.com')
	assert.equal(disconnected.get('status').textContent, 'Paperless disconnected.')
	assert.equal(disconnected.get('reset').disabled, true)
})

test('a refused first save shows the reason and keeps Disconnect off', async function() {
	const message = 'Nextcloud could not find the host of this URL. Check its spelling.'
	const { get } = load(page(), { answers: [json({ message, code: 'unknown_host' }, 400)] })
	get('url').value = 'https://paperless.invalid'

	await get('form').dispatch('submit')

	assert.deepEqual(state(get), { status: message, kind: ERROR, disconnect: 'disabled', save: 'enabled', busy: 'false' })
	// What the administrator typed stays for the correction.
	assert.equal(get('url').value, 'https://paperless.invalid')
})

test('a refused save of a configured app keeps Disconnect on', async function() {
	const { get } = load(page({ url: STORED, tokenConfigured: true }), {
		answers: [json({ message: 'Paperless rejected the API token (HTTP 401).' }, 400)],
	})

	await get('form').dispatch('submit')

	assert.deepEqual(state(get), { status: 'Paperless rejected the API token (HTTP 401).', kind: ERROR, disconnect: 'enabled', save: 'enabled', busy: 'false' })
})

test('a save whose test of the connection fails shows the options as stored, and keeps the connection as typed', async function() {
	const message = 'Paperless did not answer in time. Check that it runs and is not overloaded, then try again. The other settings are saved; the URL, the API token and “Paperless runs in my local network” stay as they were until a test of the connection succeeds.'
	const { get } = load(page({ url: STORED, tokenConfigured: true }), {
		answers: [json({
			...CONFIG,
			url: STORED,
			alwaysSearch: false,
			archiveOwner: 'archive',
			personalAlwaysSearch: false,
			newDocumentAlerts: false,
			tokenWarnings: ['superuser'],
			connectionFailure: { message, code: 'timeout' },
		})],
	})
	get('url').value = 'https://paperless.example.net'
	get('allow-local').checked = true
	get('token').value = 'new-token'
	get('always-search').checked = false
	get('users-always-search').checked = false
	get('new-document-alerts').checked = false
	get('archive-owner').value = 'Archive'

	await get('form').dispatch('submit')

	assert.deepEqual(state(get), { status: message, kind: WARNING, disconnect: 'enabled', save: 'enabled', busy: 'false' })
	// The options as the server stored them.
	assert.equal(get('always-search').checked, false)
	assert.equal(get('users-always-search').checked, false)
	assert.equal(get('new-document-alerts').checked, false)
	assert.equal(get('archive-owner').value, 'archive')
	assert.equal(get('document-tab').checked, true)
	// The connection as the administrator typed it, for the correction, beside the one stored.
	assert.equal(get('url').value, 'https://paperless.example.net')
	assert.equal(get('url').defaultValue, STORED)
	assert.equal(get('allow-local').checked, true)
	assert.equal(get('token').value, 'new-token')
	assert.equal(get('token-warnings').textContent, '')
})

// What Nextcloud or a proxy answers instead of the app, and the sentence that the page
// shows for it in place of the answer.
for (const [name, answer, expected] of [
	['maintenance mode, as HTML', html(503, MAINTENANCE), 'Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.'],
	['maintenance mode, as JSON', json({ message: 'Service unavailable' }, 503, MAINTENANCE), 'Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.'],
	['a pending upgrade', html(503, UPGRADE), 'Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.'],
	['a proxy whose Nextcloud is down, or a broken configuration', html(503), 'The request failed (HTTP 503).'],
	['an app that is unavailable', json({ message: 'Paperless is unavailable.' }, 503), 'Paperless is unavailable.'],
	['an expired session', json({ message: 'Current user is not logged in' }, 401), 'Your session has expired. Reload the page and try again.'],
	['a failed check of the request token', json({ message: 'CSRF check failed' }, 412), 'Your session has expired. Reload the page and try again.'],
	['a proxy whose Nextcloud times out', html(504), 'The request failed (HTTP 504).'],
	['an error without a message', json({ message: ' ' }, 500), 'The request failed (HTTP 500).'],
	['an error with a message that is no text', json({ message: { text: 'no' } }, 500), 'The request failed (HTTP 500).'],
	['an error whose JSON is null', json(null, 500), 'The request failed (HTTP 500).'],
	['JSON that does not parse', new Response('{', { status: 500, headers: { 'Content-Type': 'application/json' } }), 'The request failed (HTTP 500).'],
	['an answer without a type', new Response(null, { status: 502 }), 'The request failed (HTTP 502).'],
	['the HTML page of a login in front of Nextcloud', html(200), 'Nextcloud gave an unexpected answer. Reload the page and try again.'],
	['a network failure', new TypeError('Failed to fetch'), 'Nextcloud could not be reached. Check your connection and try again.'],
]) {
	test(`saving shows one short sentence for ${name}`, async function() {
		const { get } = load(page(), { answers: [answer] })
		get('url').value = STORED

		await get('form').dispatch('submit')

		assert.deepEqual(state(get), { status: expected, kind: ERROR, disconnect: 'disabled', save: 'enabled', busy: 'false' })
	})
}

test('the messages go through the translation of Nextcloud, with their placeholders', async function() {
	const calls = []
	const t = (app, text, vars, count, options) => {
		calls.push(structuredClone({ app, text, vars, count, options }))
		return `[de] ${text.replace('{status}', vars?.status)}`
	}
	const { get } = load(page(), { answers: [html(500)], t })

	await get('form').dispatch('submit')

	assert.equal(get('status').textContent, '[de] The request failed (HTTP 500).')
	assert.deepEqual(calls.at(-1), {
		app: 'paperless_unified_search',
		text: 'The request failed (HTTP {status}).',
		vars: { status: 500 },
		count: undefined,
		options: { escape: false, sanitize: false },
	})
})

test('the settings show the warnings that the stored settings call for', async function() {
	const { get } = load(page(), {
		answers: [
			json({ ...CONFIG, tokenUnreadable: true, archiveOwnerMissing: true, archiveOwner: 'gone' }),
			json({ ...CONFIG, archiveOwnerMissing: true, archiveOwner: '' }),
		],
	})

	await get('form').dispatch('submit')
	assert.equal(get('token-unreadable').textContent, 'The stored API token can\'t be decrypted, for example because the secret in config.php changed. Enter it again.')
	assert.equal(get('archive-owner-missing').textContent, 'The archive account gone does not exist.')

	await get('form').dispatch('submit')
	assert.equal(get('token-unreadable').textContent, '')
	assert.equal(get('archive-owner-missing').textContent, 'The archive account sync does not exist.')
})

// Paperless Sync can give each user the documents of their user of Paperless as files of
// their own, which the search doesn't show (#338): a test of the connection that finds
// them shows the warning with its link below the archive account, and one that doesn't
// takes it away again.
test('the settings warn when Paperless Sync gives each user an archive of their own', async function() {
	const { get } = load(page(), {
		answers: [
			json({ ...CONFIG, perUserArchives: true }),
			json({ ...CONFIG, perUserArchives: false }),
			json(CONFIG),
		],
	})

	await get('form').dispatch('submit')
	assert.deepEqual(get('per-user-archives').children, [{ copy: 1, text: 'Paperless Sync puts the documents of each user into their own files. What you can do' }])

	await get('form').dispatch('submit')
	assert.deepEqual(get('per-user-archives').children, [])

	get('per-user-archives').children = ['as the template rendered it']
	await get('form').dispatch('submit')
	assert.deepEqual(get('per-user-archives').children, [])
})

test('the settings show the warnings about the account of the token, which keep nothing from being saved', async function() {
	const { get } = load(page(), {
		answers: [
			json({ ...CONFIG, tokenWarnings: ['superuser'] }),
			// A value that a newer server names, which this page doesn't know, shows nothing.
			json({ ...CONFIG, tokenWarnings: ['staff', 'changes_documents', 'retired', 'hides_correspondents', 'hides_document_types', 'hides_tags', 'hides_names_of_others', 'hides_users', 'hides_notes', 'hides_custom_fields'] }),
			json({ ...CONFIG, tokenWarnings: ['hides_tags_of_users'] }),
			json({ ...CONFIG, tokenWarnings: [] }),
		],
	})

	await get('form').dispatch('submit')
	assert.equal(get('token-warnings').textContent, 'The API token belongs to a Superuser of Paperless: whoever gets hold of it can change and delete every document. Use the token of an account that may only view documents.')
	assert.equal(get('status').textContent, 'Connection successful. Settings saved.')

	await get('form').dispatch('submit')
	assert.equal(get('token-warnings').textContent, 'The API token belongs to an Admin of Paperless, who may also read its logs: whoever gets hold of the token can too. Use the token of an account that is neither Admin nor Superuser. The account of the API token may add, change or delete documents in Paperless: whoever gets hold of the token can too. Use the token of an account that may only view documents. The account of the API token may not view correspondents in Paperless, so results show without them. Give the account the permission View for Correspondents. The account of the API token may not view document types in Paperless, so results show without them. Give the account the permission View for Document Types. The account of the API token may not view tags in Paperless, so results show without them. Give the account the permission View for Tags. The account of the API token may not view some correspondents, document types or tags in Paperless, which another user owns, so results show without them. Select them in their lists in Paperless and add the account under Permissions, View. The account of the API token may not view users in Paperless, so the search shows only the files of the archive account, not the documents that Paperless Sync puts into the files of each user. Give the account the permission View for Users. The account of the API token may not view notes in Paperless, so from Paperless-ngx 3.6.2 on, a result that only its note matched shows without the words of the note. Give the account the permission View for Notes. The account of the API token may not view custom fields in Paperless, so the tab in the sidebar of Files shows documents without them. Give the account the permission View for Custom Fields.')

	await get('form').dispatch('submit')
	assert.equal(get('token-warnings').textContent, 'The account of the API token may not view tags in Paperless, so the users whom Paperless Sync lets see only the documents with some tags find no document at all, and results show without their tags. Give the account the permission View for Tags.')

	await get('form').dispatch('submit')
	assert.equal(get('token-warnings').textContent, '')
})

test('the settings know every warning about the account of the token that the server names', function() {
	// The values of lib/Model/TokenWarning.php and the keys of TOKEN_WARNINGS: a value that
	// the page doesn't know shows nothing, so a new one needs its text here as well.
	const php = readFileSync(new URL('../../lib/Model/TokenWarning.php', import.meta.url), 'utf8')
	const server = [...php.matchAll(/^\tcase \w+ = '(\w+)';$/gm)].map((match) => match[1]).sort()
	const settings = readFileSync(url, 'utf8').match(/const TOKEN_WARNINGS = \{\r?\n([\s\S]*?)\r?\n\t\}/)[1]

	assert.notDeepEqual(server, [])
	assert.deepEqual([...settings.matchAll(/^\t\t(\w+): /gm)].map((match) => match[1]).sort(), server)
})

test('a placeholder without its value stays as it is', async function() {
	const { get } = load(page(), { answers: [json({ ...CONFIG, archiveOwnerMissing: true, archiveOwner: '', syncAccount: undefined })] })

	await get('form').dispatch('submit')

	assert.equal(get('archive-owner-missing').textContent, 'The archive account {account} does not exist.')
})

test('saving asks for the password first when Nextcloud wants it confirmed', async function() {
	const asked = []
	const password = {
		requiresPasswordConfirmation: () => true,
		requirePasswordConfirmation(confirmed, options, cancelled) {
			asked.push(structuredClone(options))
			confirmed()
		},
	}
	const { get, requests } = load(page(), { answers: [json(CONFIG)], password })

	await get('form').dispatch('submit')

	assert.deepEqual(asked, [{}])
	assert.equal(requests.length, 1)
	assert.equal(get('status').textContent, 'Connection successful. Settings saved.')
})

test('saving stops when the password is not confirmed', async function() {
	const password = {
		requiresPasswordConfirmation: () => true,
		requirePasswordConfirmation(confirmed, options, cancelled) {
			cancelled()
		},
	}
	const { get, requests } = load(page(), { password })

	await get('form').dispatch('submit')

	assert.deepEqual(requests, [])
	assert.deepEqual(state(get), { status: 'Confirm your password to change the settings.', kind: ERROR, disconnect: 'disabled', save: 'enabled', busy: 'false' })
})

test('saving goes on without asking when the password was confirmed lately', async function() {
	const password = {
		requiresPasswordConfirmation: () => false,
		requirePasswordConfirmation() {
			throw new Error('not asked')
		},
	}
	const { get } = load(page(), { answers: [json(CONFIG)], password })

	await get('form').dispatch('submit')

	assert.equal(get('status').textContent, 'Connection successful. Settings saved.')
})

test('an error without a message gets a general one', async function() {
	const password = {
		requiresPasswordConfirmation: () => true,
		requirePasswordConfirmation() {
			// A dialog of Nextcloud that fails in its own way.
			throw 'broken'
		},
	}
	const { get } = load(page(), { password })

	await get('form').dispatch('submit')

	assert.deepEqual(state(get), { status: 'The request failed.', kind: ERROR, disconnect: 'disabled', save: 'enabled', busy: 'false' })
})

test('Disconnect does nothing when the administrator declines', async function() {
	const { get, requests, window } = load(page({ url: STORED, tokenConfigured: true }), { confirm: false })

	await get('reset').dispatch('click')

	assert.equal(window.confirmed, 'Disconnect Paperless and delete the stored API token?')
	assert.deepEqual(requests, [])
	assert.equal(get('url').value, STORED)
	assert.deepEqual(state(get), { status: '', kind: '', disconnect: 'enabled', save: 'enabled', busy: null })
})

test('Disconnect forgets the settings and the history of the problems', async function() {
	const { get, requests, statuses } = load(page({ url: STORED, tokenConfigured: true }), { answers: [json(EMPTY)] })
	get('users-always-search').checked = false

	await get('reset').dispatch('click')

	assert.deepEqual(requests.map(({ url, method, body }) => ({ url, method, body })), [{ url: SAVE_URL, method: 'DELETE', body: undefined }])
	assert.deepEqual(statuses, [{ text: 'Disconnecting Paperless…', kind: PENDING }])
	assert.deepEqual(state(get), { status: 'Paperless disconnected.', kind: SUCCESS, disconnect: 'disabled', save: 'enabled', busy: 'false' })
	assert.equal(get('url').value, '')
	assert.equal(get('token').placeholder, 'Required')
	// Users may choose again, as on a fresh install.
	assert.equal(get('users-always-search').checked, true)
	assert.equal(get('new-document-alerts').checked, false)
	assert.equal(get('diagnostics').children.length, 1)
	assert.equal(get('diagnostics').children[0].tagName, 'P')
	assert.equal(get('diagnostics').children[0].textContent, 'No problem recorded.')
})

test('a failed Disconnect keeps the settings and Disconnect', async function() {
	const { get } = load(page({ url: STORED, tokenConfigured: true }), { answers: [html(503, MAINTENANCE)] })

	await get('reset').dispatch('click')

	assert.deepEqual(state(get), {
		status: 'Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.',
		kind: ERROR,
		disconnect: 'enabled',
		save: 'enabled',
		busy: 'false',
	})
	assert.equal(get('url').value, STORED)
	assert.deepEqual(get('diagnostics').children, ['table'])
})

test('Clear history forgets the problems', async function() {
	const { get, requests } = load(page({ url: STORED, tokenConfigured: true }), { answers: [json([])] })

	await get('clear-diagnostics').dispatch('click')

	assert.deepEqual(requests.map(({ url, method }) => ({ url, method })), [{ url: CLEAR_URL, method: 'DELETE' }])
	assert.equal(get('clear-diagnostics').disabled, true)
	assert.equal(get('diagnostics').children[0].textContent, 'No problem recorded.')
	assert.deepEqual(state(get), { status: 'History cleared.', kind: SUCCESS, disconnect: 'enabled', save: 'enabled', busy: null })
})

test('a failed Clear history keeps the history and its button', async function() {
	const { get } = load(page({ url: STORED, tokenConfigured: true }), { answers: [new TypeError('NetworkError when attempting to fetch resource.')] })

	await get('clear-diagnostics').dispatch('click')

	assert.equal(get('clear-diagnostics').disabled, false)
	assert.deepEqual(get('diagnostics').children, ['table'])
	assert.equal(get('status').textContent, 'Nextcloud could not be reached. Check your connection and try again.')
	assert.equal(get('status').classList.toString(), ERROR)
	// The message is above the history, maybe out of the window.
	assert.deepEqual(get('status').scrolled, { block: 'nearest' })
})

test('a page without problems has no button of the history', function() {
	const { get } = load(page({ history: false }))
	assert.equal(get('clear-diagnostics'), undefined)
})

// What Try a search answers for jamie and "invoice", as SettingsController::trySearch
// sends it: the IDs, the titles and the verdicts of the documents, nothing more.
const TRIED = {
	user: 'jamie',
	archiveAccount: 'archive',
	count: 12,
	documents: [
		{ id: 412, title: 'Electricity invoice', verdict: 'shown' },
		{ id: 377, title: 'Receipt', verdict: 'writable' },
		{ id: 389, title: 'Home insurance', verdict: 'not_shared' },
		{ id: 371, title: '<b>Internet</b> invoice', verdict: 'not_owned' },
		{ id: 365, title: 'Payslip', verdict: 'other_owner' },
		{ id: 360, title: 'Letter', verdict: 'no_file' },
		{ id: 355, title: 'Tax return', verdict: 'not_tagged' },
		{ id: 348, title: 'Salary', verdict: 'not_given' },
		{ id: 7, title: 'Old', verdict: 'hidden' },
		{ id: 378, title: 'Copy', verdict: 'writable_mount' },
	],
	fileError: false,
}

// The rows of the table of a try: the texts of the headings, then of each row's cells,
// with the column that each cell names on a phone.
function rowsOf(table) {
	const [caption, head, body] = table.children
	return {
		caption: caption.textContent,
		roles: [table, head, body].map((part) => part.getAttribute('role')),
		headings: head.children[0].children.map((cell) => [cell.textContent, cell.getAttribute('scope'), cell.getAttribute('role')]),
		rows: body.children.map((row) => row.children.map((cell) => `${cell.dataset.label}: ${cell.textContent}`)),
	}
}

test('Try a search sends the term and the user, and shows why each document shows or not', async function() {
	const { get, requests, tries, statuses } = load(page({ url: STORED, tokenConfigured: true }), { answers: [json(TRIED)] })
	get('try-term').value = ' invoice '
	get('try-user').value = ' jamie '
	get('try-result').children = ['an earlier result']

	const event = await get('try-form').dispatch('submit')

	assert.equal(event.defaultPrevented, true)
	assert.deepEqual(requests, [{
		url: TRY_URL,
		method: 'POST',
		credentials: 'same-origin',
		headers: { Accept: 'application/json', 'Content-Type': 'application/json', requesttoken: 'request-token' },
		body: { term: ' invoice ', user: ' jamie ' },
	}])
	// While the server works, the form is busy and the earlier result gone.
	assert.deepEqual(tries, [{ text: 'Searching Paperless as jamie…', kind: PENDING, busy: 'true', button: 'disabled', result: 0 }])
	assert.equal(get('try-status').textContent, 'Shown to jamie: 1 of the first 10. Found by Paperless: 12.')
	assert.equal(get('try-status').classList.toString(), SUCCESS)
	assert.equal(get('try-form').getAttribute('aria-busy'), 'false')
	assert.equal(get('try').disabled, false)
	// The message of the settings above stays as it was.
	assert.deepEqual(statuses, [{ text: '', kind: '' }])
	assert.equal(get('status').textContent, '')

	const [table] = get('try-result').children
	assert.equal(table.tagName, 'TABLE')
	assert.equal(table.classList.toString(), 'paperless-unified-search-documents')
	assert.deepEqual(rowsOf(table), {
		caption: 'The documents that Paperless ranks first',
		roles: ['table', 'rowgroup', 'rowgroup'],
		headings: [['ID', 'col', 'columnheader'], ['Title', 'col', 'columnheader'], ['Shown or why not', 'col', 'columnheader']],
		rows: [
			['ID: 412', 'Title: Electricity invoice', 'Shown or why not: Shown'],
			['ID: 377', 'Title: Receipt', 'Shown or why not: Shared with write permission'],
			['ID: 389', 'Title: Home insurance', 'Shown or why not: Not shared with jamie'],
			// A title is text, never markup.
			['ID: 371', 'Title: <b>Internet</b> invoice', 'Shown or why not: Not a file of the archive account'],
			// Paperless Sync gives each owner an archive, and the file is of another user.
			['ID: 365', 'Title: Payslip', 'Shown or why not: Owned in Paperless by another user'],
			['ID: 360', 'Title: Letter', 'Shown or why not: No file with [P360]'],
			// Paperless Sync lets jamie see only the documents with some tags (decision 0015).
			['ID: 355', 'Title: Tax return', 'Shown or why not: Not among the tags that jamie may see'],
			// And with a saved view the documents that it has put into the files (decision 0646).
			['ID: 348', 'Title: Salary', 'Shown or why not: Paperless Sync gave jamie no copy'],
			['ID: 7', 'Title: Old', 'Shown or why not: Hidden'],
			// The file lies in a Team folder that the administrator trusts, where jamie may write.
			['ID: 378', 'Title: Copy', 'Shown or why not: Writable in a trusted folder'],
		],
	})
})

test('Try a search has a column of the tags when a document has any, as text', async () => {
	const { get } = load(page(), {
		answers: [json({
			...TRIED,
			count: 3,
			documents: [
				{ id: 412, title: 'Invoice', tags: ['unpaid', '<b>tax</b> 2026', 'warranty'], verdict: 'shown' },
				{ id: 389, title: 'Invoice', tags: [], verdict: 'not_shared' },
				{ id: 377, title: 'Receipt', verdict: 'no_file' },
			],
		})],
	})

	await get('try-form').dispatch('submit')

	const { headings, rows } = rowsOf(get('try-result').children[0])
	assert.deepEqual(headings.map(([text]) => text), ['ID', 'Title', 'Tags', 'Shown or why not'])
	assert.deepEqual(rows, [
		['ID: 412', 'Title: Invoice', 'Tags: unpaid, <b>tax</b> 2026, warranty', 'Shown or why not: Shown'],
		['ID: 389', 'Title: Invoice', 'Tags: ', 'Shown or why not: Not shared with jamie'],
		['ID: 377', 'Title: Receipt', 'Tags: ', 'Shown or why not: No file with [P377]'],
	])
})

test('Try a search says when Paperless finds nothing', async function() {
	const { get } = load(page(), { answers: [json({ ...TRIED, count: 0, documents: [] })] })

	await get('try-form').dispatch('submit')

	assert.equal(get('try-status').textContent, 'Paperless found no document for this term.')
	assert.equal(get('try-status').classList.toString(), SUCCESS)
	assert.deepEqual(get('try-result').children, [])
})

// The search answers a term such as like:389 only to a user who finds document 389 as well
// (#403): the status names that document with the verdict on it, and no table lists the
// similar ones; what else may explain the verdict stays.
test('Try a search says why the documents similar to a hidden one don\'t show', async function() {
	const { get } = load(page(), { answers: [json({ ...TRIED, count: 0, documents: [], fileError: true, hiddenSource: { id: 389, verdict: 'not_shared' } })] })
	get('try-term').value = 'like:389'
	get('try-user').value = 'jamie'

	await get('try-form').dispatch('submit')

	assert.equal(get('try-status').textContent, 'Shown to jamie: nothing. The documents similar to one show only to a user who finds that document as well. Document 389: Not shared with jamie.')
	assert.equal(get('try-status').classList.toString(), SUCCESS)
	assert.deepEqual(get('try-result').children.map(function(part) { return part.textContent }), ['Nextcloud failed to read a file, so a document without a file below may have one.'])
})

test('Try a search warns when Nextcloud failed to read a file', async function() {
	const { get } = load(page(), { answers: [json({ ...TRIED, documents: TRIED.documents.slice(0, 1), fileError: true })] })

	await get('try-form').dispatch('submit')

	const [warning, table] = get('try-result').children
	assert.equal(warning.tagName, 'P')
	assert.equal(warning.classList.toString(), 'paperless-unified-search-warning')
	assert.equal(warning.textContent, 'Nextcloud failed to read a file, so a document without a file below may have one.')
	assert.deepEqual(rowsOf(table).rows, [['ID: 412', 'Title: Electricity invoice', 'Shown or why not: Shown']])
	assert.equal(get('try-status').textContent, 'Shown to jamie: 1 of the first 1. Found by Paperless: 12.')
})

// A document of a user's own archive of Paperless Sync is no file of the archive account,
// which the warning above the table explains (#338), after the warning about a file that
// Nextcloud failed to read.
test('Try a search warns when Paperless Sync gives each user an archive of their own', async function() {
	const { get } = load(page(), {
		answers: [
			json({ ...TRIED, documents: TRIED.documents.slice(3, 4), fileError: true, perUserArchives: true }),
			json({ ...TRIED, documents: TRIED.documents.slice(3, 4), perUserArchives: true }),
		],
	})

	await get('try-form').dispatch('submit')

	const [fileWarning, warning, table] = get('try-result').children
	assert.equal(fileWarning.textContent, 'Nextcloud failed to read a file, so a document without a file below may have one.')
	assert.equal(warning.tagName, 'P')
	assert.equal(warning.classList.toString(), 'paperless-unified-search-warning')
	assert.deepEqual(warning.children, [{ copy: 1, text: 'Paperless Sync puts the documents of each user into their own files. What you can do' }])
	assert.deepEqual(rowsOf(table).rows, [['ID: 371', 'Title: <b>Internet</b> invoice', 'Shown or why not: Not a file of the archive account']])

	await get('try-form').dispatch('submit')

	const [again, againTable] = get('try-result').children
	assert.deepEqual(again.children, [{ copy: 2, text: 'Paperless Sync puts the documents of each user into their own files. What you can do' }])
	assert.equal(rowsOf(againTable).rows.length, 1)
})

test('a refused try shows the reason and no result', async function() {
	const { get } = load(page(), { answers: [json({ message: 'There is no account nobody.', code: 'unknown_user' }, 400)] })
	get('try-user').value = 'nobody'

	await get('try-form').dispatch('submit')

	assert.equal(get('try-status').textContent, 'There is no account nobody.')
	assert.equal(get('try-status').classList.toString(), ERROR)
	assert.deepEqual(get('try-result').children, [])
	assert.equal(get('try-form').getAttribute('aria-busy'), 'false')
	assert.equal(get('try').disabled, false)
})

test('a try that gets no list of documents says that the answer was unexpected', async function() {
	const { get } = load(page(), { answers: [json({ user: 'jamie' })] })

	await get('try-form').dispatch('submit')

	assert.equal(get('try-status').textContent, 'Nextcloud gave an unexpected answer. Reload the page and try again.')
	assert.equal(get('try-status').classList.toString(), ERROR)
	assert.deepEqual(get('try-result').children, [])
})

test('the verdicts of a try go through the translation of Nextcloud', async function() {
	const t = (app, text, vars) => `DE:${text.replace(/{(\w+)}/g, (placeholder, name) => vars?.[name] ?? placeholder)}`
	const { get } = load(page(), { answers: [json(TRIED)], t })

	await get('try-form').dispatch('submit')

	assert.equal(get('try-status').textContent, 'DE:Shown to jamie: 1 of the first 10. Found by Paperless: 12.')
	assert.deepEqual(rowsOf(get('try-result').children[0]).rows[2], ['DE:ID: 389', 'DE:Title: Home insurance', 'DE:Shown or why not: DE:Not shared with jamie'])
})

test('an empty form starts with the Paperless of Paperless Sync, which it doesn\'t store', function() {
	const { get } = load(page({ sync: { url: 'http://paperless:8000', allowLocal: true } }))

	assert.equal(get('url').value, 'http://paperless:8000')
	assert.equal(get('url').defaultValue, '')
	assert.equal(get('allow-local').checked, true)
	assert.equal(get('token').required, true)
	assert.equal(get('reset').disabled, true)
})

test('stored settings keep their URL, whatever Paperless Sync names', function() {
	const { get } = load(page({ url: STORED, tokenConfigured: true, sync: { url: 'http://paperless:8000', allowLocal: true } }))

	assert.equal(get('url').value, STORED)
	assert.equal(get('allow-local').checked, false)
})

test('creating the search account sends the form with the token of the superuser, then shows the settings as stored', async function() {
	const { get, requests, statuses } = load(page(), {
		answers: [json({ ...CONFIG, url: 'http://paperless:8000', allowLocal: true, archiveOwner: 'archive', tokenWarnings: [], searchAccount: { username: 'nextcloud-search', workflow: true, documents: 3, names: 2 } })],
	})
	get('url').value = 'http://paperless:8000/'
	get('allow-local').checked = true
	get('token').value = 'left-over'
	get('archive-owner').value = 'Archive'
	// The server gives the account the permission that the custom fields in the tab need.
	get('document-tab-complete').checked = true
	get('superuser-token').value = 'superuser-token'
	get('view-existing').checked = false

	await get('create-account').dispatch('click')

	assert.deepEqual(requests, [{
		url: ACCOUNT_URL,
		method: 'POST',
		credentials: 'same-origin',
		headers: { Accept: 'application/json', 'Content-Type': 'application/json', requesttoken: 'request-token' },
		body: {
			url: 'http://paperless:8000/',
			allowLocal: true,
			alwaysSearch: false,
			personalAlwaysSearch: false,
			newDocumentAlerts: false,
			archiveOwner: 'Archive',
			documentTab: false,
			documentTabComplete: true,
			documentTabNotes: false,
			publicUrl: '',
			linkGroup: '',
			superuserToken: 'superuser-token',
			viewNew: true,
			viewExisting: false,
		},
	}])
	assert.deepEqual(statuses, [{ text: 'Creating the search account in Paperless…', kind: PENDING }])
	assert.deepEqual(state(get), {
		status: 'Created the account nextcloud-search in Paperless and saved the settings with its token.',
		kind: SUCCESS,
		disconnect: 'enabled',
		save: 'enabled',
		busy: 'false',
	})
	assert.equal(get('create-account').disabled, false)
	// The field forgets the token of the superuser, and the token of the account is stored.
	assert.equal(get('superuser-token').value, '')
	assert.equal(get('token').value, '')
	assert.equal(get('token').required, false)
	assert.equal(get('url').defaultValue, 'http://paperless:8000')
	assert.equal(get('archive-owner').value, 'archive')
})

test('no button works while the search account is being created', async function() {
	let release
	const answer = new Promise((resolve) => {
		release = resolve
	})
	const { get } = load(page(), { answers: [answer] })

	const created = get('create-account').dispatch('click')
	await new Promise((resolve) => setImmediate(resolve))
	assert.deepEqual(state(get), { status: 'Creating the search account in Paperless…', kind: PENDING, disconnect: 'disabled', save: 'disabled', busy: 'true' })
	assert.equal(get('create-account').disabled, true)
	release(json({ message: 'Paperless did not finish setting up the search account, and the user nextcloud-search remains in it. Delete the user in Paperless, then try again.', code: 'search_account_left' }, 400))
	await created

	assert.deepEqual(state(get), {
		status: 'Paperless did not finish setting up the search account, and the user nextcloud-search remains in it. Delete the user in Paperless, then try again.',
		kind: ERROR,
		disconnect: 'disabled',
		save: 'enabled',
		busy: 'false',
	})
	assert.equal(get('create-account').disabled, false)
})

test('Enter in the field of the token of a superuser creates the search account instead of submitting the form', async function() {
	const { get, requests } = load(page(), {
		answers: [json({ ...CONFIG, url: 'http://paperless:8000', tokenWarnings: [], searchAccount: { username: 'nextcloud-search', workflow: true, documents: 0, names: 0 } })],
	})
	get('url').value = 'http://paperless:8000'
	get('superuser-token').value = 'superuser-token'

	// Other keys, and Enter while an input method composes a character, type as usual.
	assert.equal((await get('superuser-token').dispatch('keydown', { key: 'a' })).defaultPrevented, false)
	assert.equal((await get('superuser-token').dispatch('keydown', { key: 'Enter', isComposing: true })).defaultPrevented, false)
	assert.deepEqual(requests, [])

	const event = await get('superuser-token').dispatch('keydown', { key: 'Enter', isComposing: false })
	await new Promise((resolve) => setImmediate(resolve))

	assert.equal(event.defaultPrevented, true)
	assert.deepEqual(requests.map((request) => [request.url, request.body.superuserToken]), [[ACCOUNT_URL, 'superuser-token']])
	assert.equal(get('status').textContent, 'Created the account nextcloud-search in Paperless and saved the settings with its token.')
})

test('a refused search account keeps the token of the superuser for a correction', async function() {
	const { get } = load(page(), { answers: [json({ message: 'This API token belongs to no superuser of Paperless.', code: 'not_superuser' }, 400)] })
	get('superuser-token').value = 'not-a-superuser'

	await get('create-account').dispatch('click')

	assert.equal(get('status').textContent, 'This API token belongs to no superuser of Paperless.')
	assert.equal(get('status').classList.contains(ERROR), true)
	assert.equal(get('superuser-token').value, 'not-a-superuser')
})

test('an answer without the search account is unexpected, and shows nothing as stored', async function() {
	const { get } = load(page(), { answers: [json({ ...CONFIG, url: 'http://paperless:8000' })] })
	get('url').value = 'http://paperless:8000'

	await get('create-account').dispatch('click')

	assert.equal(get('status').textContent, 'Nextcloud gave an unexpected answer. Reload the page and try again.')
	assert.equal(get('url').defaultValue, '')
})

// The state at a glance: each part with its level as a class and its text.
function stateOf(get) {
	return ['connection', 'archive', 'searches'].map((name) => `${get('state-' + name).hidden ? 'hidden' : get('state-' + name).classList.toString().replaceAll('paperless-unified-search-state__part--', '')}: ${get('state-' + name + '-text').textContent}`)
}

test('a page of a connected app asks how the search stands once it has loaded', async function() {
	const { get, questions } = load(page({ url: STORED, tokenConfigured: true }), {
		states: [json({ ...WELL, shares: { summary: 'Shared: 1 user.', warnings: ['/Paperless is shared with write permission.'] } })],
	})
	assert.equal(get('state-connection-text').textContent, 'Asking Paperless whether it answers…')
	assert.equal(get('state-connection').classList.toString(), 'paperless-unified-search-state__part--pending')

	await settled()

	assert.deepEqual(questions, [STATE_URL])
	assert.deepEqual(stateOf(get), ['ok: Paperless-ngx 3.6.3 answers.', 'ok: Shared read-only: 1 user.', 'ok: No search has failed.'])
	assert.equal(get('shares').hidden, false)
	assert.equal(get('shares-summary').textContent, 'Shared: 1 user.')
	assert.deepEqual(get('shares-warnings').children.map((warning) => [warning.tagName, warning.classList.toString(), warning.textContent]), [['LI', 'paperless-unified-search-warning', '/Paperless is shared with write permission.']])
})

test('a page before the set-up asks nothing by itself', async function() {
	const { questions } = load(page())
	await settled()
	assert.deepEqual(questions, [])
})

test('a state that Nextcloud does not tell says so, and leaves the other parts as they were', async function() {
	const { get } = load(page({ url: STORED, tokenConfigured: true }), { states: [json({ message: 'no' }, 401)] })
	get('state-archive-text').textContent = 'As the page loaded.'

	await settled()

	assert.deepEqual(stateOf(get), ['warning: Your session has expired. Reload the page and try again.', ': As the page loaded.', ': '])
})

test('the state follows each change of the settings, and only its last answer counts', async function() {
	let release
	const slow = new Promise((resolve) => {
		release = resolve
	})
	const empty = { state: { connection: { level: 'todo', text: 'Not connected yet.' }, archive: { level: 'todo', text: 'No archive account yet.' }, searches: null }, shares: null }
	const { get, questions } = load(page({ url: STORED, tokenConfigured: true }), { answers: [json(EMPTY), json([])], states: [slow, json(empty), json(WELL)] })

	await get('reset').click()
	await settled()
	assert.deepEqual(stateOf(get), ['todo: Not connected yet.', 'todo: No archive account yet.', 'hidden: '])
	assert.equal(get('shares').hidden, true)
	assert.equal(get('shares-summary').textContent, '')

	// The answer to the question before Disconnect comes last, and changes nothing.
	release(json(WELL))
	await settled()
	assert.deepEqual(stateOf(get), ['todo: Not connected yet.', 'todo: No archive account yet.', 'hidden: '])

	await get('clear-diagnostics').click()
	await settled()
	assert.deepEqual(stateOf(get), ['ok: Paperless-ngx 3.6.3 answers.', 'ok: Shared read-only: 1 user.', 'ok: No search has failed.'])
	assert.equal(questions.length, 3)
})

// What the page marks: the fields with aria-invalid, each with the message below it.
function marked(get) {
	return Object.fromEntries(['url', 'allow-local', 'token', 'superuser-token', 'archive-owner', 'public-url', 'link-group']
		.filter((name) => get(name).getAttribute('aria-invalid') === 'true')
		.map((name) => [name, get(name + '-error').textContent]))
}

for (const [code, name] of [
	['unknown_host', 'url'],
	['tls', 'url'],
	['unauthorized', 'token'],
	['unknown_archive_account', 'archive-owner'],
	['invalid_public_url', 'public-url'],
	['unknown_link_group', 'link-group'],
	['timeout', undefined],
]) {
	test(`a refusal for ${code} marks ${name ?? 'no field'} and leads there`, async function() {
		const { get, document } = load(page(), { answers: [json({ message: 'What is wrong.', code }, 400), json(CONFIG)] })
		document.activeElement = get('save')

		await get('form').dispatch('submit')

		assert.deepEqual(marked(get), name === undefined ? {} : { [name]: 'What is wrong.' })
		assert.equal(document.activeElement, get(name ?? 'save'))

		// The next test begins without the marks.
		await get('form').dispatch('submit')
		assert.deepEqual(marked(get), {})
		assert.equal(get('url-error').textContent, '')
	})
}

test('the marked field stays where it is when the administrator has gone on', async function() {
	const { get, document } = load(page(), { answers: [json({ message: 'Wrong.', code: 'unauthorized' }, 400)] })
	document.activeElement = get('try-term')

	await get('form').dispatch('submit')

	assert.deepEqual(marked(get), { token: 'Wrong.' })
	assert.equal(document.activeElement, get('try-term'))
})

test('a save that keeps the stored connection marks the field as well', async function() {
	const { get } = load(page({ url: STORED, tokenConfigured: true }), { answers: [json({ ...CONFIG, connectionFailure: { message: 'No such host.', code: 'unknown_host' } })] })

	await get('form').dispatch('submit')

	assert.deepEqual(marked(get), { url: 'No such host.' })
})

test('one click allows the local network and tests again', async function() {
	const refusal = () => json({ message: 'Select “Paperless runs in my local network”.', code: 'local_address' }, 400)
	const { get, requests } = load(page(), { answers: [refusal(), json(CONFIG), refusal(), json({ message: 'Wrong.', code: 'unauthorized' }, 400), refusal()] })

	await get('form').dispatch('submit')
	const [allow] = get('allow-local-error').children
	assert.deepEqual([allow.tagName, allow.type, allow.textContent], ['BUTTON', 'button', 'Allow it and test again'])
	await allow.click()
	assert.deepEqual(requests.map((request) => [request.url, request.body.allowLocal]), [[SAVE_URL, false], [SAVE_URL, true]])
	assert.equal(get('status').textContent, 'Connection successful. Settings saved.')

	// The same while the search account is created, whose token the refusal then means.
	get('allow-local').checked = false
	get('allow-local-error').children = []
	await get('create-account').click()
	await get('allow-local-error').children[0].click()
	assert.deepEqual(requests.slice(2).map((request) => [request.url, request.body.allowLocal]), [[ACCOUNT_URL, false], [ACCOUNT_URL, true]])
	assert.deepEqual(marked(get), { 'superuser-token': 'Wrong.' })

	// With the switch on already, there is nothing to allow.
	get('allow-local-error').children = []
	await get('form').dispatch('submit')
	assert.deepEqual(get('allow-local-error').children, [])
})

// The codes of the fields are those that the server names (lib/Exception).
test('every code that marks a field is one of the server', function() {
	const known = ['RequestFailure', 'SettingProblem'].flatMap((name) => [...readFileSync(new URL(`../../lib/Exception/${name}.php`, import.meta.url), 'utf8').matchAll(/case \w+ = '(\w+)';/g)].map(([, code]) => code))
	const fields = readFileSync(url, 'utf8').match(/const FIELDS = \{([^}]*)\}/)[1]
	const codes = [...fields.matchAll(/'([a-z_]+)'(?=[,\]])/g)].map(([, code]) => code)
	assert.ok(codes.length > 15)
	assert.deepEqual(codes.filter((code) => !known.includes(code)), [])
})

test('the fields of an account suggest those with the name', async function() {
	const { get, questions, timers, pause } = load(page(), { users: [json({ users: [{ id: 'paperless', name: 'Paperless archive' }, { id: 'pia', name: 'pia' }] })] })
	get('archive-owner').value = ' p a&b '
	get('archive-owner').listeners.get('input')[0]()
	get('archive-owner').listeners.get('input')[0]()
	// Only the last key of a word asks, after a pause.
	assert.deepEqual([...timers.values()].map(({ milliseconds }) => milliseconds), [250])

	await pause()

	assert.deepEqual(questions, [`${USERS_URL}?search=p%20a%26b`])
	assert.deepEqual(get('archive-owner-users').children.map((option) => [option.tagName, option.value, option.label]), [['OPTION', 'paperless', 'Paperless archive'], ['OPTION', 'pia', 'pia']])
})

test('the field of the group that gets the link suggests the groups with the name', async function() {
	const { get, questions, pause } = load(page(), { users: [json({ groups: [{ id: 'office', name: 'The office' }] })] })
	get('link-group').value = 'off'
	get('link-group').listeners.get('input')[0]()

	await pause()

	assert.deepEqual(questions, [`${GROUPS_URL}?search=off`])
	assert.deepEqual(get('link-group-groups').children.map((option) => [option.value, option.label]), [['office', 'The office']])
})

test('an empty field suggests nobody, and neither does a Nextcloud that fails', async function() {
	const { get, questions, pause } = load(page(), { users: [new TypeError('Failed to fetch')] })
	get('try-user-users').children = ['someone']
	get('try-user').value = ' '
	get('try-user').listeners.get('input')[0]()
	await pause()
	assert.deepEqual(questions, [])
	assert.deepEqual(get('try-user-users').children, [])

	get('try-user-users').children = ['someone']
	get('try-user').value = 'jamie'
	get('try-user').listeners.get('input')[0]()
	await pause()
	assert.equal(questions.length, 1)
	assert.deepEqual(get('try-user-users').children, [])
})

test('suggestions for what the administrator typed before are dropped', async function() {
	let release
	const answer = new Promise((resolve) => {
		release = resolve
	})
	const { get, pause } = load(page(), { users: [answer] })
	get('try-user').value = 'ja'
	get('try-user').listeners.get('input')[0]()
	const asked = pause()
	get('try-user').value = 'jamie'
	release(json({ users: [{ id: 'jan', name: 'Jan' }] }))
	await asked

	assert.deepEqual(get('try-user-users').children, [])
})

test('the reasons below Try a search open with those that its result names', async function() {
	const { get } = load(page(), { answers: [json({ ...TRIED, documents: TRIED.documents.slice(0, 3) }), json({ ...TRIED, documents: TRIED.documents.slice(0, 1) }), json({ ...TRIED, documents: [], hiddenSource: { id: 389, verdict: 'not_shared' } }), json({ ...TRIED, documents: TRIED.documents.slice(2, 3) })] })
	const shownReasons = () => get('try-reasons').children.filter((reason) => !reason.hidden).map((reason) => reason.dataset.verdict)

	await get('try-form').dispatch('submit')
	assert.equal(get('try-reasons').open, true)
	assert.deepEqual(shownReasons(), ['writable', 'not_shared'])

	// Nothing is hidden: the reasons fold up, all of them, for whoever opens them.
	await get('try-form').dispatch('submit')
	assert.equal(get('try-reasons').open, false)
	assert.equal(shownReasons().length, 8)

	await get('try-form').dispatch('submit')
	assert.deepEqual([get('try-reasons').open, shownReasons()], [true, ['not_shared']])

	// A search that shows the user nothing is no success.
	await get('try-form').dispatch('submit')
	assert.equal(get('try-status').textContent, 'Shown to jamie: 0 of the first 1. Found by Paperless: 12.')
	assert.equal(get('try-status').classList.toString(), WARNING)
})

test('creating the search account stops when the password is not confirmed', async function() {
	const password = {
		requiresPasswordConfirmation: () => true,
		requirePasswordConfirmation(confirmed, options, rejected) {
			rejected()
		},
	}
	const { get, requests } = load(page(), { password })

	await get('create-account').dispatch('click')

	assert.deepEqual(requests, [])
	assert.equal(get('status').textContent, 'Confirm your password to change the settings.')
})
