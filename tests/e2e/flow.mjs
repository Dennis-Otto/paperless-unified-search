// SPDX-FileCopyrightText: 2026 Dennis Otto
// SPDX-License-Identifier: AGPL-3.0-or-later

// The search dialog of Nextcloud as a person uses it, on a laptop and on a phone: the
// user opens the unified search, types the term, turns on the search of connected
// services and sees the group Paperless documents with the title and the excerpt of
// the document, and only the one that a file of the archive account stands for. A click
// on the result opens that file in Files, in the Viewer, which names it in its
// header. A user who chose in the personal settings to include Paperless in every
// search of their own finds its results after a reload without the switch (#220). In Files,
// the menu of a file finds the documents similar to its document (#411), in a dialog that
// axe-core checks, and the tab Paperless in the sidebar of the file shows its document, which it
// asks for once it is open, and leads to the same dialog. A note in Text shows the preview of a
// link to a document in Paperless, with its file. An error that a script of the app throws on the way fails the check.
// run.sh starts it in the image of Playwright after accessibility.mjs, inside the
// network of the Compose project.

import { chromium } from 'playwright-core'
import { THEMES, seriousViolations } from './axe.mjs'
import { SIZES, flowSizes } from './sizes.mjs'
import {
	ALWAYS_SEARCH,
	SAVED_SEARCHES,
	SAVE_LISTS,
	BASE_URL,
	LISTS_STATUS,
	PERSONAL,
	PERSONAL_SCOPE,
	SEARCH_PROVIDERS,
	chooseAlwaysSearch,
	saveSearches,
	connectedServices,
	filesFolder,
	openSearch,
	resultGroup,
	results,
	search,
	signIn,
	waitForViewer,
	watchAppScripts,
} from './ui.mjs'

const USER = process.env.E2E_SEARCH_USER ?? 'e2e-user'
const TERM = 'mobiletest'
const TITLE = 'Mobile viewer test'
// The date of the document in the language of the user, its correspondent, its type and
// its tag paid, without the tag of the inbox, and its excerpt, which Paperless sends marked
// up and escaped as HTML, as text without a tag.
const SUBLINE = 'Aug 26, 2026 · Example Mobile — Synthetic OCR mobiletest result for O\'Brien & "Sons" < GmbH> — Letter · paid'
// The name of the result, as a screen reader reads it.
const RESULT = `${TITLE} ${SUBLINE}`
const FILE = 'Mobile viewer test [P123].pdf'
const START = '/index.php/settings/user'
// What the action of Files asks for the documents similar to a file, and what its dialog says
// when none of them has a further file that the user can open.
const SIMILAR_SEARCH = '/ocs/v2.php/search/providers/paperless_unified_search_documents/search?'
const NO_SIMILAR = 'Paperless found no similar document with a file that you can open.'
const SIMILAR_DIALOG = '#paperless-unified-search-similar'
// What the tab in the sidebar asks, and its element.
const DOCUMENT_ROUTE = /\/apps\/paperless_unified_search\/files\/\d+\/document$/
const TAB = 'paperless-unified-search-document'
// What the tab shows of the document of the file, as the search does.
const FACTS = [['Date', 'Aug 26, 2026'], ['Correspondent', 'Example Mobile'], ['Document type', 'Letter']]
// And of one with everything, once the administrators let it: run.sh checks that the server
// answers so, and this what the browser makes of it.
const COMPLETE = {
	id: 123,
	title: TITLE,
	created: 'Aug 26, 2026',
	correspondent: 'Example Mobile',
	documentType: 'Letter',
	link: 'https://paperless.example.com/documents/123/details',
	archiveNumber: 4711,
	tags: [{ name: 'unpaid', color: '#e31a1c' }, { name: 'tax 2026', color: '#1f78b4' }, { name: 'house', color: '#fdbf6f' }, { name: 'without a color', color: '' }],
	fields: [
		{ name: 'Amount', kind: 'money', value: '1234.50', currency: 'EUR' },
		{ name: 'Paid', kind: 'flag', value: false },
		{ name: 'Portal', kind: 'link', value: 'https://portal.example.com/invoices/a-very-long-address-without-any-break' },
		{ name: 'Related documents', kind: 'documents', value: [{ title: 'Page test 610', file: 1 }, { title: 'Another letter with a title that takes more than one line of the sidebar', file: 2 }] },
	],
	notes: [
		{ text: 'Paid by transfer,\nreference https://portal.example.com/invoices/a-very-long-address-without-any-break', author: 'Alex Example', created: 'Sep 1, 2026' },
		{ text: 'Ask about the meter.', author: '', created: 'Aug 28, 2026' },
	],
}
const ALL_FACTS = [
	...FACTS,
	['Tags', 'unpaid, tax 2026, house, without a color'],
	['Archive serial number', '4711'],
	['Amount', '€1,234.50'],
	['Paid', 'No'],
	['Portal', COMPLETE.fields[2].value],
	['Related documents', COMPLETE.fields[3].value.map(({ title }) => title).join(', ')],
	['Notes', `${COMPLETE.notes[0].text}Alex Example · Sep 1, 2026, ${COMPLETE.notes[1].text}Aug 28, 2026`],
]
// The folder and the note with a link to the document in Paperless, from run.sh.
const NOTES = '/Notes'
const NOTE = 'Phone contract.md'
// A file in the same folder whose document has similar ones with a file of the user, in the
// order in which the mock ranks them: those that run.sh put into the folder Pages.
const PAGE_FILE = 'Page test [P610].pdf'
const SIMILAR_PAGES = [620, 624, 626, 627, 630, 635, 640].map((id) => `Page test ${id}`)

// The sizes of this run, from E2E_FLOW_SIZES, and every size without it.
const RUN = flowSizes(process.env.E2E_FLOW_SIZES)
// A step waits this long, in milliseconds: on a runner of the CI, the three versions of
// Nextcloud and their browsers share four CPUs, and a page of Files takes seconds there.
const TIMEOUT = 60000
// How late the providers of the search come in searchAlways, in milliseconds: well past
// the 300 after the last key at which Nextcloud searches.
const LATE = 3000

async function searchAndOpen(browser, session, size) {
	const started = Date.now()
	const context = await browser.newContext({ storageState: session, locale: 'en-US', ...size.options })
	context.setDefaultTimeout(TIMEOUT)
	const expectNoErrors = watchAppScripts(context)
	const page = await context.newPage()
	// What went wrong in the page, for the error of a step that doesn't come.
	const problems = []
	page.on('pageerror', (error) => problems.push(`Error in the page: ${error.message}`))
	page.on('requestfailed', (request) => {
		// A page that the browser leaves aborts its requests, as it should.
		if (request.failure()?.errorText !== 'net::ERR_ABORTED') {
			problems.push(`Failed request: ${request.url()} (${request.failure()?.errorText})`)
		}
	})
	page.on('response', (response) => {
		if (response.status() >= 500) {
			problems.push(`HTTP ${response.status()}: ${response.url()}`)
		}
	})
	try {
		// The search is in the header of every page. It starts from the personal settings,
		// which load in half the time of Files: the result opens Files anyway, and on a
		// runner of the CI every page of Files costs seconds.
		await page.goto(`${BASE_URL}${START}`, { waitUntil: 'domcontentloaded' })
		await openSearch(page)
		await search(page, (input) => input.fill(TERM))
		await connectedServices(page).click()

		// Only the document that a file of the archive account stands for, of the two that
		// Paperless ranks, read out as its title, then its date and its excerpt as text, as
		// a screen reader reads them. Otherwise the error shows what the group holds.
		const group = resultGroup(page, 'Paperless documents')
		const found = results(group)
		await found.first().waitFor()
		const result = results(group, { name: RESULT, exact: true })
		if (await found.count() !== 1 || await result.count() !== 1) {
			throw new Error(`Paperless documents should hold only the result ${JSON.stringify(RESULT)}, but hold:\n${await group.ariaSnapshot()}`)
		}

		await result.click()
		// The header names the file of the result; drawing the PDF is Nextcloud's own job.
		await waitForViewer(page, FILE, { drawn: false })
		expectNoErrors()
		const seconds = ((Date.now() - started) / 1000).toFixed(1)
		console.log(`Search dialog on a ${size.name}: ${TITLE} with its excerpt among the Paperless documents, opened in the Viewer, in ${seconds} s.`)
	} catch (error) {
		// Where it stopped: the address, what a screen reader finds in the header, and
		// what went wrong in the page.
		const header = await page.locator('#header').ariaSnapshot({ timeout: 5000 }).catch(() => '(none)')
		throw new Error([
			`On a ${size.name}, at ${page.url()}: ${error.message}`,
			`The header holds:\n${header}`,
			...problems,
		].join('\n'), { cause: error })
	} finally {
		await context.close()
	}
}

// The user ticks Always search my Paperless documents in the personal settings, opens
// another page, as a reload does, and finds the result among the Paperless documents
// without the switch Search connected services, which Nextcloud turned off again. The
// user then takes the choice back, for the next runs.
async function searchAlways(browser, session, size) {
	const context = await browser.newContext({ storageState: session, locale: 'en-US', ...size.options })
	context.setDefaultTimeout(TIMEOUT)
	const expectNoErrors = watchAppScripts(context)
	const page = await context.newPage()
	try {
		await page.goto(`${BASE_URL}${PERSONAL}`, { waitUntil: 'domcontentloaded' })
		await page.locator(PERSONAL_SCOPE).waitFor()
		await chooseAlwaysSearch(page, true)
		await page.goto(`${BASE_URL}${START}`, { waitUntil: 'domcontentloaded' })
		// The providers come late, as on a busy server, and no switch starts the search
		// again here: in Nextcloud 33 and 34, a term typed before they came would find
		// nothing, so a step that doesn't wait fails in every run, not in one of many (#223).
		await page.route((url) => url.pathname === SEARCH_PROVIDERS, async (route) => {
			await new Promise((resolve) => setTimeout(resolve, LATE))
			await route.continue()
		})
		await openSearch(page)
		await search(page, (input) => input.fill(TERM))
		await results(resultGroup(page, 'Paperless documents'), { name: RESULT, exact: true }).waitFor()
		expectNoErrors()
		console.log(`Search dialog on a ${size.name} after choosing to always search Paperless: ${TITLE} without the switch.`)
	} catch (error) {
		throw new Error(`On a ${size.name}, with the choice to always search Paperless, at ${page.url()}: ${error.message}`, { cause: error })
	} finally {
		try {
			await page.goto(`${BASE_URL}${PERSONAL}`, { waitUntil: 'domcontentloaded' })
			// Unticks only a stored choice, so that a section that didn't show or a save
			// that failed doesn't turn the cleanup into a timeout that hides the error.
			const box = page.locator(ALWAYS_SEARCH)
			if (await box.isVisible() && await box.isChecked()) {
				await chooseAlwaysSearch(page, false)
			}
		} finally {
			await context.close()
		}
	}
}

// Opens Find similar documents in Paperless from the menu of a file in the folder that Files
// shows, and waits for the answer of the search of Nextcloud, which the dialog of the app
// asks for the term. Returns the dialog.
async function openSimilar(page, file, term) {
	const row = page.locator(`[data-cy-files-list-row-name=${JSON.stringify(file)}]`)
	await row.waitFor()
	const answer = page.waitForResponse((response) => response.url().includes(SIMILAR_SEARCH))
	// When a click below fails, the page closes, which fails this as well: its error, which
	// nothing would wait for, must not end the process before the one of the click is shown.
	answer.catch(() => {})
	await row.locator('[data-cy-files-list-row-actions] button[aria-haspopup="menu"]').click()
	// Nextcloud 33 leaves the menu of another file, hidden, in the page once it was open.
	await page.locator('[data-cy-files-list-row-action="paperless_unified_search-similar"] button').filter({ visible: true }).click()
	const dialog = page.getByRole('dialog', { name: `Documents similar to ${file}`, exact: true })
	await dialog.waitFor()
	const response = await answer
	const asked = new URL(response.url()).searchParams.get('term')
	if (response.status() !== 200 || asked !== term) {
		throw new Error(`The dialog asked the search for ${JSON.stringify(asked)} and got HTTP ${response.status()}.`)
	}
	return dialog
}

// The user opens the menu of the file of a document in Files and finds the documents similar
// to it (#411): the dialog of the app asks the search of Nextcloud for like:123 and says that
// none of them has a further file of the user, and for the file of document 610 it lists
// those that have one, each as a link to its file. run.sh checks that the search reached
// Paperless with more_like_id=123.
async function findSimilar(browser, session, size) {
	const context = await browser.newContext({ storageState: session, locale: 'en-US', ...size.options })
	context.setDefaultTimeout(TIMEOUT)
	const expectNoErrors = watchAppScripts(context)
	const page = await context.newPage()
	try {
		await page.goto(filesFolder('/Documents'), { waitUntil: 'domcontentloaded' })
		const empty = await openSimilar(page, FILE, 'like:123')
		await empty.getByRole('status').filter({ hasText: NO_SIMILAR }).waitFor()
		await empty.getByRole('button', { name: 'Close', exact: true }).click()
		await empty.waitFor({ state: 'detached' })

		const dialog = await openSimilar(page, PAGE_FILE, 'like:610')
		const links = dialog.getByRole('list').getByRole('link')
		await links.first().waitFor()
		const found = await links.evaluateAll((elements) => elements.map((link) => ({
			title: link.querySelector('[class$="__title"]').textContent,
			address: link.href,
		})))
		const files = new Set(found.map(({ address }) => address).filter((address) => /\/f\/\d+$/.test(address)))
		if (JSON.stringify(found.map(({ title }) => title)) !== JSON.stringify(SIMILAR_PAGES) || files.size !== found.length) {
			throw new Error(`The dialog should link the files of ${SIMILAR_PAGES.join(', ')}, but holds:\n${JSON.stringify(found, null, 2)}`)
		}
		let failing = 0
		for (const theme of THEMES) {
			await page.emulateMedia({ colorScheme: theme })
			failing += await seriousViolations(page, SIMILAR_DIALOG, theme, `similar documents in Files on a ${size.name}`)
		}
		if (failing > 0) {
			throw new Error(`axe-core found ${failing} serious or critical violation(s) of WCAG 2.1 AA in the dialog.`)
		}
		// With the keyboard: Enter opens the file of the result, not the one that Files marks as
		// the active one, which its shortcut for the same key opened before.
		const [, id] = found[0].address.match(/\/f\/(\d+)$/)
		await links.first().press('Enter')
		await page.waitForURL((address) => address.pathname.endsWith(`/files/files/${id}`))
		expectNoErrors()
		console.log(`Files on a ${size.name}: Find similar documents in Paperless lists ${found.length} documents similar to ${PAGE_FILE}, and says that none is similar to ${FILE}.`)
	} catch (error) {
		throw new Error(`On a ${size.name}, in Files, at ${page.url()}: ${error.message}`, { cause: error })
	} finally {
		await context.close()
	}
}

// The names and the values that the tab shows, as text; a list with commas.
const factsOf = (tab) => tab.evaluate((element) => [...element.querySelectorAll('dl > div')].map((fact) => {
	const items = [...fact.querySelectorAll('li')]
	return [fact.querySelector('dt').textContent, items.length > 0 ? items.map((item) => item.textContent).join(', ') : fact.querySelector('dd').textContent]
}))

// The user opens the details of the file of a document and reads in the tab Paperless what
// Paperless knows about it: nothing is asked before the tab is open, and the similar documents
// open with Enter in the dialog of findSimilar(), which gives the focus back. Then the tab with everything
// and the one of a Paperless that is away, whose answers the page gets from here, each in both
// themes and without anything that sticks out of the sidebar.
async function readInSidebar(browser, session, size) {
	const context = await browser.newContext({ storageState: session, locale: 'en-US', ...size.options })
	context.setDefaultTimeout(TIMEOUT)
	const expectNoErrors = watchAppScripts(context)
	const page = await context.newPage()
	const asked = []
	page.on('request', (request) => {
		if (DOCUMENT_ROUTE.test(request.url())) {
			asked.push(request.url())
		}
	})
	// The tab, as the light DOM has it: some tabs of Nextcloud name themselves as their own
	// shadow root, in which the selectors of Playwright and axe-core would go round forever.
	const tab = page.locator(`css:light=${TAB}`)
	const openTab = async () => {
		await page.goto(filesFolder('/Documents'), { waitUntil: 'domcontentloaded' })
		const row = page.locator(`[data-cy-files-list-row-name=${JSON.stringify(FILE)}]`)
		await row.locator('[data-cy-files-list-row-actions] button[aria-haspopup="menu"]').click()
		await page.locator('[data-cy-files-list-row-action="details"] button').filter({ visible: true }).click()
		const button = page.locator('css:light=[data-cy-sidebar] [role="tab"]').filter({ hasText: 'Paperless' })
		await button.waitFor()
		return button
	}
	// Takes the other tabs out of the page, for the reason above, then checks this one.
	const violations = async (what) => {
		await page.evaluate(() => [...document.querySelectorAll('*')].filter((element) => element.shadowRoot === element).forEach((element) => element.remove()))
		const wide = await tab.evaluate((element) => element.scrollWidth - element.clientWidth)
		if (wide > 0) {
			throw new Error(`${what} is ${wide} pixels wider than the sidebar.`)
		}
		let failing = 0
		for (const theme of THEMES) {
			await page.emulateMedia({ colorScheme: theme })
			failing += await seriousViolations(page, TAB, theme, `${what} in the sidebar on a ${size.name}`)
		}
		return failing
	}
	const expectFacts = async (expected) => {
		await tab.locator('css:light=dl').waitFor()
		const facts = await factsOf(tab)
		if (JSON.stringify(facts) !== JSON.stringify(expected)) {
			throw new Error(`The tab should show ${JSON.stringify(expected)}, but shows ${JSON.stringify(facts)}.`)
		}
	}
	try {
		const button = await openTab()
		if (asked.length > 0) {
			throw new Error(`The sidebar asked for the document before anyone opened the tab: ${asked.join(', ')}`)
		}
		await button.click()
		await expectFacts(FACTS)
		const title = await tab.locator('css:light=h3').textContent()
		if (title !== TITLE || asked.length !== 1) {
			throw new Error(`The tab shows the title ${JSON.stringify(title)} after ${asked.length} request(s).`)
		}
		let failing = await violations('the document of a file')
		const similar = tab.getByRole('button', { name: 'Find similar documents', exact: true })
		await similar.press('Enter')
		const dialog = page.getByRole('dialog', { name: `Documents similar to ${FILE}`, exact: true })
		await dialog.getByRole('status').filter({ hasText: NO_SIMILAR }).waitFor()
		await page.keyboard.press('Escape')
		await dialog.waitFor({ state: 'detached' })
		if (!await similar.evaluate((element) => element === document.activeElement)) {
			throw new Error('The dialog of the similar documents doesn\'t give the focus back to the tab.')
		}

		let answer = { state: 'document', document: COMPLETE }
		await page.route(DOCUMENT_ROUTE, (route) => route.fulfill({ json: answer }))
		await (await openTab()).click()
		await expectFacts(ALL_FACTS)
		failing += await violations('everything about the document')
		const link = await tab.getByRole('link', { name: 'Open in Paperless', exact: true }).getAttribute('href')
		if (link !== COMPLETE.link) {
			throw new Error(`The tab links ${link}.`)
		}

		answer = { state: 'away' }
		await (await openTab()).click()
		await tab.locator('css:light=[role="status"]').filter({ hasText: 'Paperless can\'t be reached right now.' }).waitFor()
		failing += await violations('a Paperless that is away')
		answer = { state: 'none' }
		await tab.getByRole('button', { name: 'Try again', exact: true }).click()
		await tab.locator('css:light=[role="status"]').filter({ hasText: 'This file stands for no Paperless document that you can see.' }).waitFor()
		if (failing > 0) {
			throw new Error(`axe-core found ${failing} serious or critical violation(s) of WCAG 2.1 AA in the tab.`)
		}
		expectNoErrors()
		console.log(`Sidebar of Files on a ${size.name}: the tab Paperless asks once it is open and shows ${TITLE}, everything with the choice for it, and a Paperless that is away.`)
	} catch (error) {
		throw new Error(`On a ${size.name}, in the sidebar of Files, at ${page.url()}: ${error.message}`, { cause: error })
	} finally {
		await context.close()
	}
}

// A note in Text, which run.sh wrote, holds a link to the document in Paperless that somebody
// pasted, with its preview: the preview has what the search shows of the document and leads to
// its file in Nextcloud.
async function previewLink(browser, session, size) {
	const context = await browser.newContext({ storageState: session, locale: 'en-US', ...size.options })
	context.setDefaultTimeout(TIMEOUT)
	const expectNoErrors = watchAppScripts(context)
	const page = await context.newPage()
	try {
		await page.goto(filesFolder(NOTES), { waitUntil: 'domcontentloaded' })
		await page.locator(`[data-cy-files-list-row-name=${JSON.stringify(NOTE)}] [data-cy-files-list-row-name-link]`).click()
		const preview = page.locator('a.widget-default').filter({ hasText: TITLE })
		// Nextcloud hides the line below the title where the preview is narrow, as on a phone.
		await preview.getByText(FACTS.map(([, value]) => value).join(' · '), { exact: true }).waitFor({ state: 'attached' })
		const address = await preview.getAttribute('href')
		if (!/^https?:\/\/[^/]+\/(index\.php\/)?f\/\d+$/.test(address)) {
			throw new Error(`The preview of the link leads to ${address}, not to a file of Nextcloud.`)
		}
		expectNoErrors()
		console.log(`Text on a ${size.name}: the preview of a link to a document in Paperless shows ${TITLE} and leads to its file.`)
	} catch (error) {
		throw new Error(`On a ${size.name}, in a note with a link to Paperless, at ${page.url()}: ${error.message}`, { cause: error })
	} finally {
		await context.close()
	}
}

// The user saves two searches and a repeat in the personal settings, finds them as the
// server keeps them after the page loads again, and takes them back, for the next runs.
async function saveSearchesInSettings(browser, session, size) {
	const context = await browser.newContext({ storageState: session, locale: 'en-US', ...size.options })
	context.setDefaultTimeout(TIMEOUT)
	const expectNoErrors = watchAppScripts(context)
	const page = await context.newPage()
	try {
		await page.goto(`${BASE_URL}${PERSONAL}`, { waitUntil: 'domcontentloaded' })
		await saveSearches(page, 'tag:unpaid\n\ncorrespondent:"tax office"\ntag:unpaid')
		await page.goto(`${BASE_URL}${PERSONAL}`, { waitUntil: 'domcontentloaded' })
		const saved = await page.locator(SAVED_SEARCHES).inputValue()
		if (saved !== 'tag:unpaid\ncorrespondent:"tax office"') {
			throw new Error(`The personal settings show the searches ${JSON.stringify(saved)}.`)
		}
		await saveSearches(page, '')
		expectNoErrors()
		console.log(`Personal settings on a ${size.name}: the saved searches of the notifications stay as the server keeps them.`)
	} catch (error) {
		throw new Error(`On a ${size.name}, with saved searches, at ${page.url()}: ${error.message}`, { cause: error })
	} finally {
		await context.close()
	}
}

// The user keeps two searches as lists on the dashboard: they add the second one with the
// keyboard, read below each what it finds, find both as the server keeps them, and remove the
// first, whose place the second takes. Last, they take the lists back, for the next runs.
async function listSearches(browser, session, size) {
	const context = await browser.newContext({ storageState: session, locale: 'en-US', ...size.options })
	context.setDefaultTimeout(TIMEOUT)
	const expectNoErrors = watchAppScripts(context)
	const page = await context.newPage()
	const section = page.locator(PERSONAL_SCOPE)
	const list = (number) => section.getByRole('group', { name: `List ${number}`, exact: true })
	const search = (number) => list(number).getByLabel('Search', { exact: true })
	const save = async (message) => {
		await page.locator(SAVE_LISTS).click()
		await page.locator(LISTS_STATUS).filter({ hasText: message }).waitFor()
	}
	const expectSearches = async (...expected) => {
		const shown = await section.getByRole('group').evaluateAll((lists) => lists.map((each) => each.querySelector('input').value))
		if (JSON.stringify(shown) !== JSON.stringify(expected)) {
			throw new Error(`The personal settings show the lists ${JSON.stringify(shown)}, not ${JSON.stringify(expected)}.`)
		}
	}
	try {
		await page.goto(`${BASE_URL}${PERSONAL}`, { waitUntil: 'domcontentloaded' })
		await search(1).fill('mobiletest')
		await list(1).getByLabel('Title of the list').fill('Letters')
		await section.getByRole('button', { name: 'Add a list' }).press('Enter')
		// The new list has the focus in its search.
		await page.keyboard.type('tag:paid')
		await save('Saved. Your dashboard shows each list once you add it there with “Customize”.')
		for (const number of [1, 2]) {
			await list(number).getByText(`It finds, for example: ${TITLE}`).waitFor()
		}

		await page.goto(`${BASE_URL}${PERSONAL}`, { waitUntil: 'domcontentloaded' })
		await expectSearches('mobiletest', 'tag:paid')
		await list(1).getByRole('button', { name: 'Remove this list' }).click()
		await expectSearches('tag:paid')
		await save('Saved. Your dashboard shows each list')
		await search(1).fill('')
		await save('Saved. Your dashboard lists no search of yours.')
		expectNoErrors()
		console.log(`Personal settings on a ${size.name}: two searches as lists on the dashboard, each with what it finds, and one of them removed again.`)
	} catch (error) {
		throw new Error(`On a ${size.name}, with the lists on the dashboard, at ${page.url()}: ${error.message}`, { cause: error })
	} finally {
		await context.close()
	}
}

const browser = await chromium.launch()
try {
	const session = await signIn(browser, USER)
	// One size after the other, each in a context of its own, as two devices of the
	// user. Both at once would take no less time on the CPUs of the CI, and the first
	// visits of the personal settings at once race in Nextcloud to store the profile of
	// the user: one of them fails with HTTP 500 (UNIQUE constraint of oc_profile_config).
	for (const size of SIZES) {
		if (RUN.includes(size)) {
			await searchAndOpen(browser, session, size)
		} else {
			console.log(`Search dialog on a ${size.name}: left out, as E2E_FLOW_SIZES is ${JSON.stringify(process.env.E2E_FLOW_SIZES)}.`)
		}
	}
	// Once, on the first size of the run: the choice takes no other path on a phone.
	await searchAlways(browser, session, RUN[0])
	await saveSearchesInSettings(browser, session, RUN[0])
	await listSearches(browser, session, RUN[0])
	await findSimilar(browser, session, RUN[0])
	await previewLink(browser, session, RUN[0])
	for (const size of RUN) {
		await readInSidebar(browser, session, size)
	}
} finally {
	await browser.close()
}
