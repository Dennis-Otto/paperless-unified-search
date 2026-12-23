/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// The tab "Paperless" in the sidebar of a file whose name carries the marker of a document of
// Paperless, such as "Invoice [P412].pdf": what Paperless knows about the document, the way to
// similar ones, and a link to it in Paperless for whom the administrators chose. The server
// decides whether the file stands for the document and what of it the user sees
// (DocumentDetails); this script asks once the tab is open and shows the answer.
//
// Like files.js, it needs no build: it registers the tab in the registry of @nextcloud/files 4,
// which the sidebar of Nextcloud 33 to 35 reads, as registerSidebarTab() of that library does.
// The tab is an element of its own, as Nextcloud asks for: the sidebar makes it once the tab
// opens for the first time, and tells it the file and whether it is the tab that shows, as the
// properties node and active.
(function() {
	'use strict'

	const APP = 'paperless_unified_search'
	const TAG = 'paperless-unified-search-document'
	// The milliseconds that the tab waits after a change of the file: whoever goes through the
	// files of a folder with the tab open asks Paperless about the one they stay at.
	const SWITCH_AFTER = 200
	const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M6 2a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6H6zm0 2h7v5h5v11H6V4zm2 8v2h8v-2H8zm0 4v2h5v-2H8z"/></svg>'
	const SIMILAR_ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M9.5 3a6.5 6.5 0 0 1 5.25 10.33l5.46 5.46-1.42 1.42-5.46-5.46A6.5 6.5 0 1 1 9.5 3zm0 2a4.5 4.5 0 1 0 0 9 4.5 4.5 0 0 0 0-9z"/></svg>'
	const OPEN_ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M14 3v2h3.59l-9.83 9.83 1.41 1.41L19 6.41V10h2V3h-7zM5 5v14h14v-7h2v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7v2H5z"/></svg>'

	// The translation of Nextcloud, whose texts end up as textContent, as in files.js.
	function translate(text, vars) {
		return window.t(APP, text, vars, undefined, { escape: false, sanitize: false })
	}

	function element(tag, name, ...content) {
		const node = document.createElement(tag)
		node.className = TAG + '__' + name
		node.append(...content)
		return node
	}

	// An icon from this script, never from an answer.
	function icon(svg) {
		const node = element('span', 'icon')
		node.innerHTML = svg
		return node
	}

	// The ID of the file of a node: its id, a text from @nextcloud/files 4 on, or its fileid,
	// and null for one without either, such as a file that is still being uploaded.
	function fileIdOf(node) {
		const id = String(node.id ?? node.fileid ?? '')
		return /^[1-9][0-9]*$/.test(id) ? id : null
	}

	// Whether this is the page of a public share, whose files aren't those of the user: the page
	// says so in its initial state.
	function isPublicShare() {
		return document.getElementById('initial-state-files_sharing-isPublic') !== null
	}

	// The locale of the user, such as de-DE, or the one of the browser for one that it doesn't
	// know, such as de_DE@phonebook.
	function localeOf(locale) {
		try {
			return Intl.getCanonicalLocales(String(locale).replaceAll('_', '-'))[0]
		} catch {
			return undefined
		}
	}

	function numberIn(value, options) {
		return new Intl.NumberFormat(localeOf(document.documentElement.dataset.locale), options).format(value)
	}

	// Black or white, whichever is easier to read on the color of a tag: one of them always has
	// the contrast of 4.5 to 1 that WCAG asks for, which the color that Paperless picks may lack.
	function textColorOn(color) {
		const [red, green, blue] = [1, 3, 5].map((start) => {
			const part = parseInt(color.slice(start, start + 2), 16) / 255
			return part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4
		})
		return 0.2126 * red + 0.7152 * green + 0.0722 * blue > 0.179 ? '#000000' : '#ffffff'
	}

	// Links to the files of other documents, which open as those of the similar documents do.
	function documentsOf(documents) {
		const list = element('ul', 'documents')
		for (const { title, file } of documents) {
			const link = element('a', 'link', title)
			link.href = window.OC.generateUrl('/f/' + file)
			list.append(element('li', 'document', link))
		}
		return list
	}

	// The value of a custom field, by the kind that the server names.
	function valueOf(field) {
		switch (field.kind) {
		case 'flag':
			return field.value ? translate('Yes') : translate('No')
		case 'number':
			return numberIn(field.value, { maximumFractionDigits: 20 })
		case 'money':
			return numberIn(field.value, /^[A-Z]{3}$/.test(field.currency)
				? { style: 'currency', currency: field.currency }
				: { minimumFractionDigits: 2 })
		case 'link': {
			const link = element('a', 'link', field.value)
			link.href = field.value
			link.target = '_blank'
			link.rel = 'noopener noreferrer'
			return link
		}
		case 'documents':
			return documentsOf(field.value)
		default:
			return field.value
		}
	}

	function tagsOf(tags) {
		const list = element('ul', 'tags')
		for (const tag of tags) {
			const item = element('li', 'tag', tag.name)
			if (tag.color !== '') {
				item.style.backgroundColor = tag.color
				item.style.color = textColorOn(tag.color)
			}
			list.append(item)
		}
		return list
	}

	// The notes of the document, the newest first as the server sends them, each with who wrote
	// it and when.
	function notesOf(notes) {
		const list = element('ul', 'notes')
		for (const { text, author, created } of notes) {
			const by = [author, created].filter((part) => part !== '').join(' · ')
			list.append(element('li', 'note', element('p', 'note-text', text), ...(by === '' ? [] : [element('p', 'note-by', by)])))
		}
		return list
	}

	// What Paperless knows, as pairs of a name and a value, without the empty ones. The tags,
	// the archive serial number, the custom fields and the notes come only while the
	// administrators let the tab show them.
	function factsOf(known) {
		return [
			[translate('Date'), known.created],
			[translate('Correspondent'), known.correspondent],
			[translate('Document type'), known.documentType],
			[translate('Tags'), known.tags?.length > 0 ? tagsOf(known.tags) : ''],
			[translate('Archive serial number'), known.archiveNumber === undefined || known.archiveNumber === null ? '' : String(known.archiveNumber)],
			...(known.fields ?? []).map((field) => [field.name, valueOf(field)]),
			[translate('Notes'), known.notes?.length > 0 ? notesOf(known.notes) : ''],
		].filter(([, value]) => value !== '')
	}

	// The message for an answer of Nextcloud without the document, as in the dialog of files.js.
	function failureMessage(response) {
		if (response.status === 401 || response.status === 412) {
			return translate('Your session has expired. Reload the page and try again.')
		}
		if (response.status === 503
			&& (response.headers.get('X-Nextcloud-Maintenance-Mode') === '1' || response.headers.has('Retry-After'))) {
			return translate('Nextcloud is in maintenance mode, for example for an upgrade. Try again in a few minutes.')
		}
		if (response.ok) {
			return translate('Nextcloud gave an unexpected answer. Reload the page and try again.')
		}

		return translate('The request failed (HTTP {status}).', { status: response.status })
	}

	// What the server says about the file: its document, or null for none that the user may
	// see. Throws the message to show for anything else.
	async function documentOf(fileId, signal) {
		let response
		try {
			response = await window.fetch(window.OC.generateUrl('/apps/' + APP + '/files/' + fileId + '/document'), {
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { Accept: 'application/json', requesttoken: window.OC.requestToken },
				signal,
			})
		} catch {
			throw new Error(translate('Nextcloud could not be reached. Check your connection and try again.'))
		}
		let answer = null
		try {
			answer = response.ok ? await response.json() : null
		} catch {
			// The HTML page of maintenance mode or of a proxy, which failureMessage() names.
		}
		if (answer?.state === 'away') {
			throw new Error(translate('Paperless can\'t be reached right now. Try again in a moment.'))
		}
		if (answer?.state === 'document') {
			return answer.document
		}
		if (answer?.state === 'none') {
			return null
		}
		throw new Error(failureMessage(response))
	}

	// The tab itself. The sidebar sets its properties again with every change of the file, such
	// as a star, so it asks only when another file or another name comes.
	class DocumentTab extends window.HTMLElement {
		#node = null
		#active = false
		// The file that the tab shows or asks for, null while there is none.
		#shown = null
		#request = null
		#timer = null
		#body = element('div', 'body')
		#status = element('p', 'status')

		get node() {
			return this.#node
		}

		set node(node) {
			this.#node = node ?? null
			this.#update()
		}

		get active() {
			return this.#active
		}

		set active(active) {
			this.#active = active === true
			this.#update()
		}

		connectedCallback() {
			// The status stays in the page while its text changes, so that a screen reader says it.
			this.#status.setAttribute('role', 'status')
			this.replaceChildren(this.#status, this.#body)
			this.#update()
		}

		disconnectedCallback() {
			this.#forget()
		}

		#forget() {
			window.clearTimeout(this.#timer)
			this.#request?.abort()
			this.#request = null
			this.#shown = null
		}

		#update() {
			if (!this.isConnected || !this.#active || this.#node === null) {
				return
			}
			const file = fileIdOf(this.#node)
			const key = file + '/' + this.#node.basename
			if (key === this.#shown) {
				return
			}
			const first = this.#shown === null
			this.#forget()
			this.#shown = key
			this.#body.replaceChildren()
			if (file === null) {
				this.#show('empty', this.#none())
				return
			}
			this.#show('pending', translate('Asking Paperless…'))
			if (first) {
				this.#load(file)
			} else {
				this.#timer = window.setTimeout(() => this.#load(file), SWITCH_AFTER)
			}
		}

		#show(kind, text) {
			this.#status.dataset.kind = kind
			this.#status.textContent = text
		}

		// The same for a file whose document the user may not see, one of a document that
		// Paperless doesn't have, and one that somebody only gave such a name.
		#none() {
			return translate('This file stands for no Paperless document that you can see. A number such as [P412] in its name is not enough for that: the file has to belong to the archive.')
		}

		async #load(file) {
			const request = this.#request = new window.AbortController()
			let known
			try {
				known = await documentOf(file, request.signal)
			} catch (error) {
				if (request === this.#request) {
					this.#fail(file, error.message)
				}
				return
			}
			// Another file came meanwhile, whose answer is on its way.
			if (request !== this.#request) {
				return
			}
			if (known === null) {
				this.#show('empty', this.#none())
				return
			}
			this.#show('done', '')
			this.#body.replaceChildren(...this.#describe(known))
		}

		#fail(file, message) {
			this.#show('error', message)
			const again = element('button', 'button', translate('Try again'))
			again.type = 'button'
			again.addEventListener('click', () => {
				// The button goes, so the focus moves to the tab, not to the top of the page.
				this.tabIndex = -1
				this.focus()
				this.#body.replaceChildren()
				this.#show('pending', translate('Asking Paperless…'))
				return this.#load(file)
			})
			this.#body.replaceChildren(again)
		}

		#describe(known) {
			const facts = element('dl', 'facts')
			for (const [name, value] of factsOf(known)) {
				facts.append(element('div', 'fact', element('dt', 'name', name), element('dd', 'value', value)))
			}
			const similar = element('button', 'button', icon(SIMILAR_ICON), translate('Find similar documents'))
			similar.type = 'button'
			// files.js has the dialog, and listens for this.
			similar.addEventListener('click', () => window.dispatchEvent(new window.CustomEvent(APP + ':similar', {
				detail: { file: this.#node.basename, document: String(known.id) },
			})))
			const actions = element('div', 'actions', similar)
			if (known.link !== '') {
				const link = element('a', 'button', icon(OPEN_ICON), translate('Open in Paperless'))
				link.href = known.link
				link.target = '_blank'
				link.rel = 'noopener noreferrer'
				actions.append(link)
			}
			return [element('h3', 'title', known.title), facts, actions]
		}
	}

	const tab = {
		id: APP,
		displayName: translate('Paperless'),
		iconSvgInline: ICON,
		// Behind Sharing and Comments, before Versions of Nextcloud.
		order: 70,
		tagName: TAG,
		// As for the action of files.js: a file with a marker, outside the trash bin. From
		// Nextcloud 35 on, an app that shows the sidebar on its own page has no view.
		enabled: ({ node, view }) => view?.id !== 'trashbin'
			&& node.type === 'file'
			&& /\[P[1-9][0-9]{0,17}\]/.test(node.basename)
			&& !isPublicShare(),
		onInit: async () => {
			window.customElements.define(TAG, DocumentTab)
		},
	}

	// The keys of the tab stay in it, as those of the dialog in files.js: Enter on a button of the
	// tab would otherwise open the file in Files. Tab and Escape belong to the sidebar, which
	// keeps the focus in it on a phone and closes.
	window.addEventListener('keydown', (event) => {
		if (!['Escape', 'Tab'].includes(event.key) && event.target?.closest?.(TAG)) {
			event.stopImmediatePropagation()
		}
	}, true)

	// The registry of @nextcloud/files 4, which Files creates when this script was first; the
	// sidebar reads it each time that it opens for a file.
	window._nc_files_scope = window._nc_files_scope || {}
	const scope = window._nc_files_scope.v4_0 = window._nc_files_scope.v4_0 || {}
	scope.filesSidebarTabs = scope.filesSidebarTabs || new Map()
	if (!scope.filesSidebarTabs.has(tab.id)) {
		scope.filesSidebarTabs.set(tab.id, tab)
	}
})()
