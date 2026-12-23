/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

(function() {
	'use strict'

	// The texts end up as textContent, so the values of {placeholders} stay as they are,
	// neither escaped nor cleaned as HTML.
	function translate(text, vars) {
		if (window.t) {
			return window.t('paperless_unified_search', text, vars, undefined, { escape: false, sanitize: false })
		}

		return text.replace(/{(\w+)}/g, function(placeholder, name) {
			return vars?.[name] === undefined ? placeholder : String(vars[name])
		})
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

	// Whether Nextcloud answered 503 for maintenance mode, which it marks with
	// X-Nextcloud-Maintenance-Mode and Retry-After, or for a pending upgrade, which it marks
	// with Retry-After alone. A 503 without them, from a proxy whose Nextcloud is down or
	// from Nextcloud for a broken configuration, doesn't go away by waiting.
	function isMaintenance(response) {
		return response.status === 503
			&& (response.headers.get('X-Nextcloud-Maintenance-Mode') === '1' || response.headers.has('Retry-After'))
	}

	// One short sentence for an answer that isn't the one asked for. The app's own refusals
	// bring their message in the language of the administrator; Nextcloud answers an expired
	// session with 401 or 412 and maintenance mode with 503, in English or as an HTML page.
	function failureMessage(response, payload) {
		if (response.status === 401 || response.status === 412) {
			return translate('Your session has expired. Reload the page and try again.')
		}
		if (isMaintenance(response)) {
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

	async function request(url, method, body) {
		let response
		try {
			response = await window.fetch(url, {
				method,
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					requesttoken: window.OC.requestToken,
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
		} catch (error) {
			throw new Error(translate('Nextcloud could not be reached. Check your connection and try again.'))
		}

		const payload = await readJson(response)
		if (!response.ok || payload === null) {
			const error = new Error(failureMessage(response, payload))
			// What failed, such as unknown_host, by which the page finds the field to correct.
			error.code = payload?.code
			throw error
		}

		return payload
	}

	// The message of what failed; every error of this script has one.
	function messageOf(error) {
		return typeof error?.message === 'string' && error.message !== ''
			? error.message
			: translate('The request failed.')
	}

	// Saving and Disconnect ask for the password of the administrator when it wasn't
	// confirmed in the last 30 minutes, as Nextcloud's own settings do.
	function confirmPassword() {
		const confirmation = window.OC && window.OC.PasswordConfirmation
		if (!confirmation || !confirmation.requiresPasswordConfirmation()) {
			return Promise.resolve()
		}

		return new Promise(function(resolve, reject) {
			confirmation.requirePasswordConfirmation(resolve, {}, function() {
				reject(new Error(translate('Confirm your password to change the settings.')))
			})
		})
	}

	// The server that a URL names, as the app compares it: the scheme, the host and the
	// port. Empty for what is no URL yet.
	function originOf(url) {
		try {
			return new URL(url.trim()).origin
		} catch (error) {
			return ''
		}
	}

	// The warnings about the account of the API token, by the value of each that the
	// server names, as lib/Service/SettingsMessages.php words them. They keep nothing from
	// being saved.
	const TOKEN_WARNINGS = {
		superuser: () => translate('The API token belongs to a Superuser of Paperless: whoever gets hold of it can change and delete every document. Use the token of an account that may only view documents.'),
		staff: () => translate('The API token belongs to an Admin of Paperless, who may also read its logs: whoever gets hold of the token can too. Use the token of an account that is neither Admin nor Superuser.'),
		changes_documents: () => translate('The account of the API token may add, change or delete documents in Paperless: whoever gets hold of the token can too. Use the token of an account that may only view documents.'),
		hides_correspondents: () => translate('The account of the API token may not view correspondents in Paperless, so results show without them. Give the account the permission View for Correspondents.'),
		hides_document_types: () => translate('The account of the API token may not view document types in Paperless, so results show without them. Give the account the permission View for Document Types.'),
		hides_tags: () => translate('The account of the API token may not view tags in Paperless, so results show without them. Give the account the permission View for Tags.'),
		hides_tags_of_users: () => translate('The account of the API token may not view tags in Paperless, so the users whom Paperless Sync lets see only the documents with some tags find no document at all, and results show without their tags. Give the account the permission View for Tags.'),
		hides_names_of_others: () => translate('The account of the API token may not view some correspondents, document types or tags in Paperless, which another user owns, so results show without them. Select them in their lists in Paperless and add the account under Permissions, View.'),
		hides_users: () => translate('The account of the API token may not view users in Paperless, so the search shows only the files of the archive account, not the documents that Paperless Sync puts into the files of each user. Give the account the permission View for Users.'),
		hides_custom_fields: () => translate('The account of the API token may not view custom fields in Paperless, so the tab in the sidebar of Files shows documents without them. Give the account the permission View for Custom Fields.'),
		hides_notes: () => translate('The account of the API token may not view notes in Paperless, so from Paperless-ngx 3.6.2 on, a result that only its note matched shows without the words of the note. Give the account the permission View for Notes.'),
	}

	// The text of the warnings of the settings about the account of the token, without a
	// value that this version of the page doesn't know.
	function tokenWarningsOf(config) {
		return (config.tokenWarnings || [])
			.filter((warning) => Object.hasOwn(TOKEN_WARNINGS, warning))
			.map((warning) => TOKEN_WARNINGS[warning]())
			.join(' ')
	}

	// The field that corrects a failure, by the code that the server names. Any other
	// failure, such as a Paperless that is too slow or answers with an error, has none.
	const FIELDS = {
		url: ['invalid_url', 'unsupported_scheme', 'url_extras', 'host_not_ascii', 'unknown_host', 'unreachable', 'not_found', 'not_paperless', 'redirect', 'tls', 'tls_handshake', 'disallowed_host'],
		'allow-local': ['local_address'],
		token: ['unauthorized', 'token_required', 'token_for_other_server'],
		'superuser-token': ['superuser_token_required', 'not_superuser'],
		'archive-owner': ['unknown_archive_account'],
		'public-url': ['invalid_public_url'],
		'link-group': ['unknown_link_group'],
	}

	// How long the page waits after a key before it asks for the accounts or groups with that name.
	const SUGGEST_AFTER = 250

	document.addEventListener('DOMContentLoaded', function() {
		const root = document.getElementById('paperless-unified-search-settings')
		if (!root) {
			return
		}

		const form = document.getElementById('paperless-unified-search-form')
		const urlInput = document.getElementById('paperless-unified-search-url')
		const allowLocalInput = document.getElementById('paperless-unified-search-allow-local')
		const tokenInput = document.getElementById('paperless-unified-search-token')
		const tokenUnreadable = document.getElementById('paperless-unified-search-token-unreadable')
		const tokenWarnings = document.getElementById('paperless-unified-search-token-warnings')
		const alwaysSearchInput = document.getElementById('paperless-unified-search-always-search')
		const personalAlwaysSearchInput = document.getElementById('paperless-unified-search-users-always-search')
		const newDocumentAlertsInput = document.getElementById('paperless-unified-search-new-document-alerts')
		const archiveOwnerInput = document.getElementById('paperless-unified-search-archive-owner')
		const documentTabInput = document.getElementById('paperless-unified-search-document-tab')
		const documentTabCompleteInput = document.getElementById('paperless-unified-search-document-tab-complete')
		const documentTabNotesInput = document.getElementById('paperless-unified-search-document-tab-notes')
		const publicUrlInput = document.getElementById('paperless-unified-search-public-url')
		const linkGroupInput = document.getElementById('paperless-unified-search-link-group')
		const archiveOwnerMissing = document.getElementById('paperless-unified-search-archive-owner-missing')
		const perUserArchives = document.getElementById('paperless-unified-search-per-user-archives')
		// The warning about the archives of Paperless Sync for each user, with its link, as
		// the server words it.
		const perUserArchivesText = document.getElementById('paperless-unified-search-per-user-archives-text')
		const saveButton = document.getElementById('paperless-unified-search-save')
		const resetButton = document.getElementById('paperless-unified-search-reset')
		const status = document.getElementById('paperless-unified-search-status')
		const diagnostics = document.getElementById('paperless-unified-search-diagnostics')
		const superuserTokenInput = document.getElementById('paperless-unified-search-superuser-token')
		const viewNewInput = document.getElementById('paperless-unified-search-view-new')
		const viewExistingInput = document.getElementById('paperless-unified-search-view-existing')
		const accountButton = document.getElementById('paperless-unified-search-create-account')

		const field = (name) => document.getElementById('paperless-unified-search-' + name)
		const errorOf = (name) => document.getElementById('paperless-unified-search-' + name + '-error')

		// Marks the field that corrects a failure, with the message below it, and moves there,
		// unless the administrator has gone on to something else while the server worked. A
		// token that Paperless refuses is the one of the superuser while that one was sent.
		function markField(error, withSuperuser) {
			const named = Object.keys(FIELDS).find((name) => FIELDS[name].includes(error.code))
			const name = named === 'token' && withSuperuser ? 'superuser-token' : named
			if (name === undefined) {
				return
			}
			field(name).setAttribute('aria-invalid', 'true')
			errorOf(name).textContent = error.message
			if (name === 'allow-local' && !allowLocalInput.checked) {
				// One click for what the message asks for, and the test once more.
				const allow = document.createElement('button')
				allow.type = 'button'
				allow.textContent = translate('Allow it and test again')
				allow.addEventListener('click', function() {
					allowLocalInput.checked = true
					return withSuperuser ? accountButton.click() : form.requestSubmit()
				})
				errorOf(name).append(allow)
			}
			if ([null, document.body, saveButton, accountButton].includes(document.activeElement)) {
				field(name).focus()
			}
		}

		function unmarkFields() {
			for (const name of Object.keys(FIELDS)) {
				field(name).setAttribute('aria-invalid', 'false')
				errorOf(name).textContent = ''
			}
		}

		// The state at a glance: the text of each part, in the colour and with the icon of its
		// level, and below the archive account how it shares its files now.
		function showState(state) {
			for (const [name, part] of Object.entries(state)) {
				const item = field('state-' + name)
				// Before Paperless is connected, no search has anything to say.
				item.hidden = part === null
				if (part === null) {
					continue
				}
				for (const level of ['ok', 'warning', 'error', 'todo', 'pending']) {
					item.classList.toggle('paperless-unified-search-state__part--' + level, level === part.level)
				}
				field('state-' + name + '-text').textContent = part.text
			}
		}

		function showShares(shares) {
			field('shares').hidden = !shares
			field('shares-summary').textContent = shares ? shares.summary : ''
			field('shares-warnings').replaceChildren(...(shares ? shares.warnings : []).map(function(text) {
				const warning = document.createElement('li')
				warning.classList.add('paperless-unified-search-warning')
				warning.textContent = text
				return warning
			}))
		}

		// Asks how the search stands now, which asks Paperless: once the page has loaded, as it
		// loads as fast while Paperless is down, and after each change of the settings. Only the
		// answer to the last question counts.
		let questions = 0
		async function refreshState() {
			const question = ++questions
			if (root.dataset.tokenConfigured === 'true') {
				showState({ connection: { level: 'pending', text: translate('Asking Paperless whether it answers…') } })
			}
			let answer
			try {
				answer = await request(root.dataset.stateUrl, 'GET')
			} catch (error) {
				answer = { state: { connection: { level: 'warning', text: messageOf(error) } } }
			}
			if (question === questions) {
				showState(answer.state)
				if ('shares' in answer) {
					showShares(answer.shares)
				}
			}
		}

		// Suggests the accounts or the groups whose ID or name holds what the administrator types, in the list
		// of the field: a browser shows the name beside the ID that it fills in.
		function suggest(input, list, url, kind) {
			let timer
			input.addEventListener('input', function() {
				window.clearTimeout(timer)
				timer = window.setTimeout(async function() {
					const search = input.value.trim()
					let found = []
					try {
						found = search === '' ? [] : (await request(url + '?search=' + encodeURIComponent(search), 'GET'))[kind]
					} catch (error) {
						// The field takes an ID without suggestions as well.
					}
					if (input.value.trim() === search) {
						list.replaceChildren(...found.map(function({ id, name }) {
							const option = document.createElement('option')
							option.value = id
							option.label = name
							return option
						}))
					}
				}, SUGGEST_AFTER)
			})
		}

		// Disconnect has something to forget only while a token or a URL is stored: the
		// default value of the URL field, not what the administrator typed.
		function updateResetButton() {
			resetButton.disabled = root.dataset.tokenConfigured !== 'true' && urlInput.defaultValue === ''
		}

		// What each field held as the page last sent the settings, or disconnected. One that
		// holds something else when the answer comes was changed by the administrator while the
		// server worked, such as while it tested the connection, so the answer leaves it alone.
		const sent = new Map()
		const valueIn = (input) => (input.type === 'checkbox' ? input.checked : input.value)

		function rememberFields() {
			for (const input of form.querySelectorAll('input')) {
				sent.set(input, valueIn(input))
			}
		}

		function fill(input, value) {
			if (valueIn(input) !== sent.get(input)) {
				return
			}
			input[input.type === 'checkbox' ? 'checked' : 'value'] = value
			sent.set(input, valueIn(input))
		}

		function setBusy(busy) {
			form.setAttribute('aria-busy', busy ? 'true' : 'false')
			saveButton.disabled = busy
			accountButton.disabled = busy
			if (busy) {
				resetButton.disabled = true
			} else {
				updateResetButton()
			}
		}

		// The server sends the stored token only to the server it was saved for: the
		// default value of the URL field. For another one, the token has to be entered.
		function updateToken() {
			const storedOrigin = originOf(urlInput.defaultValue)
			const keepsToken = root.dataset.tokenConfigured === 'true'
				&& storedOrigin !== ''
				&& originOf(urlInput.value) === storedOrigin
			tokenInput.required = !keepsToken
			if (keepsToken) {
				tokenInput.placeholder = translate('Configured — leave blank to keep it')
			} else if (root.dataset.tokenConfigured === 'true') {
				tokenInput.placeholder = translate('Required for a new server')
			} else {
				tokenInput.placeholder = translate('Required')
			}
		}

		// The settings as the server stored them, such as the URL in its normalized form,
		// with the warnings that they call for.
		function showConfig(config) {
			fill(urlInput, config.url || '')
			urlInput.defaultValue = config.url || ''
			fill(allowLocalInput, Boolean(config.allowLocal))
			fill(tokenInput, '')
			root.dataset.tokenConfigured = config.tokenConfigured ? 'true' : 'false'
			updateToken()
			tokenUnreadable.textContent = config.tokenUnreadable
				? translate('The stored API token can\'t be decrypted, for example because the secret in config.php changed. Enter it again.')
				: ''
			tokenWarnings.textContent = tokenWarningsOf(config)
			showOptions(config)
		}

		// The options that don't depend on Paperless, as the server stored them: a save
		// whose test of the connection failed stores them alone, and the fields of the
		// connection keep what the administrator typed, for the correction.
		function showOptions(config) {
			fill(alwaysSearchInput, Boolean(config.alwaysSearch))
			fill(personalAlwaysSearchInput, Boolean(config.personalAlwaysSearch))
			fill(newDocumentAlertsInput, Boolean(config.newDocumentAlerts))
			fill(archiveOwnerInput, config.archiveOwner || '')
			fill(documentTabInput, Boolean(config.documentTab))
			fill(documentTabCompleteInput, Boolean(config.documentTabComplete))
			fill(documentTabNotesInput, Boolean(config.documentTabNotes))
			fill(publicUrlInput, config.publicUrl || '')
			fill(linkGroupInput, config.linkGroup || '')
			archiveOwnerMissing.textContent = config.archiveOwnerMissing
				? translate('The archive account {account} does not exist.', { account: config.archiveOwner || config.syncAccount })
				: ''
			perUserArchives.replaceChildren(...(config.perUserArchives ? [perUserArchivesText.content.cloneNode(true)] : []))
		}

		// Disconnecting and the button of the history forget the problems of the search.
		function clearDiagnostics() {
			const message = document.createElement('p')
			message.textContent = translate('No problem recorded.')
			diagnostics.replaceChildren(message)
		}

		// A message below the buttons of a form, in the style of its kind: pending while the
		// server works, then success, warning, for a save that stored only some settings, or
		// error. The style adds an icon to each, so that the kind doesn't rest on the colour
		// alone.
		function showStatusIn(target, message, kind) {
			target.textContent = message
			for (const each of ['pending', 'success', 'warning', 'error']) {
				target.classList.toggle('paperless-unified-search-status--' + each, each === kind)
			}
		}

		function showStatus(message, kind) {
			showStatusIn(status, message, kind)
		}

		// How a save went, also that it doesn't hold what the administrator changed meanwhile, so
		// that nobody takes that for stored.
		function showSaved(message, kind) {
			const changed = [...sent].some(([input, value]) => valueIn(input) !== value)
			showStatus(changed ? message + ' ' + translate('What you changed in the meantime is not saved yet.') : message, changed ? 'warning' : kind)
		}

		// An empty form starts with the Paperless of Paperless Sync, which the page names only
		// while the settings store none: as the value of the field, not as the stored URL.
		if (urlInput.value === '' && root.dataset.syncUrl) {
			urlInput.value = root.dataset.syncUrl
			allowLocalInput.checked = root.dataset.syncAllowLocal === 'true'
		}

		urlInput.addEventListener('input', updateToken)
		updateToken()
		updateResetButton()
		suggest(archiveOwnerInput, field('archive-owner-users'), root.dataset.usersUrl, 'users')
		suggest(field('try-user'), field('try-user-users'), root.dataset.usersUrl, 'users')
		suggest(linkGroupInput, field('link-group-groups'), root.dataset.groupsUrl, 'groups')
		if (root.dataset.tokenConfigured === 'true') {
			refreshState()
		}

		// The settings of the form, which both buttons save.
		function settingsOfTheForm() {
			return {
				url: urlInput.value,
				allowLocal: allowLocalInput.checked,
				alwaysSearch: alwaysSearchInput.checked,
				personalAlwaysSearch: personalAlwaysSearchInput.checked,
				newDocumentAlerts: newDocumentAlertsInput.checked,
				archiveOwner: archiveOwnerInput.value,
				documentTab: documentTabInput.checked,
				documentTabComplete: documentTabCompleteInput.checked,
				documentTabNotes: documentTabNotesInput.checked,
				publicUrl: publicUrlInput.value,
				linkGroup: linkGroupInput.value,
			}
		}

		form.addEventListener('submit', async function(event) {
			event.preventDefault()
			setBusy(true)
			unmarkFields()

			try {
				await confirmPassword()
				showStatus(translate('Testing the Paperless connection…'), 'pending')
				rememberFields()
				const answer = await request(root.dataset.saveUrl, 'POST', { ...settingsOfTheForm(), token: tokenInput.value })
				// While a connection is stored, a failed test still saves the options that
				// don't depend on Paperless, and the server says what failed.
				if (typeof answer.connectionFailure?.message === 'string') {
					showOptions(answer)
					showSaved(answer.connectionFailure.message, 'warning')
					markField(answer.connectionFailure, false)
				} else {
					showConfig(answer)
					showSaved(translate('Connection successful. Settings saved.'), 'success')
				}
				refreshState()
			} catch (error) {
				showStatus(messageOf(error), 'error')
				markField(error, false)
			} finally {
				setBusy(false)
			}
		})

		// The search account in Paperless, set up with the token of a superuser, which the
		// server uses for this alone; the settings are then saved with the token of the
		// account. The field forgets the token of the superuser once it has served.
		accountButton.addEventListener('click', async function() {
			setBusy(true)
			unmarkFields()
			try {
				await confirmPassword()
				showStatus(translate('Creating the search account in Paperless…'), 'pending')
				rememberFields()
				const answer = await request(root.dataset.accountUrl, 'POST', {
					...settingsOfTheForm(),
					superuserToken: superuserTokenInput.value,
					viewNew: viewNewInput.checked,
					viewExisting: viewExistingInput.checked,
				})
				const account = answer.searchAccount?.username
				if (typeof account !== 'string') {
					throw new Error(translate('Nextcloud gave an unexpected answer. Reload the page and try again.'))
				}
				showConfig(answer)
				fill(superuserTokenInput, '')
				showSaved(translate('Created the account {account} in Paperless and saved the settings with its token.', { account }), 'success')
				refreshState()
			} catch (error) {
				showStatus(messageOf(error), 'error')
				markField(error, true)
			} finally {
				setBusy(false)
			}
		})

		// Enter in the field of the token of a superuser creates the search account, as the
		// button below it does, instead of submitting the form, whose save ignores that field.
		superuserTokenInput.addEventListener('keydown', function(event) {
			if (event.key !== 'Enter' || event.isComposing) {
				return
			}
			event.preventDefault()
			accountButton.click()
		})

		resetButton.addEventListener('click', async function() {
			if (!window.confirm(translate('Disconnect Paperless and delete the stored API token?'))) {
				return
			}

			setBusy(true)
			try {
				await confirmPassword()
				showStatus(translate('Disconnecting Paperless…'), 'pending')
				rememberFields()
				showConfig(await request(root.dataset.resetUrl, 'DELETE'))
				unmarkFields()
				clearDiagnostics()
				showStatus(translate('Paperless disconnected.'), 'success')
				refreshState()
			} catch (error) {
				showStatus(messageOf(error), 'error')
			} finally {
				setBusy(false)
			}
		})

		// The page shows the button only while the history holds problems.
		const clearDiagnosticsButton = document.getElementById('paperless-unified-search-clear-diagnostics')
		if (clearDiagnosticsButton) {
			clearDiagnosticsButton.addEventListener('click', async function() {
				clearDiagnosticsButton.disabled = true
				try {
					await request(root.dataset.clearDiagnosticsUrl, 'DELETE')
					clearDiagnostics()
					showStatus(translate('History cleared.'), 'success')
					refreshState()
				} catch (error) {
					clearDiagnosticsButton.disabled = false
					showStatus(messageOf(error), 'error')
					// The message is above the history, which may be longer than the window.
					status.scrollIntoView({ block: 'nearest' })
				}
			})
		}

		// Try a search: the documents that Paperless ranks first for a term, each with
		// whether it shows to the user and why not. The answer names them by their IDs, titles
		// and tags, which the page shows as text.
		const tryForm = document.getElementById('paperless-unified-search-try-form')
		const tryTerm = document.getElementById('paperless-unified-search-try-term')
		const tryUser = document.getElementById('paperless-unified-search-try-user')
		const tryButton = document.getElementById('paperless-unified-search-try')
		const tryStatus = document.getElementById('paperless-unified-search-try-status')
		const tryResult = document.getElementById('paperless-unified-search-try-result')
		const tryReasons = document.getElementById('paperless-unified-search-try-reasons')

		// The reasons below the result: open and only those that it names, or folded up with
		// all of them when it hides nothing.
		function showReasons(verdicts) {
			const reasons = [...tryReasons.querySelectorAll('[data-verdict]')]
			const named = reasons.filter((reason) => verdicts.includes(reason.dataset.verdict))
			for (const reason of reasons) {
				reason.hidden = named.length > 0 && !named.includes(reason)
			}
			tryReasons.open = named.length > 0
		}

		// The verdict on a document, in the words of the reasons below the result.
		function verdictOf(found, user) {
			switch (found.verdict) {
			case 'shown':
				return translate('Shown')
			case 'writable':
				return translate('Shared with write permission')
			case 'writable_mount':
				return translate('Writable in a trusted folder')
			case 'not_shared':
				return translate('Not shared with {user}', { user })
			case 'not_owned':
				return translate('Not a file of the archive account')
			case 'other_owner':
				return translate('Owned in Paperless by another user')
			case 'no_file':
				return translate('No file with {marker}', { marker: '[P' + found.id + ']' })
			case 'not_tagged':
				return translate('Not among the tags that {user} may see', { user })
			case 'not_given':
				return translate('Paperless Sync gave {user} no copy', { user })
			default:
				return translate('Hidden')
			}
		}

		function element(tag, text, role) {
			const made = document.createElement(tag)
			made.textContent = text
			made.setAttribute('role', role)
			return made
		}

		function row(cells) {
			const made = element('tr', '', 'row')
			made.append(...cells)
			return made
		}

		// The tags of a document, for the column that the table has when one has any.
		function tagsOf(found) {
			return Array.isArray(found.tags) ? found.tags : []
		}

		// The documents as a table, which a phone shows as cards whose cells name their
		// column, as the history of the problems does.
		function documentsTable(documents, user) {
			const tagged = documents.some(function(found) { return tagsOf(found).length > 0 })
			const columns = [translate('ID'), translate('Title'), ...(tagged ? [translate('Tags')] : []), translate('Shown or why not')]
			const table = element('table', '', 'table')
			table.classList.add('paperless-unified-search-documents')
			const caption = document.createElement('caption')
			caption.textContent = translate('The documents that Paperless ranks first')
			const head = element('thead', '', 'rowgroup')
			head.append(row(columns.map(function(column) {
				const heading = element('th', column, 'columnheader')
				heading.setAttribute('scope', 'col')
				return heading
			})))
			const body = element('tbody', '', 'rowgroup')
			body.append(...documents.map(function(found) {
				const tags = tagged ? [tagsOf(found).join(', ')] : []
				return row([String(found.id), found.title, ...tags, verdictOf(found, user)].map(function(text, index) {
					const cell = element('td', text, 'cell')
					cell.dataset.label = columns[index]
					return cell
				}))
			}))
			table.append(caption, head, body)
			return table
		}

		// What else explains a document that doesn't show: a file that failed to answer, and
		// the archives of Paperless Sync for each user.
		function warningsOf(answer) {
			const warnings = []
			if (answer.fileError) {
				const warning = document.createElement('p')
				warning.classList.add('paperless-unified-search-warning')
				warning.textContent = translate('Nextcloud failed to read a file, so a document without a file below may have one.')
				warnings.push(warning)
			}
			// A document of a user's own archive is no file of the archive account below.
			if (answer.perUserArchives) {
				const warning = document.createElement('p')
				warning.classList.add('paperless-unified-search-warning')
				warning.append(perUserArchivesText.content.cloneNode(true))
				warnings.push(warning)
			}
			return warnings
		}

		function showTry(answer) {
			if (!Array.isArray(answer.documents)) {
				throw new Error(translate('Nextcloud gave an unexpected answer. Reload the page and try again.'))
			}

			// The search answers like:412 only to a user who finds document 412 as well.
			const source = answer.hiddenSource
			if (source) {
				showStatusIn(tryStatus, translate('Shown to {user}: nothing. The documents similar to one show only to a user who finds that document as well. Document {id}: {verdict}.', {
					user: answer.user,
					id: source.id,
					verdict: verdictOf(source, answer.user),
				}), 'success')
				tryResult.replaceChildren(...warningsOf(answer))
				showReasons([source.verdict])
				return
			}

			const documents = answer.documents
			const shown = documents.filter(function(found) { return found.verdict === 'shown' }).length
			showStatusIn(tryStatus, documents.length === 0
				? translate('Paperless found no document for this term.')
				: translate('Shown to {user}: {shown} of the first {listed}. Found by Paperless: {count}.', {
					user: answer.user,
					shown,
					listed: documents.length,
					count: answer.count,
				}), documents.length > 0 && shown === 0 ? 'warning' : 'success')
			tryResult.replaceChildren(...warningsOf(answer), ...(documents.length > 0 ? [documentsTable(documents, answer.user)] : []))
			showReasons(documents.map((found) => found.verdict))
		}

		tryForm.addEventListener('submit', async function(event) {
			event.preventDefault()
			tryForm.setAttribute('aria-busy', 'true')
			tryButton.disabled = true
			tryResult.replaceChildren()
			showStatusIn(tryStatus, translate('Searching Paperless as {user}…', { user: tryUser.value.trim() }), 'pending')

			try {
				showTry(await request(root.dataset.tryUrl, 'POST', { term: tryTerm.value, user: tryUser.value }))
			} catch (error) {
				showStatusIn(tryStatus, messageOf(error), 'error')
			} finally {
				tryForm.setAttribute('aria-busy', 'false')
				tryButton.disabled = false
			}
		})
	})
})()
