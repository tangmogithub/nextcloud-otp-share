/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Files sidebar tab: create, list and revoke OTP share links for the
 * selected file or folder. Plain web component, no framework.
 */
import { registerSidebarTab } from '@nextcloud/files'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/><circle cx="12" cy="16" r="1.6" fill="currentColor" stroke="none"/></svg>'

class OtpShareSidebarTab extends HTMLElement {
	constructor() {
		super()
		this._node = null
		this._links = []
		this._createdUrl = ''
		this._error = ''
		this._audit = {}
	}

	set node(value) {
		this._node = value
		this._createdUrl = ''
		this._error = ''
		this._audit = {}
		this.render()
		this.loadLinks()
	}

	get node() {
		return this._node
	}

	// Properties set by the Files app; not used directly.
	set folder(_value) {}
	set view(_value) {}
	set active(_value) {}

	connectedCallback() {
		this.render()
	}

	async loadLinks() {
		if (!this._node?.fileid) {
			return
		}
		try {
			const { data } = await axios.get(generateUrl('/apps/otp_share/api/links'), {
				params: { fileId: this._node.fileid },
			})
			this._links = data.links ?? []
		} catch (e) {
			this._error = 'Could not load OTP links.'
		}
		this.render()
	}

	async loadAudit(id) {
		if (this._audit[id]) {
			return
		}
		try {
			const { data } = await axios.get(generateUrl(`/apps/otp_share/api/links/${id}/audit`))
			this._audit[id] = data.entries ?? []
		} catch (e) {
			this._audit[id] = []
			this._error = 'Could not load history.'
		}
		this.render()
		const details = this.querySelector(`details[data-audit="${id}"]`)
		if (details) {
			details.open = true
		}
	}

	async createLink() {
		if (!this._node?.fileid) {
			return
		}
		this._error = ''
		try {
			const { data } = await axios.post(generateUrl('/apps/otp_share/api/links'), {
				fileId: this._node.fileid,
			})
			this._createdUrl = data.url
			await this.loadLinks()
		} catch (e) {
			this._error = 'Could not create an OTP link.'
			this.render()
		}
	}

	async revokeLink(id) {
		try {
			await axios.delete(generateUrl(`/apps/otp_share/api/links/${id}`))
			await this.loadLinks()
		} catch (e) {
			this._error = 'Could not revoke the link.'
			this.render()
		}
	}

	render() {
		const name = this._node?.basename ?? ''
		const linksHtml = this._links.map((link) => {
			const expiry = link.expiresAt
				? new Date(link.expiresAt * 1000).toLocaleDateString()
				: 'never'
			const status = link.revoked ? 'revoked' : `expires ${expiry}`
			const revoke = link.revoked
				? ''
				: `<button type="button" data-revoke="${link.id}">Revoke</button>`
			return `<li>#${link.id} · ${status} · ${link.downloadCount} download(s) ${revoke}<details data-audit="${link.id}"><summary>History</summary><ul class="otp-share-audit-list"></ul></details></li>`
		}).join('')

		this.innerHTML = `
			<div class="otp-share-sidebar">
				<p>Recipients must enter an email address at an approved domain
				and a one-time code before they can open <strong></strong>.</p>
				<button type="button" class="primary" data-create>Create OTP link</button>
				${this._createdUrl ? `
					<label>New link (shown once, copy it now)
						<input type="text" readonly data-url>
					</label>` : ''}
				${this._error ? `<p class="otp-share-error"></p>` : ''}
				${this._links.length ? `<ul>${linksHtml}</ul>` : '<p>No OTP links yet.</p>'}
			</div>`

		// Set user-controlled strings via textContent/value, never innerHTML.
		const strong = this.querySelector('strong')
		if (strong) {
			strong.textContent = name
		}
		const urlInput = this.querySelector('[data-url]')
		if (urlInput) {
			urlInput.value = this._createdUrl
			urlInput.addEventListener('click', () => urlInput.select())
		}
		const errorEl = this.querySelector('.otp-share-error')
		if (errorEl) {
			errorEl.textContent = this._error
		}
		this.querySelector('[data-create]')?.addEventListener('click', () => this.createLink())
		this.querySelectorAll('[data-revoke]').forEach((button) => {
			button.addEventListener('click', () => this.revokeLink(button.dataset.revoke))
		})

		const auditLabels = {
			code_requested: 'Code requested',
			verified: 'Verified',
			verify_failed: 'Verification failed',
			verify_locked: 'Verification locked',
			view: 'Viewed',
			download: 'Downloaded',
			code_request_rejected: 'Code request rejected',
		}
		this.querySelectorAll('details[data-audit]').forEach((details) => {
			const id = details.dataset.audit
			const list = details.querySelector('.otp-share-audit-list')
			const entries = this._audit[id]
			if (list && entries) {
				list.textContent = ''
				if (entries.length === 0) {
					const li = document.createElement('li')
					li.textContent = 'No activity yet.'
					list.appendChild(li)
				}
				entries.slice(0, 20).forEach((entry) => {
					const li = document.createElement('li')
					const when = entry.createdAt ? new Date(entry.createdAt * 1000).toLocaleString() : (entry.created_at ?? entry.timestamp ?? entry.time ?? '')
					const event = entry.event ?? entry.action ?? entry.type ?? ''
					const label = auditLabels[event] ?? event
					li.textContent = [when, label, entry.email].filter(Boolean).join(' \u00b7 ')
					list.appendChild(li)
				})
			}
			details.addEventListener('toggle', () => {
				if (details.open && !this._audit[id]) {
					this.loadAudit(id)
				}
			})
		})
	}
}

registerSidebarTab({
	id: 'otp_share',
	displayName: 'OTP Share',
	iconSvgInline: ICON,
	order: 60,
	tagName: 'otp_share-files-sidebar-tab',
	enabled: (context) => Boolean(context.node?.fileid),
	onInit: async () => {
		if (!customElements.get('otp_share-files-sidebar-tab')) {
			customElements.define('otp_share-files-sidebar-tab', OtpShareSidebarTab)
		}
	},
})
