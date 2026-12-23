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
		assert.equal(type, this.event ?? 'change')
		this.listeners.push(listener)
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
// the error of the request for it; `t` stands for the translation of Nextcloud.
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
				return json({ ocs: { data: { 'paperless_unified_search-search': items } } })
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

// The section while only the search of the dashboard shows, and what it shows.
function dashboardSection(term = '', title = '') {
	return new Map([
		['paperless-unified-search-personal', new Element({ dataset: { dashboardUrl: DASHBOARD_URL } })],
		['paperless-unified-search-personal-dashboard-term', new Element({ event: 'keydown', value: term })],
		['paperless-unified-search-personal-dashboard-title', new Element({ event: 'keydown', value: title })],
		['paperless-unified-search-personal-dashboard-save', new Element({ event: 'click' })],
		['paperless-unified-search-personal-dashboard-status', new Element()],
	])
}

function dashboardOf(elements) {
	const [, term, title, button, status] = elements.values()
	return {
		term,
		title,
		button,
		save: () => button.listeners[0](),
		shown: () => ({ term: term.value, title: title.value, button: button.disabled, text: status.textContent, kind: status.classList.toString() }),
	}
}

test('saves the search of the dashboard with its title, as the server keeps them', async function() {
	const elements = dashboardSection(' tag:unpaid ', 'Unpaid bills')
	const { requests, pending } = load(elements, { answers: [json({ term: 'tag:unpaid', title: 'Unpaid bills', checked: true })] })
	const dashboard = dashboardOf(elements)

	await dashboard.save()

	assert.equal(requests[0].url, DASHBOARD_URL)
	assert.deepEqual(requests[0].body, { term: ' tag:unpaid ', title: 'Unpaid bills' })
	assert.deepEqual(pending, [{ text: 'Saving…', kind: PENDING, disabled: undefined }])
	assert.deepEqual(dashboard.shown(), {
		term: 'tag:unpaid',
		title: 'Unpaid bills',
		button: false,
		text: 'Saved. Your dashboard shows the list once you add it there with “Customize”.',
		kind: SUCCESS,
	})
})

// So the user sees at once whether the search finds what it is meant for.
test('names what the list on the dashboard shows after a save, or why it is empty', async function() {
	const items = ['Electricity invoice', 'Water bill', 'Tax', 'Fourth'].map((title) => ({ title }))
	for (const [answer, said] of [
		[{ items, emptyContentMessage: '' }, 'It finds, for example: Electricity invoice · Water bill · Tax'],
		[{ items: [], emptyContentMessage: 'Your search finds no document that you can open.' }, 'Your search finds no document that you can open.'],
		[null, ''],
	]) {
		const elements = dashboardSection('tag:unpaid')
		const { listed } = load(elements, { answers: [json({ term: 'tag:unpaid', title: '' })], items: answer })

		await dashboardOf(elements).save()

		assert.deepEqual(listed, [{
			url: '/ocs/v2.php/apps/dashboard/api/v2/widget-items?limit=3&widgets%5B%5D=paperless_unified_search-search',
			credentials: 'same-origin',
			headers: { Accept: 'application/json', 'OCS-APIRequest': 'true', requesttoken: 'request-token' },
		}])
		assert.equal(dashboardOf(elements).shown().text, `Saved. Your dashboard shows the list once you add it there with “Customize”. ${said}`.trim())
	}
})

test('says that the dashboard lists nothing without a search, and that a search could not be checked', async function() {
	const elements = dashboardSection('', 'Unpaid bills')
	load(elements, { answers: [json({ term: '', title: '', checked: true }), json({ term: 'tax', title: '', checked: false })] })
	const dashboard = dashboardOf(elements)

	await dashboard.save()
	assert.deepEqual([dashboard.shown().title, dashboard.shown().text], ['', 'Saved. Your dashboard lists no search of yours.'])

	dashboard.term.value = 'tax'
	await dashboard.save()
	assert.equal(dashboard.shown().text, 'Saved, but Paperless could not check your search. A search that Paperless can\'t read finds no documents.')
	assert.equal(dashboard.shown().kind, SUCCESS)
})

test('keeps what the user changes while the search of the dashboard saves', async function() {
	for (const field of ['term', 'title']) {
		const elements = dashboardSection('tax', 'Tax')
		load(elements, { answers: [json({ term: 'tax', title: 'Tax', checked: true })] })
		const dashboard = dashboardOf(elements)

		const saving = dashboard.save()
		assert.equal(dashboard.button.disabled, true)
		dashboard[field].value += ' 2026'
		await saving

		assert.equal(dashboard.shown()[field], field === 'term' ? 'tax 2026' : 'Tax 2026')
		assert.match(dashboard.shown().text, / What you changed meanwhile is not saved yet\.$/)
	}
})

test('shows why the search of the dashboard is refused, and an answer that is none', async function() {
	const elements = dashboardSection('created:[2026 to', 'Tax')
	load(elements, { answers: [json({ message: 'Paperless can\'t read this term.', code: 'query_rejected' }, 400), json({ term: 'tax' }), json({ title: 'Tax' })] })
	const dashboard = dashboardOf(elements)

	await dashboard.save()
	assert.deepEqual(dashboard.shown(), { term: 'created:[2026 to', title: 'Tax', button: false, text: 'Paperless can\'t read this term.', kind: ERROR })
	for (let answer = 0; answer < 2; answer++) {
		await dashboard.save()
		assert.equal(dashboard.shown().text, 'Nextcloud gave an unexpected answer. Reload the page and try again.')
	}
})

test('saves the search of the dashboard with Enter, once at a time', async function() {
	const elements = dashboardSection('tax')
	const { requests } = load(elements, { answers: [json({ term: 'tax', title: '', checked: true })] })
	const dashboard = dashboardOf(elements)
	let prevented = 0
	const press = (field, key, isComposing = false) => field.listeners[0]({ key, isComposing, preventDefault: () => prevented++ })

	press(dashboard.term, 'a')
	// Enter that takes a word of an input method is none of the form.
	press(dashboard.term, 'Enter', true)
	assert.equal(requests.length, 0)
	press(dashboard.title, 'Enter')
	press(dashboard.term, 'Enter')

	assert.equal(requests.length, 1)
	assert.equal(prevented, 1)
})
