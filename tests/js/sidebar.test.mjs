/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// js/sidebar.js, run in a context of its own with a small stand-in for the sidebar of Files
// and a fetch that answers as the test says: which files the tab is for, that it asks only once
// it is open, what it shows of each answer, and that an answer about another file than the one
// it is about now goes nowhere. scripts/check-project.sh runs it with the coverage of every line
// and branch; the end-to-end tests open the tab in the sidebar of each supported Nextcloud.

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { Script, createContext } from 'node:vm'

const url = new URL('../../js/sidebar.js', import.meta.url)
// The file URL as its name, so that the coverage of the test runner counts the script.
const script = new Script(readFileSync(url, 'utf8'), { filename: url.href })

const TAG = 'paperless-unified-search-document'
const FILE = { id: '31', type: 'file', basename: 'Invoice [P412].pdf' }
const OTHER = { id: '32', type: 'file', basename: 'Letter [P7].pdf' }
const FILES = { id: 'files' }

const DOCUMENT = { id: 412, title: 'Electricity invoice', created: 'Aug 12, 2026', correspondent: 'Northstar Energy', documentType: 'Bill', link: '' }

// An element with what the script uses of it, and what a test asks of it.
class Element {
	constructor(tag = TAG) {
		this.tagName = tag
		this.className = ''
		this.children = []
		this.attributes = {}
		this.listeners = {}
		this.dataset = {}
		this.style = {}
		this.focused = false
		this.isConnected = false
	}

	append(...nodes) {
		this.children.push(...nodes)
	}

	replaceChildren(...nodes) {
		this.children = nodes
	}

	set textContent(text) {
		this.children = text === '' ? [] : [text]
	}

	get textContent() {
		return this.children.map((child) => typeof child === 'string' ? child : child.textContent).join('')
	}

	setAttribute(name, value) {
		this.attributes[name] = value
	}

	addEventListener(type, listener) {
		this.listeners[type] = listener
	}

	focus() {
		this.focused = true
	}

	// Every element below this one of the class, in their order.
	all(name) {
		return this.children.filter((child) => typeof child !== 'string')
			.flatMap((child) => [...(child.className === `${TAG}__${name}` ? [child] : []), ...child.all(name)])
	}
}

function json(body, status = 200) {
	return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })
}

const found = (document) => json({ state: 'document', document: { ...DOCUMENT, ...document } })

// The translation of Nextcloud for English, which fills in the {placeholders}.
function english(app, text, vars, count, options) {
	assert.equal(app, 'paperless_unified_search')
	assert.deepEqual({ ...options }, { escape: false, sanitize: false })
	return text.replace(/{(\w+)}/g, (placeholder, name) => String(vars[name]))
}

// Loads the script into a page of Files. `answers` are what fetch answers in turn: a Response,
// an error that it throws, or a promise of either; `scope` is the registry that Files made
// before it, `locale` the one of the user, and `share` makes the page a public share.
function load({ answers = [], scope, locale = 'en_US', share = false } = {}) {
	const page = { requests: [], events: [], timers: [], defined: {}, listeners: {} }
	const window = {
		HTMLElement: Element,
		AbortController,
		CustomEvent,
		OC: { requestToken: 'request-token', generateUrl: (path) => `/index.php${path}` },
		customElements: { define: (tag, element) => {
			page.defined[tag] = element
		} },
		t: english,
		dispatchEvent: (event) => page.events.push(event),
		addEventListener: (type, listener, capture) => {
			page.listeners[type] = [listener, capture]
		},
		setTimeout: (run, delay) => page.timers.push({ run, delay }),
		clearTimeout: (timer) => {
			page.timers = page.timers.map((each, index) => index === timer - 1 ? null : each)
		},
		async fetch(target, options) {
			page.requests.push({ url: target, ...options })
			const answer = await answers.shift()
			if (answer instanceof Error) {
				throw answer
			}
			return answer
		},
	}
	if (scope !== undefined) {
		window._nc_files_scope = scope
	}
	const document = {
		createElement: (tag) => new Element(tag),
		documentElement: { dataset: { locale } },
		getElementById: (id) => share && id === 'initial-state-files_sharing-isPublic' ? new Element('input') : null,
	}
	script.runInContext(createContext({ window, document }))
	page.tab = window._nc_files_scope.v4_0.filesSidebarTabs.get('paperless_unified_search')
	return page
}

// Lets the script go on until it waits for something that the test holds back.
async function settled() {
	for (let turn = 0; turn < 10; turn++) {
		await new Promise((resolve) => setImmediate(resolve))
	}
}

// Opens the tab for the file, as the sidebar does: it makes the element with its properties,
// then puts it into the page.
async function open(page, node = FILE) {
	await page.tab.onInit()
	const element = new page.defined[TAG]()
	element.node = node
	element.active = true
	element.isConnected = true
	element.connectedCallback()
	await settled()
	return element
}

const status = (element) => {
	const [node] = element.all('status')
	return [node.dataset.kind, node.textContent]
}

const facts = (element) => element.all('fact').map((fact) => [fact.all('name')[0].textContent, fact.all('value')[0].textContent])

test('registers the tab in the registry of Files, once', function() {
	const { tab } = load()
	assert.equal(tab.displayName, 'Paperless')
	assert.equal(tab.tagName, TAG)
	assert.equal(tab.order, 70)
	assert.match(tab.iconSvgInline, /^<svg [^>]*aria-hidden="true"/)

	const registered = { id: 'paperless_unified_search' }
	const tabs = new Map([[registered.id, registered]])
	assert.equal(load({ scope: { v4_0: { filesSidebarTabs: tabs } } }).tab, registered)
	assert.equal(load({ scope: { v3: {} } }).tab.tagName, TAG)
})

test('is for a file with the marker of a document, outside the trash bin and public shares', function() {
	const { tab } = load()
	assert.equal(tab.enabled({ node: FILE, view: FILES }), true)
	// An app that shows the sidebar on its own page has no view.
	assert.equal(tab.enabled({ node: FILE }), true)
	assert.equal(tab.enabled({ node: FILE, view: { id: 'trashbin' } }), false)
	assert.equal(tab.enabled({ node: { ...FILE, type: 'folder' }, view: FILES }), false)
	assert.equal(tab.enabled({ node: { ...FILE, basename: 'Invoice.pdf' }, view: FILES }), false)
	assert.equal(tab.enabled({ node: { ...FILE, basename: 'Invoice [P0412].pdf' }, view: FILES }), false)
	assert.equal(load({ share: true }).tab.enabled({ node: FILE, view: FILES }), false)
})

test('asks for the document of the file once the tab is open, not before', async function() {
	const page = load({ answers: [found()] })
	await page.tab.onInit()
	const element = new page.defined[TAG]()
	element.isConnected = true
	element.connectedCallback()
	element.node = FILE
	element.active = false
	await settled()
	assert.equal(page.requests.length, 0)
	assert.equal(element.node, FILE)
	assert.equal(element.active, false)

	element.active = true
	assert.deepEqual(status(element), ['pending', 'Asking Paperless…'])
	assert.equal(element.all('status')[0].attributes.role, 'status')
	await settled()

	assert.equal(page.requests.length, 1)
	const [request] = page.requests
	assert.equal(request.url, '/index.php/apps/paperless_unified_search/files/31/document')
	assert.equal(request.credentials, 'same-origin')
	assert.equal(request.cache, 'no-store')
	assert.equal(request.headers.requesttoken, 'request-token')
	assert.deepEqual(status(element), ['done', ''])
	assert.equal(element.all('title')[0].textContent, 'Electricity invoice')
	assert.deepEqual(facts(element), [['Date', 'Aug 12, 2026'], ['Correspondent', 'Northstar Energy'], ['Document type', 'Bill']])
})

test('shows only what Paperless knows, and everything once the administrators let it', async function() {
	const sparse = await open(load({ answers: [found({ created: '', correspondent: '', documentType: '', tags: [], archiveNumber: null, fields: [], notes: [] })] }))
	assert.deepEqual(facts(sparse), [])

	const element = await open(load({ answers: [found({
		archiveNumber: 1287,
		tags: [{ name: 'unpaid', color: '#e31a1c' }, { name: 'light', color: '#ffff99' }, { name: 'dark', color: '#010101' }, { name: 'plain', color: '' }],
		fields: [
			{ name: 'Amount', kind: 'money', value: '1284.40', currency: 'EUR' },
			{ name: 'Points', kind: 'money', value: '12.5', currency: '' },
			{ name: 'Share', kind: 'number', value: 1234.5 },
			{ name: 'Paid', kind: 'flag', value: true },
			{ name: 'Disputed', kind: 'flag', value: false },
			{ name: 'Reference', kind: 'text', value: '<b>E-2026</b>' },
			{ name: 'Portal', kind: 'link', value: 'https://portal.example.com/?a=b' },
			{ name: 'Belongs to', kind: 'documents', value: [{ title: 'Meter <reading>', file: 51 }, { title: 'Contract', file: 52 }] },
		],
	})] }))
	assert.deepEqual(facts(element).slice(3), [
		['Tags', 'unpaidlightdarkplain'],
		['Archive serial number', '1287'],
		['Amount', '€1,284.40'],
		['Points', '12.50'],
		['Share', '1,234.5'],
		['Paid', 'Yes'],
		['Disputed', 'No'],
		// As text, whatever it holds.
		['Reference', '<b>E-2026</b>'],
		['Portal', 'https://portal.example.com/?a=b'],
		['Belongs to', 'Meter <reading>Contract'],
	])
	assert.deepEqual(element.all('tag').map((tag) => ({ ...tag.style })), [
		{ backgroundColor: '#e31a1c', color: '#ffffff' },
		{ backgroundColor: '#ffff99', color: '#000000' },
		{ backgroundColor: '#010101', color: '#ffffff' },
		{},
	])
	const [link, ...linked] = element.all('link')
	assert.deepEqual([link.href, link.target, link.rel], ['https://portal.example.com/?a=b', '_blank', 'noopener noreferrer'])
	// The files of the other documents, which open in Files, where the tab is.
	assert.deepEqual(linked.map(({ href, target }) => [href, target]), [['/index.php/f/51', undefined], ['/index.php/f/52', undefined]])
})

test('shows the notes of the document as text, each with who wrote it and when', async function() {
	const element = await open(load({ answers: [found({ notes: [
		{ text: 'Paid on <b>May 3</b>,\nby transfer.', author: 'Alex Example', created: 'May 3, 2026' },
		{ text: 'Ask about the meter.', author: '', created: 'Apr 30, 2026' },
		{ text: 'No idea who wrote this.', author: '', created: '' },
	] })] }))

	assert.equal(facts(element).pop()[0], 'Notes')
	assert.deepEqual(element.all('note').map((note) => [note.all('note-text')[0].textContent, ...note.all('note-by').map((by) => by.textContent)]), [
		['Paid on <b>May 3</b>,\nby transfer.', 'Alex Example · May 3, 2026'],
		['Ask about the meter.', 'Apr 30, 2026'],
		['No idea who wrote this.'],
	])
})

// The color of WCAG for each of black and white on it, whatever the color.
test('the name of a tag has the contrast of 4.5 to 1 on every color of Paperless', async function() {
	const luminance = (color) => [0.2126, 0.7152, 0.0722].reduce((sum, weight, index) => {
		const part = parseInt(color.slice(1 + 2 * index, 3 + 2 * index), 16) / 255
		return sum + weight * (part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4)
	}, 0)
	const colors = Array.from({ length: 512 }, (_, n) => '#' + [n >> 6, (n >> 3) & 7, n & 7].map((part) => Math.round(part * 255 / 7).toString(16).padStart(2, '0')).join(''))
	const element = await open(load({ answers: [found({ tags: colors.map((color) => ({ name: color, color })) })] }))

	for (const { style } of element.all('tag')) {
		const [light, dark] = [luminance(style.backgroundColor), luminance(style.color)].sort((a, b) => b - a)
		assert.ok((light + 0.05) / (dark + 0.05) >= 4.5, `${style.color} on ${style.backgroundColor}`)
	}
})

test('writes numbers as the user does, also with a locale that the browser does not know', async function() {
	const amounts = async (locale) => facts(await open(load({ locale, answers: [found({ fields: [{ name: 'Amount', kind: 'number', value: 1234.5 }] })] }))).pop()[1]

	assert.equal(await amounts('de_DE'), '1.234,5')
	assert.match(await amounts('de_DE@phonebook'), /^1.?234.5$/)
	assert.match(await amounts(undefined), /^1.?234.5$/)
})

test('leads to similar documents in the dialog of files.js, and to Paperless for whom the server gives the link', async function() {
	const page = load({ answers: [found({ link: 'https://dms.example.com/documents/412/details' })] })
	const element = await open(page)
	const [similar, link] = element.all('button')

	assert.equal(similar.textContent, 'Find similar documents')
	similar.listeners.click()
	assert.deepEqual(page.events.map((event) => [event.type, { ...event.detail }]), [['paperless_unified_search:similar', { file: 'Invoice [P412].pdf', document: '412' }]])
	assert.equal(link.textContent, 'Open in Paperless')
	assert.deepEqual([link.href, link.target, link.rel], ['https://dms.example.com/documents/412/details', '_blank', 'noopener noreferrer'])

	assert.equal((await open(load({ answers: [found()] }))).all('button').length, 1)
})

test('says the same about every file without a document that the user may see', async function() {
	const page = load({ answers: [json({ state: 'none' })] })
	const element = await open(page)
	const [kind, text] = status(element)

	assert.equal(kind, 'empty')
	assert.match(text, /^This file stands for no Paperless document that you can see\./)
	assert.deepEqual(element.all('body')[0].children, [])

	// A file without an ID, such as one that is still being uploaded, costs no request.
	const unknown = load()
	assert.deepEqual(status(await open(unknown, { type: 'file', basename: FILE.basename })), ['empty', text])
	assert.equal(unknown.requests.length, 0)
})

test('names a failure and tries again', async function() {
	const page = load({ answers: [json({ state: 'away' }), json({ state: 'away' }), found()] })
	const element = await open(page)
	assert.deepEqual(status(element), ['error', 'Paperless can\'t be reached right now. Try again in a moment.'])
	assert.equal(element.all('button')[0].textContent, 'Try again')

	const again = element.all('button')[0].listeners.click()
	assert.deepEqual(status(element), ['pending', 'Asking Paperless…'])
	// The button is gone, and the focus stays in the tab.
	assert.equal(element.focused, true)
	assert.equal(element.tabIndex, -1)
	await again
	assert.equal(status(element)[0], 'error')

	await element.all('button')[0].listeners.click()
	assert.deepEqual(status(element), ['done', ''])
	assert.equal(page.requests.length, 3)
})

for (const [name, answer, message] of [
	['no connection', new TypeError('Failed to fetch'), 'Nextcloud could not be reached. Check your connection and try again.'],
	['an expired session', json({ message: 'Current user is not logged in' }, 401), 'Your session has expired. Reload the page and try again.'],
	['an expired request token', json({ message: 'CSRF check failed' }, 412), 'Your session has expired. Reload the page and try again.'],
	['maintenance mode', new Response('<html></html>', { status: 503, headers: { 'X-Nextcloud-Maintenance-Mode': '1' } }), 'Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.'],
	['a pending upgrade', new Response('<html></html>', { status: 503, headers: { 'Retry-After': '120' } }), 'Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.'],
	['a proxy without its Nextcloud', new Response('', { status: 503 }), 'The request failed (HTTP 503).'],
	['a page of HTML', new Response('<html></html>'), 'Nextcloud gave an unexpected answer. Reload the page and try again.'],
	['an answer that is none', json(null), 'Nextcloud gave an unexpected answer. Reload the page and try again.'],
]) {
	test(`names what went wrong: ${name}`, async function() {
		const element = await open(load({ answers: [answer] }))
		assert.deepEqual(status(element), ['error', message])
	})
}

test('keeps its keys from Files, but those of the sidebar', function() {
	const page = load()
	const [listener, capture] = page.listeners.keydown
	const stops = (key, target) => {
		let stopped = false
		listener({ key, target, stopImmediatePropagation: () => {
			stopped = true
		} })
		return stopped
	}
	const button = { closest: (selector) => selector === TAG ? {} : null }
	const elsewhere = { closest: () => null }

	// Before Files, which listens on the window as well.
	assert.equal(capture, true)
	assert.deepEqual(['Enter', 'Delete', 'Escape', 'Tab'].filter((key) => stops(key, button)), ['Enter', 'Delete'])
	assert.equal(stops('Enter', elsewhere), false)
	assert.equal(stops('Enter', null), false)
	// The page itself, as while nothing has the focus.
	assert.equal(stops('Enter', {}), false)
})

test('asks once for a file that changes in anything but its name', async function() {
	const page = load({ answers: [found()] })
	const element = await open(page)
	element.node = { ...FILE, favorite: 1 }
	element.active = false
	element.active = true
	await settled()
	assert.equal(page.requests.length, 1)
	assert.equal(page.timers.length, 0)

	element.node = undefined
	assert.equal(element.node, null)
	assert.equal(page.requests.length, 1)
})

test('waits a moment at each file of someone who goes through a folder, and asks about the last', async function() {
	const page = load({ answers: [found(), found({ id: 7, title: 'Letter' })] })
	const element = await open(page)
	element.node = { ...OTHER, id: '33' }
	assert.deepEqual(status(element), ['pending', 'Asking Paperless…'])
	assert.deepEqual(element.all('title'), [])
	element.node = { fileid: 32, type: 'file', basename: OTHER.basename }
	await settled()
	assert.equal(page.requests.length, 1)
	assert.deepEqual(page.timers.map((timer) => timer?.delay), [undefined, 200])

	page.timers[1].run()
	await settled()
	assert.equal(page.requests[1].url, '/index.php/apps/paperless_unified_search/files/32/document')
	assert.equal(element.all('title')[0].textContent, 'Letter')
})

test('an answer or a failure about the file before goes nowhere', async function() {
	for (const late of [found(), new TypeError('aborted')]) {
		let answer
		const page = load({ answers: [new Promise((resolve) => {
			answer = resolve
		}), found({ id: 7, title: 'Letter' })] })
		const element = await open(page)
		element.node = OTHER
		assert.equal(page.requests[0].signal.aborted, true)
		page.timers[0].run()
		await settled()
		answer(late)
		await settled()

		assert.equal(element.all('title')[0].textContent, 'Letter')
		assert.deepEqual(status(element), ['done', ''])
	}
})

test('stops asking as the sidebar closes, and starts anew when it opens again', async function() {
	const page = load({ answers: [new Promise(() => {}), found()] })
	const element = await open(page)
	element.isConnected = false
	element.disconnectedCallback()
	assert.equal(page.requests[0].signal.aborted, true)
	element.node = FILE
	assert.equal(page.requests.length, 1)

	element.isConnected = true
	element.connectedCallback()
	await settled()
	assert.equal(page.requests.length, 2)
	assert.equal(element.all('title')[0].textContent, 'Electricity invoice')
})
