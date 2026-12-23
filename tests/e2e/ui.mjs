// SPDX-FileCopyrightText: 2026 Dennis Otto
// SPDX-License-Identifier: AGPL-3.0-or-later

// The steps through the pages of Nextcloud that the checks in the browser (flow.mjs,
// accessibility.mjs, settings.mjs) and the screenshots of the README (screenshots.mjs)
// share: signing in, the unified search with the results of Paperless, the Viewer that a
// result opens, the messages of the settings page of the app, and the choice of a user
// to include Paperless in every search of their own. Each step waits for
// what a person would see before going on, and finds it by its role and name, as a
// screen reader does, in every supported version of Nextcloud: Nextcloud 33 and 34
// search in a dialog that a button of the header opens, and Nextcloud 35 in a field of
// the header, with the results below it.
//
// Only scripts/screenshots.sh runs screenshots.mjs, for the visual check, the screenshot
// bot and, with --demo, the weekly run of the demo, and some steps here serve only it:
// search() with a group, searchConnectedServices(), paperlessResult(), the drawn PDF of
// waitForViewer() and openInViewer(). After a change here, run
// `bash scripts/screenshots.sh` once and see that it still takes every picture;
// `git checkout screenshots/` drops the pictures again if they shouldn't change.

export const BASE_URL = process.env.E2E_BASE_URL ?? 'http://nextcloud'
export const PASSWORD = process.env.E2E_PASSWORD ?? 'e2e-only-password'

// The address of a folder in Files, such as "/Documents", as Nextcloud itself links to it:
// without index.php, as the image of Nextcloud for Apache turns on its pretty URLs. Files of
// Nextcloud 36, on Vue Router 4, takes the address without index.php as the base of its
// router and shows no list at all at one with index.php (#469); the versions before it show
// the folder at both.
export function filesFolder(dir) {
	return `${BASE_URL}/apps/files/files?dir=${dir.split('/').map(encodeURIComponent).join('/')}`
}

// Signs in through the login form, as a person does, and returns the session for the
// contexts of the pages that follow. Nextcloud keeps the time zone of the browser that
// signs in as the user's, in which the server writes times, such as those of the
// problems of the search; options of the context, such as timezoneId, choose it.
export async function signIn(browser, user, options = {}) {
	const context = await browser.newContext({ locale: 'en-US', ...options })
	try {
		const page = await context.newPage()
		await page.goto(`${BASE_URL}/index.php/login`)
		await page.locator('input[name="user"]').fill(user)
		await page.locator('input[name="password"]').fill(PASSWORD)
		await page.locator('input[name="password"]').press('Enter')
		// The answer to the login carries the cookies of the session; the page after it
		// needn't load.
		await page.waitForURL((url) => !url.pathname.endsWith('/login'), { waitUntil: 'commit' })
		return await context.storageState()
	} finally {
		await context.close()
	}
}

// A script of the app in the address of a frame of a trace, in custom_apps/ or elsewhere.
const APP_SCRIPT = /\/paperless_unified_search\/js\//

// Notes the errors that the scripts of the app throw in the pages of a context and nothing
// catches, such as a TypeError in a listener of settings.js: the page shows none of them,
// and what it still does right would hide them. The returned function fails with those so
// far. An error of a script of Nextcloud alone isn't the app's.
export function watchAppScripts(context) {
	const errors = []
	context.on('weberror', (webError) => {
		const trace = String(webError.error()?.stack ?? webError.error())
		if (APP_SCRIPT.test(trace)) {
			errors.push(trace)
		}
	})
	return () => {
		if (errors.length > 0) {
			throw new Error(`A script of the app threw ${errors.length} error(s) that nothing caught:\n${errors.join('\n')}`)
		}
	}
}

const escapeRegExp = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

// The names of the search in the header: the button of Nextcloud 33, the button of
// Nextcloud 34, and the field of Nextcloud 35, a button on a phone.
const SEARCH = /^(Unified search|Search apps, files, tags, messages|Apps, files, messages, and more)/

// What opens the search in the header of Nextcloud.
const searchButton = (page) => {
	const header = page.locator('#header')
	return header.getByRole('button', { name: SEARCH }).or(header.getByRole('combobox', { name: SEARCH }))
}

// What the search asks Nextcloud for when it first opens on a page, and needs to search:
// its providers, and the contacts of its filter People.
export const SEARCH_PROVIDERS = '/ocs/v2.php/search/providers'
const SEARCH_CONTACTS = '/contactsmenu/contacts'

// Opens the search with click(), a plain click by default, and waits until it can
// search, which a person can't see. A button opens a search that asks for what it needs
// at once, and Nextcloud 33 and 34 search 300 milliseconds after the last key among the
// providers that they know by then: without them, as on a busy server, they search
// nothing, not even Files, and don't try again until the term or the switch changes
// (#223). The field of Nextcloud 35 asks with the first key, and searches once the
// answers come, so nothing has to wait for them. The search asks only when it first
// opens on a page, so a page opens it this way once.
export async function openSearch(page, click = (button) => button.click()) {
	const opener = searchButton(page)
	await opener.waitFor()
	if (await page.locator('#header').getByRole('combobox', { name: SEARCH }).isVisible()) {
		await click(opener)
		return
	}
	const answer = (path) => page.waitForResponse((response) => new URL(response.url()).pathname.endsWith(path))
		.catch((error) => {
			throw new Error(`No answer to ${path}: ${error.message}`, { cause: error })
		})
	const [answers] = await Promise.all([
		Promise.all([answer(SEARCH_PROVIDERS), answer(SEARCH_CONTACTS)]),
		click(opener),
	])
	await Promise.all(answers.map((response) => response.finished()))
}

// The field of the open search, into which the term goes.
export const searchField = (page) => page.getByRole('textbox', { name: SEARCH })
	.or(page.getByRole('combobox', { name: SEARCH }))
	.or(page.getByRole('searchbox', { name: SEARCH }))

// What adds the connected services, Paperless among them, to the search: the switch of
// Nextcloud 33 and 34, and the button of Nextcloud 35.
export const connectedServices = (page) => page.getByText('Search connected services', { exact: true })
	.or(page.getByRole('button', { name: 'More from connected services' }))

// The name of the results of one provider of the search: Nextcloud 35.0.3 names the list
// of a provider whose app can show more of them by its button, "More from Files", the
// other versions and providers by the provider alone, such as "Paperless documents".
export const groupName = (name) => new RegExp(`^(?:More from )?${escapeRegExp(name)}$`)

// The results of one provider of the search, such as Files or Paperless documents.
export const resultGroup = (page, name) => page.getByRole('list', { name: groupName(name) })
	.or(page.getByRole('listbox', { name: groupName(name) }))

// The results in a group of the search, those with the options of getByRole, such as
// their name. Up to Nextcloud 35.0.4, each result is a link, in Nextcloud 35 inside an
// option of the list box of its group. Nextcloud 35.0.5 and 36 took that link out, as
// a screen reader can't reach a link inside an option (#578): the option is the result,
// and a click on it opens the file. On a phone, whose group is a plain list, each result
// is still a link. An option with a link in it is left out, so that a result counts once.
export const results = (group, options = {}) => group.getByRole('link', options)
	.or(group.getByRole('option', options).filter({ hasNot: group.page().getByRole('link') }))

// A result of Paperless starts with the title of its document; one of the files starts
// with the name of the file, to which Paperless Sync adds the date in front.
export const paperlessResult = (page, title) => results(resultGroup(page, 'Paperless documents'), {
	name: new RegExp(`^${escapeRegExp(title)} `),
})

// Types into the open search with typing() and, when given, waits for the results of
// the group, such as Files.
export async function search(page, typing, group) {
	const field = searchField(page)
	await field.waitFor()
	await typing(field)
	if (group) {
		await resultGroup(page, group).waitFor()
	}
}

// Adds the connected services to the search, among them Paperless unless the
// administrator trusts it, and waits for the result of the document with the title.
export async function searchConnectedServices(page, title) {
	await connectedServices(page).click()
	await paperlessResult(page, title).waitFor()
}

// Waits for the Viewer of Nextcloud, which a click on a result opens, with the file of
// the name in its header and, unless drawn is false, the first page of the PDF drawn,
// which a picture needs and a check doesn't: drawing it takes Chromium seconds.
export async function waitForViewer(page, name, { drawn = true } = {}) {
	await page.waitForURL((url) => url.pathname.includes('/apps/files/'))
	if (drawn) {
		await page.frameLocator('iframe').locator('.page[data-loaded="true"]').first().waitFor({ timeout: 30000 })
	}
	await page.locator('.modal-header').getByText(name).waitFor()
}

// Opens a file in the Viewer with open, such as a click on its result, for a picture,
// and waits until the first page of the PDF is drawn, with the clock of the page
// standing still from before the click on; its timers keep running. The viewer of PDF
// files (PDF.js) draws a page in slices of 15 milliseconds by Date.now(), and Chromium
// draws the letters after the end of a slice a shade lighter or darker at some of
// their edges than in one go. How far the first slice gets depends on the speed of the
// machine, so on a runner the picture of the same page changed from run to run, from
// a different line on. With the clock standing still, the viewer draws each page in
// one slice, the same pixels in every run. The clock stays still for the rest of the
// browser context, also after a new navigation, so take the picture and close the
// context afterwards: a debounce by Date.now(), such as that of the search, never fires.
export async function openInViewer(page, open, name) {
	await page.clock.setFixedTime(await page.evaluate(() => Date.now()))
	await open()
	await waitForViewer(page, name)
}

// The administration settings of the app, and the element that holds its markup.
export const SETTINGS = '/index.php/settings/admin/paperless_unified_search'
export const SETTINGS_SCOPE = '#paperless-unified-search-settings'
export const STATUS = '#paperless-unified-search-status'

// What keeps the kind of a message of the settings page from resting on its colour
// alone (WCAG 1.4.1): the colour that the theme of Nextcloud has for that kind, which
// Nextcloud's grey for the paragraphs of a section must not win over, and an icon in
// front. The problems found, empty when there are none.
async function lookProblems(locator, kind) {
	const look = await locator.evaluate((element, kind) => {
		const probe = document.createElement('span')
		probe.style.color = `var(--color-${kind}-text)`
		element.parentElement.append(probe)
		const expectedColour = getComputedStyle(probe).color
		probe.remove()
		return {
			colour: getComputedStyle(element).color,
			expectedColour,
			icon: getComputedStyle(element, '::before').maskImage,
		}
	}, kind)
	return [
		look.colour === look.expectedColour ? '' : `the colour ${look.colour} instead of ${look.expectedColour}, the one of ${kind} in the theme`,
		look.icon.startsWith('url(') ? '' : `no icon but ${JSON.stringify(look.icon)}`,
	].filter(Boolean)
}

// The section Paperless of the personal settings, its checkbox Always search my
// Paperless documents, the message after a change, and that message for each choice.
export const PERSONAL = '/index.php/settings/user/paperless_unified_search'
export const PERSONAL_SCOPE = '#paperless-unified-search-personal'
export const ALWAYS_SEARCH = '#paperless-unified-search-personal-always-search'
export const PERSONAL_STATUS = '#paperless-unified-search-personal-status'
export const ALWAYS_SEARCH_SAVED = {
	true: 'Saved. Your searches include Paperless from the next page that you open.',
	// The name of the switch, or of the button that Nextcloud 35 has in its place.
	false: /^Saved\. From the next page that you open, your searches include Paperless only with “(Search|More from) connected services”\.$/,
}

// The page of the connected accounts, to which the search of Nextcloud 35 leads, with the
// same checkbox.
export const CONNECTED_ACCOUNTS = '/index.php/settings/user/connected-accounts'

// Waits until the settings page of the administrators says how the search stands: Paperless
// was asked once the page had loaded.
export async function stateAtAGlance(page) {
	await page.locator('#paperless-unified-search-state-connection:not(.paperless-unified-search-state__part--pending)').waitFor()
	return await page.locator(SETTINGS_SCOPE).evaluate((root) => [...root.querySelectorAll('.paperless-unified-search-state__part')]
		.filter((part) => !part.hidden)
		.map((part) => `${part.className.split('__part--')[1]}: ${part.querySelector('span').textContent}`))
}

// The part of the section about the notifications: the searches of the user, the button
// that saves them, and the message after it.
export const SAVED_SEARCHES = '#paperless-unified-search-personal-terms'
export const SAVE_SEARCHES = '#paperless-unified-search-personal-alerts-save'
export const SAVED_SEARCHES_STATUS = '#paperless-unified-search-personal-alerts-status'

// The part of the section about the lists on the dashboard: the button that saves them, the
// one that adds a list, and the message after a save.
export const SAVE_LISTS = '#paperless-unified-search-personal-dashboard-save'
export const ADD_LIST = '#paperless-unified-search-personal-dashboard-add'
export const LISTS_STATUS = '#paperless-unified-search-personal-dashboard-status'

// Saves the searches in the personal settings that the page shows, one per line, and
// waits for the message that says what that means.
export async function saveSearches(page, searches) {
	await page.locator(SAVED_SEARCHES).fill(searches)
	await page.locator(SAVE_SEARCHES).click()
	await page.locator(SAVED_SEARCHES_STATUS).filter({
		hasText: searches.trim() === ''
			? 'Saved. You get no notifications about new documents.'
			: 'Saved. You get a notification about the next new documents.',
	}).waitFor()
}

// Ticks or unticks Always search my Paperless documents in the personal settings that
// the page shows, and waits for the message that the choice is saved.
export async function chooseAlwaysSearch(page, always) {
	await page.locator(ALWAYS_SEARCH).setChecked(always)
	await page.locator(PERSONAL_STATUS).filter({ hasText: ALWAYS_SEARCH_SAVED[always] }).waitFor()
}

// Checks the message of a settings page after an action, by default the one of the
// administration settings: its text and its kind, success or error, in the colour of
// that kind and with its icon.
export async function expectStatus(page, text, kind, selector = STATUS) {
	const locator = page.locator(selector)
	const status = await locator.evaluate((element) => ({
		text: element.textContent,
		kinds: [...element.classList].filter((name) => name.startsWith('paperless-unified-search-status--')),
	}))
	const problems = [
		status.text === text ? '' : `the text ${JSON.stringify(status.text)} instead of ${JSON.stringify(text)}`,
		status.kinds.join(' ') === `paperless-unified-search-status--${kind}` ? '' : `the classes ${JSON.stringify(status.kinds)} instead of the one of ${kind}`,
		...await lookProblems(locator, kind),
	].filter(Boolean)
	if (problems.length > 0) {
		throw new Error(`The message of the settings page has ${problems.join(', ')}.`)
	}
}

// Checks a warning below a field of the settings page, such as the one about an archive
// account that doesn't exist: its text, in the colour of an error and with its icon.
export async function expectWarning(page, selector, text) {
	const locator = page.locator(selector)
	const actual = await locator.textContent()
	const problems = [
		actual === text ? '' : `the text ${JSON.stringify(actual)} instead of ${JSON.stringify(text)}`,
		...await lookProblems(locator, 'error'),
	].filter(Boolean)
	if (problems.length > 0) {
		throw new Error(`The warning ${selector} of the settings page has ${problems.join(', ')}.`)
	}
}
