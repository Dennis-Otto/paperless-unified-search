// SPDX-FileCopyrightText: 2026 Dennis Otto
// SPDX-License-Identifier: AGPL-3.0-or-later

// axe-core on a part of a page of Nextcloud, for accessibility.mjs and flow.mjs: it checks
// the part against WCAG 2.1 at levels A and AA, prints what it found, and returns how many
// violations are serious or critical, which fail the checks; the others are listed. A page
// without violations says nothing when axe-core had nothing to judge, or when Nextcloud
// drew its light theme in both rounds, so both fail as well.

import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'

const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']
const FAILING = new Set(['serious', 'critical'])
export const THEMES = ['light', 'dark']

// Fails unless the page has the background of the theme, light or dark, which Nextcloud
// takes from the browser as long as the user picks no theme.
async function expectTheme(page, theme) {
	const background = await page.evaluate(() => {
		const probe = document.createElement('span')
		probe.style.backgroundColor = 'var(--color-main-background)'
		document.body.append(probe)
		const colour = getComputedStyle(probe).backgroundColor
		probe.remove()
		return colour
	})
	const channels = (background.match(/[\d.]+/g) ?? []).slice(0, 3).map(Number)
	const brightness = channels.reduce((sum, channel) => sum + channel, 0) / channels.length
	if (!(theme === 'dark' ? brightness < 128 : brightness >= 128)) {
		throw new Error(`The page has the background ${background}, which is not the one of the ${theme} theme of Nextcloud.`)
	}
}

// Shows the open page in the theme, light or dark, and waits until its colours have changed
// over: Nextcloud fades some of them, and axe-core would judge the contrast halfway.
export async function showTheme(page, theme) {
	await page.emulateMedia({ colorScheme: theme })
	await page.evaluate(() => Promise.allSettled(document.getAnimations()
		.filter((animation) => animation instanceof CSSTransition)
		.map((transition) => transition.finished)).then(() => {}))
}

// The script of axe-core, which defines window.axe in a page.
const axeCore = () => readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8')

// Checks the element with the selector `scope` of the page in the theme, and prints the
// result under the name `what`. tests/js/axe.test.mjs, which has no package of the
// browser, gives it another script.
export async function seriousViolations(page, scope, theme, what, script = axeCore) {
	await expectTheme(page, theme)
	await page.evaluate(script())
	const { violations, passes } = await page.evaluate(
		({ scope, tags }) => window.axe.run(scope, {
			runOnly: { type: 'tag', values: tags },
			resultTypes: ['violations'],
		}),
		{ scope, tags: WCAG_TAGS },
	)
	if (![...passes, ...violations].some((rule) => rule.id === 'color-contrast')) {
		throw new Error(`axe-core judged the contrast of no text in ${scope}, so its answer says nothing about ${what}.`)
	}
	const failing = violations.filter((violation) => FAILING.has(violation.impact))
	console.log(`axe-core, ${what}, ${theme} theme: ${passes.length} rule(s) passed, ${violations.length} violated, ${failing.length} of them serious or critical`)
	for (const violation of violations) {
		console.log(`  ${violation.impact} ${violation.id}: ${violation.help} (${violation.helpUrl})`)
		for (const node of violation.nodes) {
			console.log(`    ${node.target.join(' ')}`)
			console.log(`      ${node.html}`)
			console.log(`      ${node.failureSummary.replaceAll('\n', '\n      ')}`)
		}
	}
	return failing.length
}
