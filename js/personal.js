/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// The section Paperless of the personal settings: whether every search of the user
// includes Paperless, without the switch Search connected services, the searches whose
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
			error.list = payload?.list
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

	// What the first lists on the dashboard show now, for the message at each after a save, so
	// that the user sees at once whether the searches find what they are meant for: the titles of
	// the first documents, or why there are none, in the words of the list. Nothing when
	// Nextcloud doesn't say, such as without its app Dashboard.
	async function listedNow(count) {
		const lists = Array.from({ length: count }, (_, place) => 'paperless_unified_search-search' + (place === 0 ? '' : '-' + (place + 1)))
		const query = lists.map((list) => '&widgets%5B%5D=' + list).join('')
		try {
			const response = await window.fetch(window.OC.linkToOCS('apps/dashboard/api/v2', 2) + 'widget-items?limit=3' + query, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'OCS-APIRequest': 'true', requesttoken: window.OC.requestToken },
			})
			const shown = (await response.json()).ocs.data
			return lists.map((list) => shown[list].items.length === 0
				? shown[list].emptyContentMessage
				: translate('It finds, for example: {titles}', { titles: shown[list].items.slice(0, 3).map((item) => item.title).join(' · ') }))
		} catch (error) {
			return []
		}
	}

	// The searches on the dashboard. The page has every list that a user can have, with the
	// unused ones at the end hidden: to add a list shows the next one, and to remove one moves
	// the lists behind it up. Everything counts with the next save.
	function setUpDashboardSearches(root) {
		const lists = []
		for (let number = 1; ; number++) {
			const [box, term, title, finds, remove] = ['', '-term', '-title', '-finds', '-remove']
				.map((part) => document.getElementById('paperless-unified-search-personal-dashboard-list-' + number + part))
			if (!box) {
				break
			}
			lists.push({ box, term, title, finds, remove })
		}
		if (lists.length === 0) {
			return
		}
		const save = document.getElementById('paperless-unified-search-personal-dashboard-save')
		const add = document.getElementById('paperless-unified-search-personal-dashboard-add')
		const status = document.getElementById('paperless-unified-search-personal-dashboard-status')

		const used = () => lists.filter(({ box }) => !box.hidden)
		const entered = () => used().map(({ term, title }) => ({ term: term.value, title: title.value }))

		// The searches in their lists, at least one, and what each finds as far as it is known.
		function show(searches, finds = []) {
			const count = Math.max(1, searches.length)
			lists.forEach(({ box, term, title, finds: line, remove }, place) => {
				box.hidden = place >= count
				term.value = searches[place]?.term ?? ''
				title.value = searches[place]?.title ?? ''
				line.textContent = finds[place] ?? ''
				remove.hidden = count === 1
			})
			add.hidden = count === lists.length
		}

		async function saveAll() {
			save.disabled = true
			showStatus(status, translate('Saving…'), 'pending')
			const sent = entered()
			try {
				const payload = await post(root.dataset.dashboardUrl, { searches: sent }, (answer) => Array.isArray(answer?.searches))
				const finds = payload.checked === false ? [] : await listedNow(payload.searches.length)
				// The server asks Paperless whether it can read each new search, which takes a
				// while: what the user changed meanwhile stays, for the next save.
				const changed = JSON.stringify(entered()) !== JSON.stringify(sent)
				if (!changed) {
					show(payload.searches, finds)
				}
				let message = translate('Saved. Your dashboard shows each list once you add it there with “Customize”.')
				if (payload.searches.length === 0) {
					message = translate('Saved. Your dashboard lists no search of yours.')
				} else if (payload.checked === false) {
					message = translate('Saved, but Paperless could not check your new searches. A search that Paperless can\'t read finds no documents.')
				}
				if (changed) {
					message += ' ' + translate('What you changed meanwhile is not saved yet.')
				}
				showStatus(status, message, 'success')
			} catch (error) {
				const refused = used()[error.list - 1]
				showStatus(status, refused && used().length > 1
					? translate('List {number}: {message}', { number: error.list, message: error.message })
					: error.message, 'error')
				refused?.term.focus()
			} finally {
				save.disabled = false
			}
		}

		save.addEventListener('click', saveAll)
		add.addEventListener('click', function() {
			show([...entered(), { term: '', title: '' }], used().map(({ finds }) => finds.textContent))
			used().pop().term.focus()
		})
		lists.forEach(({ term, title, finds, remove }, place) => {
			// What the search before found says nothing about the one being typed.
			term.addEventListener('input', function() {
				finds.textContent = ''
			})
			remove.addEventListener('click', function() {
				const others = (values) => values.filter((_, index) => index !== place)
				show(others(entered()), others(used().map(({ finds }) => finds.textContent)))
				showStatus(status, translate('Select “Save” to take the list off your dashboard.'), '')
				// The button may be gone, so the focus goes to the list that took the place.
				used()[Math.min(place, used().length - 1)].term.focus()
			})
			// Enter saves, as in a form of one search; the button rests while a save runs.
			for (const field of [term, title]) {
				field.addEventListener('keydown', function(event) {
					if (event.key === 'Enter' && !event.isComposing && !save.disabled) {
						event.preventDefault()
						saveAll()
					}
				})
			}
		})
	}

	document.addEventListener('DOMContentLoaded', function() {
		const root = document.getElementById('paperless-unified-search-personal')
		if (!root) {
			return
		}

		setUpAlwaysSearch(root)
		setUpDashboardSearches(root)
		setUpAlerts(root)
	})
})()
