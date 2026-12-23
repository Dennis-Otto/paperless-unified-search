/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// The section Paperless of the personal settings: whether every search of the user
// includes Paperless, without the switch Search connected services, the search whose
// documents the dashboard of the user lists, and what the user wants to be notified about.
// The checkbox of the search stores the choice as soon as it changes, as the personal
// settings of Nextcloud do; the searches, which take some typing, go with their buttons.
(function() {
	'use strict'

	// The translation of Nextcloud, which every page of its settings loads. The texts end
	// up as textContent, so the values of {placeholders} stay as they are, neither escaped
	// nor cleaned as HTML.
	function translate(text, vars) {
		return window.t('paperless_unified_search', text, vars, undefined, { escape: false, sanitize: false })
	}

	// The answer as JSON, or null for anything else, such as the HTML page that Nextcloud
	// shows in maintenance mode or that a proxy shows when Nextcloud doesn't answer.
	async function readJson(response) {
		if (!/^application\/json\b/i.test(response.headers.get('Content-Type') || '')) {
			return null
		}

		try {
			return await response.json()
		} catch (error) {
			return null
		}
	}

	// One short sentence for an answer that isn't the one asked for, as on the page of the
	// administration settings: the app's own refusals bring their message in the language
	// of the user; Nextcloud answers an expired session with 401 or 412, and maintenance
	// mode with 503, which it marks with X-Nextcloud-Maintenance-Mode and Retry-After, or
	// a pending upgrade with Retry-After alone.
	function failureMessage(response, payload) {
		if (response.status === 401 || response.status === 412) {
			return translate('Your session has expired. Reload the page and try again.')
		}
		if (response.status === 503
			&& (response.headers.get('X-Nextcloud-Maintenance-Mode') === '1' || response.headers.has('Retry-After'))) {
			return translate('Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.')
		}
		if (typeof payload?.message === 'string' && payload.message.trim() !== '') {
			return payload.message
		}
		if (response.ok) {
			return translate('Nextcloud gave an unexpected answer. Reload the page and try again.')
		}

		return translate('The request failed (HTTP {status}).', { status: response.status })
	}

	// Sends the values to the route, and returns what the server answers to them, or throws
	// the message to show when `isAnswer` doesn't take its answer for the one asked for.
	async function post(url, values, isAnswer) {
		let response
		try {
			response = await window.fetch(url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					requesttoken: window.OC.requestToken,
				},
				body: JSON.stringify(values),
			})
		} catch (error) {
			throw new Error(translate('Nextcloud could not be reached. Check your connection and try again.'))
		}

		const payload = await readJson(response)
		if (!response.ok || !isAnswer(payload)) {
			const error = new Error(failureMessage(response, payload))
			// A refusal of one of several lines, such as a search that Paperless can't
			// read, names the line, from 1, so that the page can select it.
			if (!response.ok && Number.isInteger(payload?.line) && payload.line > 0) {
				error.message = translate('Line {line}: {message}', { line: payload.line, message: error.message })
				error.line = payload.line
			}
			throw error
		}

		return payload
	}

	// Selects a line of a field, from 1, and moves the focus there, so that the line that
	// a refusal names is the one that the user types in next; unless the user has removed
	// it meanwhile, while the server checked the searches.
	function selectLine(field, line) {
		const lines = field.value.split('\n')
		if (line > lines.length) {
			return
		}
		const start = lines.slice(0, line - 1).reduce((length, each) => length + each.length + 1, 0)
		field.focus()
		field.setSelectionRange(start, start + lines[line - 1].length)
	}

	// The message below a control, in the style of its kind, which adds an icon to each, so
	// that the kind doesn't rest on the colour alone.
	function showStatus(status, message, kind) {
		status.textContent = message
		for (const each of ['pending', 'success', 'error']) {
			status.classList.toggle('paperless-unified-search-status--' + each, each === kind)
		}
	}

	function setUpAlwaysSearch(root) {
		const checkbox = document.getElementById('paperless-unified-search-personal-always-search')
		if (!checkbox) {
			return
		}
		const status = document.getElementById('paperless-unified-search-personal-status')

		// Nextcloud lists the providers of its search as a page loads, so the choice
		// applies to the pages that load after it.
		checkbox.addEventListener('change', async function() {
			const wanted = checkbox.checked
			checkbox.disabled = true
			showStatus(status, translate('Saving…'), 'pending')
			try {
				const payload = await post(root.dataset.saveUrl, { alwaysSearch: wanted }, (answer) => typeof answer?.alwaysSearch === 'boolean')
				checkbox.checked = payload.alwaysSearch
				showStatus(status, payload.alwaysSearch
					? translate('Saved. Your searches include Paperless from the next page that you open.')
					: translate('Saved. From the next page that you open, your searches include Paperless only with “{control}”.', { control: root.dataset.connectedServices }), 'success')
			} catch (error) {
				checkbox.checked = !wanted
				showStatus(status, error.message, 'error')
			} finally {
				checkbox.disabled = false
			}
		})
	}

	function setUpAlerts(root) {
		const every = document.getElementById('paperless-unified-search-personal-every-document')
		if (!every) {
			return
		}
		const terms = document.getElementById('paperless-unified-search-personal-terms')
		const button = document.getElementById('paperless-unified-search-personal-alerts-save')
		const status = document.getElementById('paperless-unified-search-personal-alerts-status')

		// Every document makes the searches pointless, but keeps them for the way back.
		every.addEventListener('change', function() {
			terms.disabled = every.checked
		})

		button.addEventListener('click', async function() {
			button.disabled = true
			showStatus(status, translate('Saving…'), 'pending')
			const sent = { every: every.checked, terms: terms.value }
			try {
				const payload = await post(root.dataset.alertsUrl, {
					everyDocument: sent.every,
					terms: sent.terms.split('\n'),
				}, (answer) => typeof answer?.everyDocument === 'boolean' && Array.isArray(answer?.terms))
				// The server asks Paperless whether it can read each new search, which takes a
				// while: what the user changed meanwhile stays, for the next save.
				const changed = every.checked !== sent.every || terms.value !== sent.terms
				if (!changed) {
					every.checked = payload.everyDocument
					terms.disabled = payload.everyDocument
					// The searches as the server keeps them, without blank lines and repeats.
					terms.value = payload.terms.join('\n')
				}
				let message = translate('Saved. You get no notifications about new documents.')
				if (payload.checked === false) {
					message = translate('Saved, but Paperless could not check your new searches. A search that Paperless can\'t read finds no documents.')
				} else if (payload.everyDocument || payload.terms.length > 0) {
					message = translate('Saved. You get a notification about the next new documents.')
				}
				if (changed) {
					message += ' ' + translate('What you changed meanwhile is not saved yet.')
				}
				showStatus(status, message, 'success')
			} catch (error) {
				showStatus(status, error.message, 'error')
				if (Number.isInteger(error.line)) {
					selectLine(terms, error.line)
				}
			} finally {
				button.disabled = false
			}
		})
	}

	// What the list on the dashboard shows now, for the message after a save, so that the user
	// sees at once whether the search finds what it is meant for: the titles of the first
	// documents, or why there are none, in the words of the list. Nothing when Nextcloud
	// doesn't say, such as without its app Dashboard.
	async function listedNow() {
		const list = 'paperless_unified_search-search'
		try {
			const response = await window.fetch(window.OC.linkToOCS('apps/dashboard/api/v2', 2) + 'widget-items?limit=3&widgets%5B%5D=' + list, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'OCS-APIRequest': 'true', requesttoken: window.OC.requestToken },
			})
			const shown = (await response.json()).ocs.data[list]
			return shown.items.length === 0
				? shown.emptyContentMessage
				: translate('It finds, for example: {titles}', { titles: shown.items.slice(0, 3).map((item) => item.title).join(' · ') })
		} catch (error) {
			return ''
		}
	}

	function setUpDashboardSearch(root) {
		const term = document.getElementById('paperless-unified-search-personal-dashboard-term')
		if (!term) {
			return
		}
		const title = document.getElementById('paperless-unified-search-personal-dashboard-title')
		const button = document.getElementById('paperless-unified-search-personal-dashboard-save')
		const status = document.getElementById('paperless-unified-search-personal-dashboard-status')

		async function save() {
			button.disabled = true
			showStatus(status, translate('Saving…'), 'pending')
			const sent = { term: term.value, title: title.value }
			try {
				const payload = await post(root.dataset.dashboardUrl, sent, (answer) => typeof answer?.term === 'string' && typeof answer?.title === 'string')
				// The server asks Paperless whether it can read the search, which takes a while:
				// what the user changed meanwhile stays, for the next save.
				const changed = term.value !== sent.term || title.value !== sent.title
				if (!changed) {
					term.value = payload.term
					title.value = payload.title
				}
				let message = translate('Saved. Your dashboard shows the list once you add it there with “Customize”.')
				if (payload.term === '') {
					message = translate('Saved. Your dashboard lists no search of yours.')
				} else if (payload.checked === false) {
					message = translate('Saved, but Paperless could not check your search. A search that Paperless can\'t read finds no documents.')
				} else {
					message = (message + ' ' + await listedNow()).trim()
				}
				if (changed) {
					message += ' ' + translate('What you changed meanwhile is not saved yet.')
				}
				showStatus(status, message, 'success')
			} catch (error) {
				showStatus(status, error.message, 'error')
			} finally {
				button.disabled = false
			}
		}

		button.addEventListener('click', save)
		// Enter saves, as in a form of one search; the button rests while a save runs.
		for (const field of [term, title]) {
			field.addEventListener('keydown', function(event) {
				if (event.key === 'Enter' && !event.isComposing && !button.disabled) {
					event.preventDefault()
					save()
				}
			})
		}
	}

	document.addEventListener('DOMContentLoaded', function() {
		const root = document.getElementById('paperless-unified-search-personal')
		if (!root) {
			return
		}

		setUpAlwaysSearch(root)
		setUpDashboardSearch(root)
		setUpAlerts(root)
	})
})()
