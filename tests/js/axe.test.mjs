/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// seriousViolations of tests/e2e/axe.mjs, the check of the accessibility in the browser,
// with a stand-in for the page and for axe-core: what it counts, and that it fails where a
// result without violations would say nothing.

import assert from 'node:assert/strict'
import { mock, test } from 'node:test'
import { seriousViolations, showTheme } from '../e2e/axe.mjs'

const CONTRAST = { id: 'color-contrast' }
const violation = (impact) => ({
	id: `rule-${impact}`,
	impact,
	help: 'Help',
	helpUrl: 'https://example.com/rule',
	nodes: [{ target: ['#field'], html: '<input>', failureSummary: 'Fix it:\nlabel it' }],
})

// A page with this background, on which axe-core finds these results. It notes what the
// check runs in it.
function page({ background = 'rgb(255, 255, 255)', violations = [], passes = [CONTRAST] } = {}) {
	const ran = []
	return {
		ran,
		async evaluate(code, argument) {
			ran.push(typeof code === 'string' ? code : argument?.scope ?? 'theme')
			return [background, undefined, { violations, passes }][ran.length - 1]
		},
	}
}

async function check(target, theme = 'light') {
	const log = mock.method(console, 'log', () => {})
	try {
		return { failing: await seriousViolations(target, '#scope', theme, 'a page', () => 'axe-core'), lines: log.mock.calls.map((call) => call.arguments[0]) }
	} finally {
		log.mock.restore()
	}
}

test('counts the serious and critical violations and lists each', async function() {
	const target = page({ violations: ['minor', 'moderate', 'serious', 'critical'].map(violation) })
	const { failing, lines } = await check(target)
	assert.equal(failing, 2)
	assert.deepEqual(target.ran, ['theme', 'axe-core', '#scope'])
	assert.equal(lines[0], 'axe-core, a page, light theme: 1 rule(s) passed, 4 violated, 2 of them serious or critical')
	assert.equal(lines.filter((line) => line.startsWith('  minor rule-minor: Help')).length, 1)
	assert.ok(lines.includes('      Fix it:\n      label it'))
})

test('passes a page without violations', async function() {
	assert.equal((await check(page())).failing, 0)
	assert.equal((await check(page({ background: 'rgb(23, 23, 23)' }), 'dark')).failing, 0)
})

test('fails when Nextcloud draws the other theme', async function() {
	await assert.rejects(check(page(), 'dark'), /background rgb\(255, 255, 255\), which is not the one of the dark theme/)
	await assert.rejects(check(page({ background: 'rgb(23, 23, 23)' })), /not the one of the light theme/)
	await assert.rejects(check(page({ background: '' }), 'dark'), /not the one of the dark theme/)
	await assert.rejects(check(page({ background: '' })), /not the one of the light theme/)
})

test('shows an open page in another theme, and waits for the colours that fade', async function() {
	const did = []
	await showTheme({
		async emulateMedia(media) {
			did.push(media)
		},
		async evaluate(code) {
			did.push(/getAnimations.*CSSTransition.*finished/s.test(code) ? 'waited' : code)
		},
	}, 'dark')
	assert.deepEqual(did, [{ colorScheme: 'dark' }, 'waited'])
})

test('fails when axe-core had no text to judge', async function() {
	await assert.rejects(check(page({ passes: [{ id: 'aria-roles' }] })), /judged the contrast of no text in #scope/)
	assert.equal((await check(page({ passes: [], violations: [{ ...violation('serious'), ...CONTRAST }] }))).failing, 1)
})
