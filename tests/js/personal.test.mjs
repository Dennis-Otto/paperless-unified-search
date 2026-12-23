/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// js/personal.js, run in a context of its own with a small stand-in for the section
// Paperless of the personal settings and a fetch that answers as the test says: what the
// section shows and sends for each answer of Nextcloud, from a stored choice to the HTML
// page of maintenance mode. scripts/check-project.sh runs it with the coverage of every
// line and branch.

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { Script, createContext } from 'node:vm'

const url = new URL('../../js/personal.js', import.meta.url)
// The file URL as its name, so that the coverage of the test runner counts the script.
const script = new Script(readFileSync(url, 'utf8'), { filename: url.href })

const SAVE_URL = '/apps/paperless_unified_search/personal'
const ALERTS_URL = '/apps/paperless_unified_search/personal/alerts'
const DASHBOARD_URL = '/apps/paperless_unified_search/personal/dashboard'
const SUCCESS = 'paperless-unified-search-status--success'
const ERROR = 'paperless-unified-search-status--error'
const PENDING = 'paperless-unified-search-status--pending'
const ON = 'Saved. Your searches include Paperless from the next page that you open.'
const OFF = 'Saved. From the next page that you open, your searches include Paperless only with “More from connected services”.'

class ClassList {
	#names = new Set()

	toggle(name, force) {
		if (force) {
			this.#names.add(name)
		} else {
			this.#names.delete(name)
		}
	}

	toString() {
		return [...this.#names].sort().join(' ')
	}
}

// An element with what the script uses of it.
class Element {
	constructor(properties = {}) {
		this.classList = new ClassList()
		this.dataset = {}
		this.listeners = []
		this.textContent = ''
		this.checked = false
		this.disabled = false
		Object.assign(this, properties)
	}

	addEventListener(type, listener) {
		assert.ok([this.event ?? 'change'].flat().includes(type), type)
		this.listeners.push(listener)
		this.on = { ...this.on, [type]: listener }
	}

	// What a field selects and whether it has the focus, as the user would see it.
	focus() {
		this.focused = true
	}

	setSelectionRange(start, end) {
		this.selection = [start, end]
	}

	// The browser ticks a checkbox before it tells the page.
	async click() {
		this.checked = !this.checked
		await Promise.all(this.listeners.map((listener) => listener()))
	}
}

// The section as templates/personal.php renders it, with the choice as stored, while the
// administrators let users choose the search alone.
function section({ checked = false } = {}) {
	return new Map([
		['paperless-unified-search-personal', new Element({ dataset: { saveUrl: SAVE_URL, connectedServices: 'More from connected services' } })],
		['paperless-unified-search-personal-always-search', new Element({ checked })],
		['paperless-unified-search-personal-status', new Element()],
	])
}

// The section while the administrators let users ask for notifications alone.
function alertsSection({ every = false, terms = '' } = {}) {
	return new Map([
		['paperless-unified-search-personal', new Element({ dataset: { alertsUrl: ALERTS_URL } })],
		['paperless-unified-search-personal-every-document', new Element({ checked: every })],
		['paperless-unified-search-personal-terms', new Element({ value: terms, disabled: every })],
		['paperless-unified-search-personal-alerts-save', new Element({ event: 'click' })],
		['paperless-unified-search-personal-alerts-status', new Element()],
	])
}

// The parts of the section about the notifications, and what they show.
function alertsOf(elements) {
	return {
		every: elements.get('paperless-unified-search-personal-every-document'),
		terms: elements.get('paperless-unified-search-personal-terms'),
		button: elements.get('paperless-unified-search-personal-alerts-save'),
		status: elements.get('paperless-unified-search-personal-alerts-status'),
	}
}

function shownAlerts(elements) {
	const { every, terms, button, status } = alertsOf(elements)
	return { every: every.checked, terms: terms.value, termsDisabled: terms.disabled, button: button.disabled, text: status.textContent, kind: status.classList.toString() }
}

// A click on the button, which leaves the checkbox of the button alone.
async function save(elements) {
	const { button } = alertsOf(elements)
	await Promise.all(button.listeners.map((listener) => listener()))
}

function json(body, status = 200, headers = {}) {
	return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json; charset=utf-8', ...headers } })
}

function html(status, headers = {}) {
	return new Response('<!DOCTYPE html><html><body>Maintenance</body></html>', {
		status,
		headers: { 'Content-Type': 'text/html; charset=UTF-8', ...headers },
	})
}

// The translation of Nextcloud for English, which fills in the {placeholders}.
function english(app, text, vars) {
	return text.replace(/{(\w+)}/g, (placeholder, name) => String(vars[name]))
}

// Loads the script into a page of `elements`. `answers` are what fetch answers in turn,
// a Response, or an error that it throws, `items` what the list of the dashboard shows, or
// the error of the request for it, by the list; `t` stands for the translation of Nextcloud.
function load(elements, { answers = [], items = new TypeError('No dashboard'), t = english } = {}) {
	const listed = []
	const requests = []
	const pending = []
	const listeners = []
	const checkbox = elements.get('paperless-unified-search-personal-always-search')
	const status = elements.get('paperless-unified-search-personal-status') ?? elements.get('paperless-unified-search-personal-alerts-status') ?? elements.get('paperless-unified-search-personal-dashboard-status')
	const window = {
		OC: { requestToken: 'request-token', linkToOCS: (service, version) => `/ocs/v${version}.php/${service}/` },
		t,
		async fetch(target, options) {
			if (target.startsWith('/ocs/')) {
				listed.push({ url: target, ...structuredClone(options) })
				if (items instanceof Error) {
					throw items
				}
				return json({ ocs: { data: items } })
			}
			// What the section shows while it waits for the answer.
			pending.push({ text: status?.textContent, kind: status?.classList.toString(), disabled: checkbox?.disabled })
			requests.push({ url: target, ...structuredClone(options), body: JSON.parse(options.body) })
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
	}
	script.runInContext(createContext({ window, document }))
	for (const listener of listeners) {
		listener()
	}
	return { requests, listed, pending, checkbox, status }
}

function shown({ checkbox, status }) {
	return { checked: checkbox.checked, disabled: checkbox.disabled, text: status.textContent, kind: status.classList.toString() }
}

test('a page without the section is left alone', function() {
	const { requests } = load(new Map())
	assert.deepEqual(requests, [])
})

test('ticking the checkbox stores the choice and says when it applies', async function() {
	const page = load(section(), { answers: [json({ alwaysSearch: true })] })

	await page.checkbox.click()

	assert.deepEqual(page.requests, [{
		url: SAVE_URL,
		method: 'POST',
		credentials: 'same-origin',
		headers: { Accept: 'application/json', 'Content-Type': 'application/json', requesttoken: 'request-token' },
		body: { alwaysSearch: true },
	}])
	// The checkbox waits for the server, so that a second click can't overtake the first.
	assert.deepEqual(page.pending, [{ text: 'Saving…', kind: PENDING, disabled: true }])
	assert.deepEqual(shown(page), { checked: true, disabled: false, text: ON, kind: SUCCESS })
})

test('unticking the checkbox stores that the switch decides again', async function() {
	const page = load(section({ checked: true }), { answers: [json({ alwaysSearch: false })] })

	await page.checkbox.click()

	assert.deepEqual(page.requests.map(({ body }) => body), [{ alwaysSearch: false }])
	assert.deepEqual(shown(page), { checked: false, disabled: false, text: OFF, kind: SUCCESS })
})

test('the checkbox shows the choice as the server stored it', async function() {
	const page = load(section(), { answers: [json({ alwaysSearch: false })] })

	await page.checkbox.click()

	assert.deepEqual(shown(page), { checked: false, disabled: false, text: OFF, kind: SUCCESS })
})

test('a refusal shows its reason and puts the checkbox back', async function() {
	const page = load(section(), {
		answers: [json({ message: 'Your administrator does not let users include Paperless in all their searches.', code: 'not_allowed' }, 403)],
	})

	await page.checkbox.click()

	assert.deepEqual(shown(page), {
		checked: false,
		disabled: false,
		text: 'Your administrator does not let users include Paperless in all their searches.',
		kind: ERROR,
	})
})

const failures = {
	'an expired session (401)': [json({ message: 'Current user is not logged in' }, 401), 'Your session has expired. Reload the page and try again.'],
	'an expired session (412)': [json({ message: 'CSRF check failed' }, 412), 'Your session has expired. Reload the page and try again.'],
	'maintenance mode': [html(503, { 'X-Nextcloud-Maintenance-Mode': '1' }), 'Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.'],
	'a pending upgrade': [html(503, { 'Retry-After': '120' }), 'Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.'],
	'a 503 of a proxy': [html(503), 'The request failed (HTTP 503).'],
	'a refusal with a blank message': [json({ message: ' ' }, 400), 'The request failed (HTTP 400).'],
	'an HTML page': [html(200), 'Nextcloud gave an unexpected answer. Reload the page and try again.'],
	'JSON that is broken': [new Response('{', { status: 200, headers: { 'Content-Type': 'application/json' } }), 'Nextcloud gave an unexpected answer. Reload the page and try again.'],
	'an answer without the choice': [json({}), 'Nextcloud gave an unexpected answer. Reload the page and try again.'],
	'an answer without a type': [new Response(null, { status: 200 }), 'Nextcloud gave an unexpected answer. Reload the page and try again.'],
	'no answer at all': [new TypeError('Failed to fetch'), 'Nextcloud could not be reached. Check your connection and try again.'],
}

for (const [name, [answer, message]] of Object.entries(failures)) {
	test(`${name} shows a message and puts the checkbox back`, async function() {
		const page = load(section({ checked: true }), { answers: [answer] })

		await page.checkbox.click()

		assert.deepEqual(shown(page), { checked: true, disabled: false, text: message, kind: ERROR })
	})
}

test('the messages go through the translation of Nextcloud, with their placeholders', async function() {
	const calls = []
	const t = (app, text, vars, count, options) => {
		// A copy in the realm of the test, which compares it with its own objects.
		calls.push({ app, text, vars: vars === undefined ? undefined : { ...vars }, count, options })
		return `[${text.replace('{status}', vars?.status)}]`
	}
	const page = load(section(), { answers: [json({ alwaysSearch: true }), html(500)], t })

	await page.checkbox.click()
	await page.checkbox.click()

	assert.deepEqual(calls.map(({ text, vars }) => ({ text, vars })), [
		{ text: 'Saving…', vars: undefined },
		{ text: ON, vars: undefined },
		{ text: 'Saving…', vars: undefined },
		{ text: 'The request failed (HTTP {status}).', vars: { status: 500 } },
	])
	// The texts go into textContent, so nothing escapes or cleans the values as HTML.
	assert.ok(calls.every(({ app, options }) => app === 'paperless_unified_search' && options.escape === false && options.sanitize === false))
	assert.equal(page.status.textContent, '[The request failed (HTTP 500).]')
})

test('without the checkbox of the search, the notifications still work', async function() {
	const elements = alertsSection({ terms: '' })
	const { terms } = alertsOf(elements)
	const page = load(elements, { answers: [json({ everyDocument: false, terms: ['tag:unpaid', 'tax'] })] })
	terms.value = ' tag:unpaid \n\ntax\ntax'

	await save(elements)

	assert.deepEqual(page.requests, [{
		url: ALERTS_URL,
		method: 'POST',
		credentials: 'same-origin',
		headers: { Accept: 'application/json', 'Content-Type': 'application/json', requesttoken: 'request-token' },
		body: { everyDocument: false, terms: [' tag:unpaid ', '', 'tax', 'tax'] },
	}])
	// What the page shows while it waits: the button rests, so no second save overtakes it.
	assert.deepEqual(page.pending, [{ text: 'Saving…', kind: PENDING, disabled: undefined }])
	assert.deepEqual(shownAlerts(elements), {
		every: false,
		terms: 'tag:unpaid\ntax',
		termsDisabled: false,
		button: false,
		text: 'Saved. You get a notification about the next new documents.',
		kind: SUCCESS,
	})
})

test('the button rests while the server stores the searches', async function() {
	const elements = alertsSection()
	const { button } = alertsOf(elements)
	let during
	const answer = json({ everyDocument: false, terms: [] })
	const page = load(elements, { answers: [answer] })
	const clicked = save(elements)
	during = button.disabled
	await clicked

	assert.equal(during, true)
	assert.equal(button.disabled, false)
	assert.equal(page.requests.length, 1)
})

test('every document rests the searches, and keeps them for the way back', async function() {
	const elements = alertsSection({ terms: 'tag:unpaid' })
	const { every, terms } = alertsOf(elements)
	load(elements)

	await every.click()
	assert.equal(terms.disabled, true)
	assert.equal(terms.value, 'tag:unpaid')

	await every.click()
	assert.equal(terms.disabled, false)
})

test('saving every document shows it as the server stored it', async function() {
	const elements = alertsSection({ terms: 'tag:unpaid' })
	const { every } = alertsOf(elements)
	const page = load(elements, { answers: [json({ everyDocument: true, terms: ['tag:unpaid'] })] })
	every.checked = true

	await save(elements)

	assert.deepEqual(page.requests.map(({ body }) => body), [{ everyDocument: true, terms: ['tag:unpaid'] }])
	assert.deepEqual(shownAlerts(elements), {
		every: true,
		terms: 'tag:unpaid',
		termsDisabled: true,
		button: false,
		text: 'Saved. You get a notification about the next new documents.',
		kind: SUCCESS,
	})
})

for (const [name, change, expected] of [
	['a search', ({ terms }) => { terms.value = 'tag:unpaid\ntax' }, { every: false, terms: 'tag:unpaid\ntax', termsDisabled: false }],
	['the choice of every document', async ({ every }) => { await every.click() }, { every: true, terms: ' tag:unpaid ', termsDisabled: true }],
]) {
	test(`${name} that the user changes while the server checks the searches stays, and the page says so`, async function() {
		const elements = alertsSection()
		alertsOf(elements).terms.value = ' tag:unpaid '
		const page = load(elements, { answers: [json({ everyDocument: false, terms: ['tag:unpaid'] })] })

		const clicked = save(elements)
		await change(alertsOf(elements))
		await clicked

		assert.deepEqual(page.requests.map(({ body }) => body), [{ everyDocument: false, terms: [' tag:unpaid '] }])
		assert.deepEqual(shownAlerts(elements), {
			...expected,
			button: false,
			text: 'Saved. You get a notification about the next new documents. What you changed meanwhile is not saved yet.',
			kind: SUCCESS,
		})
	})
}

test('saving nothing says that no notifications come', async function() {
	const elements = alertsSection({ terms: 'tag:unpaid' })
	alertsOf(elements).terms.value = ''
	load(elements, { answers: [json({ everyDocument: false, terms: [] })] })

	await save(elements)

	assert.equal(shownAlerts(elements).text, 'Saved. You get no notifications about new documents.')
	assert.equal(shownAlerts(elements).kind, SUCCESS)
})

test('a refused save shows its reason and keeps what the user typed', async function() {
	const elements = alertsSection()
	alertsOf(elements).terms.value = 'one\ntwo'
	load(elements, { answers: [json({ message: 'Save at most 10 searches.', code: 'too_many_searches' }, 400)] })

	await save(elements)

	assert.deepEqual(shownAlerts(elements), {
		every: false,
		terms: 'one\ntwo',
		termsDisabled: false,
		button: false,
		text: 'Save at most 10 searches.',
		kind: ERROR,
	})
})

test('a search that Paperless can\'t read names its line and selects it', async function() {
	const elements = alertsSection()
	const { terms } = alertsOf(elements)
	terms.value = 'tag:unpaid\n\ncreated:[2026 to\ntax'
	load(elements, { answers: [json({ message: 'Paperless can\'t read this term.', code: 'query_rejected', term: 'created:[2026 to', line: 3 }, 400)] })

	await save(elements)

	assert.deepEqual(shownAlerts(elements), {
		every: false,
		terms: 'tag:unpaid\n\ncreated:[2026 to\ntax',
		termsDisabled: false,
		button: false,
		text: 'Line 3: Paperless can\'t read this term.',
		kind: ERROR,
	})
	assert.equal(terms.focused, true)
	assert.deepEqual(terms.selection, [12, 28])
})

test('the first line of a refusal is selected from its start', async function() {
	const elements = alertsSection()
	const { terms } = alertsOf(elements)
	terms.value = 'created:[2026 to'
	load(elements, { answers: [json({ message: 'Paperless can\'t read this term.', code: 'query_rejected', line: 1 }, 400)] })

	await save(elements)

	assert.equal(shownAlerts(elements).text, 'Line 1: Paperless can\'t read this term.')
	assert.deepEqual(terms.selection, [0, 16])
})

test('a line that the user removed while the server checked is not selected', async function() {
	const elements = alertsSection()
	const { terms } = alertsOf(elements)
	terms.value = 'tax\ncreated:[2026 to'
	const page = load(elements, { answers: [json({ message: 'Paperless can\'t read this term.', code: 'query_rejected', line: 2 }, 400)] })
	const clicked = save(elements)
	terms.value = 'tax'
	await clicked

	assert.equal(page.requests.length, 1)
	assert.equal(shownAlerts(elements).text, 'Line 2: Paperless can\'t read this term.')
	assert.equal(terms.focused, undefined)
	assert.equal(terms.selection, undefined)
})

for (const [name, line] of [['no number', '3'], ['line 0', 0], ['a fraction', 1.5]]) {
	test(`a refusal with ${name} as its line names none`, async function() {
		const elements = alertsSection()
		load(elements, { answers: [json({ message: 'Paperless can\'t read this term.', code: 'query_rejected', line }, 400)] })

		await save(elements)

		assert.equal(shownAlerts(elements).text, 'Paperless can\'t read this term.')
		assert.equal(alertsOf(elements).terms.selection, undefined)
	})
}

test('a line in a successful answer that is not one is no refusal of a line', async function() {
	const elements = alertsSection()
	load(elements, { answers: [json({ everyDocument: true, line: 2 })] })

	await save(elements)

	assert.equal(shownAlerts(elements).text, 'Nextcloud gave an unexpected answer. Reload the page and try again.')
	assert.equal(alertsOf(elements).terms.selection, undefined)
})

test('searches that Paperless could not check are saved, and the page says so', async function() {
	const elements = alertsSection()
	alertsOf(elements).terms.value = 'tag:unpaid'
	load(elements, { answers: [json({ everyDocument: false, terms: ['tag:unpaid'], checked: false })] })

	await save(elements)

	assert.deepEqual(shownAlerts(elements), {
		every: false,
		terms: 'tag:unpaid',
		termsDisabled: false,
		button: false,
		text: 'Saved, but Paperless could not check your new searches. A search that Paperless can\'t read finds no documents.',
		kind: SUCCESS,
	})
})

test('checked searches are saved with the usual message', async function() {
	const elements = alertsSection()
	alertsOf(elements).terms.value = 'tag:unpaid'
	load(elements, { answers: [json({ everyDocument: false, terms: ['tag:unpaid'], checked: true })] })

	await save(elements)

	assert.equal(shownAlerts(elements).text, 'Saved. You get a notification about the next new documents.')
})

for (const [name, answer] of [
	['without the terms', { everyDocument: true }],
	['without the choice', { terms: [] }],
	['with terms as text', { everyDocument: true, terms: 'tax' }],
]) {
	test(`an answer ${name} is no save`, async function() {
		const elements = alertsSection()
		load(elements, { answers: [json(answer)] })

		await save(elements)

		assert.equal(shownAlerts(elements).text, 'Nextcloud gave an unexpected answer. Reload the page and try again.')
		assert.equal(shownAlerts(elements).kind, ERROR)
	})
}

test('without a section of notifications, the checkbox of the search works alone', async function() {
	const page = load(section(), { answers: [json({ alwaysSearch: true })] })

	await page.checkbox.click()

	assert.equal(shown(page).text, ON)
})

// The section while only the searches of the dashboard show: the lists of a user who saved
// these, with room for three, as templates/personal.php renders them.
const ROOM = 3

function dashboardSection(...searches) {
	const elements = new Map([['paperless-unified-search-personal', new Element({ dataset: { dashboardUrl: DASHBOARD_URL } })]])
	for (let number = 1; number <= ROOM; number++) {
		const [term, title] = searches[number - 1] ?? ['', '']
		const list = `paperless-unified-search-personal-dashboard-list-${number}`
		elements.set(list, new Element({ hidden: number > Math.max(1, searches.length) }))
		elements.set(`${list}-term`, new Element({ event: ['keydown', 'input'], value: term }))
		elements.set(`${list}-title`, new Element({ event: 'keydown', value: title }))
		elements.set(`${list}-finds`, new Element())
		elements.set(`${list}-remove`, new Element({ event: 'click', hidden: searches.length < 2 }))
	}
	elements.set('paperless-unified-search-personal-dashboard-save', new Element({ event: 'click' }))
	elements.set('paperless-unified-search-personal-dashboard-add', new Element({ event: 'click', hidden: searches.length >= ROOM }))
	elements.set('paperless-unified-search-personal-dashboard-status', new Element())
	return elements
}

// What the user does with the lists, from 1, and what they see of them.
function dashboardOf(elements) {
	const part = (name) => elements.get(`paperless-unified-search-personal-dashboard-${name}`)
	const numbers = Array.from({ length: ROOM }, (_, place) => place + 1)
	return {
		list: (number) => ({ term: part(`list-${number}-term`), title: part(`list-${number}-title`), finds: part(`list-${number}-finds`) }),
		save: () => part('save').on.click(),
		add: () => part('add').on.click(),
		remove: (number) => part(`list-${number}-remove`).on.click(),
		button: part('save'),
		shown: () => numbers.filter((number) => !part(`list-${number}`).hidden).map((number) => [part(`list-${number}-term`).value, part(`list-${number}-title`).value, part(`list-${number}-finds`).textContent]),
		said: () => [part('status').textContent, part('status').classList.toString()],
		buttons: () => ({ add: !part('add').hidden, remove: numbers.filter((number) => !part(`list-${number}`).hidden && !part(`list-${number}-remove`).hidden) }),
		focused: () => numbers.filter((number) => part(`list-${number}-term`).focused),
	}
}

const stored = (...searches) => json({ ...(searches[0] ?? { term: '', title: '' }), searches, checked: true })

test('saves the searches of the dashboard with their titles, as the server keeps them', async function() {
	const elements = dashboardSection([' tag:unpaid ', 'Unpaid bills'], ['', 'Forgotten'], ['tax', ''])
	const { requests, pending } = load(elements, { answers: [stored({ term: 'tag:unpaid', title: 'Unpaid bills' }, { term: 'tax', title: '' })] })
	const dashboard = dashboardOf(elements)
	assert.deepEqual(dashboard.buttons(), { add: false, remove: [1, 2, 3] })

	await dashboard.save()

	assert.equal(requests[0].url, DASHBOARD_URL)
	assert.deepEqual(requests[0].body, { searches: [{ term: ' tag:unpaid ', title: 'Unpaid bills' }, { term: '', title: 'Forgotten' }, { term: 'tax', title: '' }] })
	assert.deepEqual(pending, [{ text: 'Saving…', kind: PENDING, disabled: undefined }])
	assert.equal(dashboard.button.disabled, false)
	assert.deepEqual(dashboard.shown(), [['tag:unpaid', 'Unpaid bills', ''], ['tax', '', '']])
	assert.deepEqual(dashboard.said(), ['Saved. Your dashboard shows each list once you add it there with “Customize”.', SUCCESS])
	assert.deepEqual(dashboard.buttons(), { add: true, remove: [1, 2] })
})

// So the user sees at once whether each search finds what it is meant for.
test('names what each list on the dashboard shows after a save, or why it is empty', async function() {
	const elements = dashboardSection(['tag:unpaid', ''], ['tax', ''])
	const items = ['Electricity invoice', 'Water bill', 'Tax', 'Fourth'].map((title) => ({ title }))
	const answer = () => stored({ term: 'tag:unpaid', title: '' }, { term: 'tax', title: '' })
	const { listed } = load(elements, { answers: [answer()], items: {
		'paperless_unified_search-search': { items, emptyContentMessage: '' },
		'paperless_unified_search-search-2': { items: [], emptyContentMessage: 'Your search finds no document that you can open.' },
	} })
	const dashboard = dashboardOf(elements)

	await dashboard.save()

	assert.deepEqual(listed, [{
		url: '/ocs/v2.php/apps/dashboard/api/v2/widget-items?limit=3&widgets%5B%5D=paperless_unified_search-search&widgets%5B%5D=paperless_unified_search-search-2',
		credentials: 'same-origin',
		headers: { Accept: 'application/json', 'OCS-APIRequest': 'true', requesttoken: 'request-token' },
	}])
	assert.deepEqual(dashboard.shown().map((list) => list[2]), ['It finds, for example: Electricity invoice · Water bill · Tax', 'Your search finds no document that you can open.'])

	// A search that the user types over has not found that.
	dashboard.list(1).term.on.input()
	assert.deepEqual(dashboard.shown().map((list) => list[2]), ['', 'Your search finds no document that you can open.'])

	const without = dashboardSection(['tag:unpaid', ''])
	load(without, { answers: [stored({ term: 'tag:unpaid', title: '' })], items: {} })
	await dashboardOf(without).save()
	assert.deepEqual(dashboardOf(without).shown(), [['tag:unpaid', '', '']])
})

test('adds a list up to the last one, and removes one with those behind it moving up', async function() {
	const elements = dashboardSection(['tag:unpaid', 'Unpaid bills'])
	const { requests } = load(elements)
	const dashboard = dashboardOf(elements)
	assert.deepEqual(dashboard.buttons(), { add: true, remove: [] })

	dashboard.list(1).finds.textContent = 'It finds, for example: Water bill'
	dashboard.add()
	assert.deepEqual(dashboard.focused(), [2])
	dashboard.list(2).term.value = 'tax'
	dashboard.add()
	dashboard.list(3).term.value = 'tag:inbox'
	dashboard.list(3).title.value = 'New'
	assert.deepEqual(dashboard.shown(), [['tag:unpaid', 'Unpaid bills', 'It finds, for example: Water bill'], ['tax', '', ''], ['tag:inbox', 'New', '']])
	assert.deepEqual(dashboard.buttons(), { add: false, remove: [1, 2, 3] })

	dashboard.list(2).term.focused = false
	dashboard.list(3).term.focused = false
	dashboard.remove(2)
	assert.deepEqual(dashboard.shown(), [['tag:unpaid', 'Unpaid bills', 'It finds, for example: Water bill'], ['tag:inbox', 'New', '']])
	assert.deepEqual(dashboard.said(), ['Select “Save” to take the list off your dashboard.', ''])
	// The list that took its place, and after the last one the one before it.
	assert.deepEqual(dashboard.focused(), [2])
	dashboard.remove(2)
	assert.deepEqual(dashboard.focused(), [1, 2])
	assert.deepEqual(dashboard.shown(), [['tag:unpaid', 'Unpaid bills', 'It finds, for example: Water bill']])
	assert.deepEqual(dashboard.buttons(), { add: true, remove: [] })
	// Nothing counts before the save.
	assert.deepEqual(requests, [])
})

test('says that the dashboard lists nothing without a search, and that searches could not be checked', async function() {
	const elements = dashboardSection(['', 'Unpaid bills'])
	const { listed } = load(elements, { answers: [stored(), json({ searches: [{ term: 'tax', title: '' }], checked: false })] })
	const dashboard = dashboardOf(elements)

	await dashboard.save()
	assert.deepEqual([dashboard.shown(), dashboard.said()[0]], [[['', '', '']], 'Saved. Your dashboard lists no search of yours.'])

	dashboard.list(1).term.value = 'tax'
	await dashboard.save()
	assert.deepEqual(dashboard.said(), ['Saved, but Paperless could not check your new searches. A search that Paperless can\'t read finds no documents.', SUCCESS])
	// Paperless that didn't answer isn't asked at once again.
	assert.equal(listed.length, 1)
})

test('keeps what the user changes while the searches of the dashboard save', async function() {
	for (const change of [
		(dashboard) => {
			dashboard.list(1).term.value += ' 2026'
			return [['tax 2026', 'Tax', '']]
		},
		(dashboard) => {
			dashboard.list(1).title.value += ' 2026'
			return [['tax', 'Tax 2026', '']]
		},
		(dashboard) => {
			dashboard.add()
			return [['tax', 'Tax', ''], ['', '', '']]
		},
	]) {
		const elements = dashboardSection(['tax', 'Tax'])
		load(elements, { answers: [stored({ term: 'tax', title: 'Tax' })] })
		const dashboard = dashboardOf(elements)

		const saving = dashboard.save()
		assert.equal(dashboard.button.disabled, true)
		const expected = change(dashboard)
		await saving

		assert.deepEqual(dashboard.shown(), expected)
		assert.match(dashboard.said()[0], / What you changed meanwhile is not saved yet\.$/)
	}
})

test('shows why a search of the dashboard is refused, leads to it, and names an answer that is none', async function() {
	const refusal = (list) => json({ message: 'Paperless can\'t read this term.', code: 'query_rejected', list }, 400)
	const elements = dashboardSection(['tax', ''], ['created:[2026 to', 'Tax'])
	load(elements, { answers: [refusal(2), json({ message: 'Save at most 5 searches.' }, 400), json({ searches: 'tax' }), json(null)] })
	const dashboard = dashboardOf(elements)

	await dashboard.save()
	assert.deepEqual(dashboard.shown(), [['tax', '', ''], ['created:[2026 to', 'Tax', '']])
	assert.deepEqual(dashboard.said(), ['List 2: Paperless can\'t read this term.', ERROR])
	assert.deepEqual(dashboard.focused(), [2])
	assert.equal(dashboard.button.disabled, false)
	await dashboard.save()
	assert.deepEqual(dashboard.said(), ['Save at most 5 searches.', ERROR])
	for (let answer = 0; answer < 2; answer++) {
		await dashboard.save()
		assert.equal(dashboard.said()[0], 'Nextcloud gave an unexpected answer. Reload the page and try again.')
	}

	// The only list needs no number.
	const one = dashboardSection(['created:[2026 to', ''])
	load(one, { answers: [refusal(1)] })
	await dashboardOf(one).save()
	assert.equal(dashboardOf(one).said()[0], 'Paperless can\'t read this term.')
	assert.deepEqual(dashboardOf(one).focused(), [1])
})

test('saves the searches of the dashboard with Enter, once at a time', async function() {
	const elements = dashboardSection(['tax', ''])
	const { requests } = load(elements, { answers: [stored({ term: 'tax', title: '' })] })
	const { term, title } = dashboardOf(elements).list(1)
	let prevented = 0
	const press = (field, key, isComposing = false) => field.on.keydown({ key, isComposing, preventDefault: () => prevented++ })

	press(term, 'a')
	// Enter that takes a word of an input method is none of the form.
	press(term, 'Enter', true)
	assert.equal(requests.length, 0)
	press(title, 'Enter')
	press(term, 'Enter')

	assert.equal(requests.length, 1)
	assert.equal(prevented, 1)
})
