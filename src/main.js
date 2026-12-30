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

const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>'
const EVENT_LABELS = {
	created: 'Link created',
	revoked: 'Link revoked',
	otp_requested: 'Code requested',
	otp_verified: 'Code verified',
	otp_failed: 'Code failed',
	link_viewed: 'Link viewed',
	file_viewed: 'File viewed',
	file_downloaded: 'File downloaded',
	zip_downloaded: 'ZIP downloaded',
}

function esc(value) {
	return String(value ?? '').replace(/[&<>"']/g, (c) => ({
		'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
	}[c]))
}

function fmtDate(ts) {
	if (!ts) return '—'
	return new Date(ts * 1000).toLocaleString()
}

function isoDay(date) {
	const pad = (n) => String(n).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function personLabel(entry) {
	return entry.email || entry.name || 'Unknown'
}

class OtpShareSidebarTab extends HTMLElement {
	constructor() {
		super()
		this._node = null
		this._links = []
		this._createdUrl = ''
		this._createdExpiry = null
		this._copied = false
		this._error = ''
		this._audit = {}
		this._historyOpen = new Set()
		this._filters = {}
		this._defaultDays = null
		this._expiryChoice = 'default'
		this._customDate = ''
	}

	set node(value) {
		this._node = value
		this._createdUrl = ''
		this._createdExpiry = null
		this._copied = false
		this._error = ''
		this._audit = {}
		this._historyOpen = new Set()
		this._filters = {}
		this._expiryChoice = 'default'
		this._customDate = ''
		this.render()
		this.load()
	}

	get node() { return this._node }

	async load() {
		if (!this._node) return
		try {
			const { data } = await axios.get(generateUrl('/apps/otp_share/api/links'), {
				params: { fileId: this._node.fileid },
			})
			this._links = data.links || []
			const def = data.defaultExpiryDays ?? data.default_expiry_days
			if (typeof def === 'number' && def >= 0) {
				this._defaultDays = def
				if (this._expiryChoice === 'default' && [1, 7, 30].includes(def)) {
					this._expiryChoice = String(def)
				}
			}
		} catch (e) {
			this._error = e.response?.data?.error || 'Could not load links.'
		}
		this.render()
	}

	async create() {
		this._error = ''
		const payload = { fileId: this._node.fileid }
		if (this._expiryChoice === 'custom') {
			if (!this._customDate) {
				this._error = 'Choose a custom expiry date.'
				this.render()
				return
			}
			payload.expiryDate = this._customDate
		} else if (this._expiryChoice !== 'default') {
			payload.expiryDays = parseInt(this._expiryChoice, 10)
		}
		try {
			const { data } = await axios.post(generateUrl('/apps/otp_share/api/links'), payload)
			this._createdUrl = data.url || ''
			this._createdExpiry = data.link?.expiresAt ?? data.expiresAt ?? null
			this._copied = false
			await this.load()
		} catch (e) {
			this._error = e.response?.data?.error || 'Could not create link.'
			this.render()
		}
	}

	async copyCreated() {
		const input = this.querySelector('.otp-share-copy-field')
		let ok = false
		try {
			await navigator.clipboard.writeText(this._createdUrl)
			ok = true
		} catch (e) {
			if (input) {
				input.focus()
				input.select()
				try { ok = document.execCommand('copy') } catch (err) { ok = false }
			}
		}
		this._copied = ok
		this.render()
		if (ok) {
			setTimeout(() => { this._copied = false; this.render() }, 3000)
		}
	}

	async revoke(id) {
		if (!window.confirm('Revoke this link? Anyone using it will lose access immediately.')) return
		try {
			await axios.delete(generateUrl(`/apps/otp_share/api/links/${id}`))
			await this.load()
		} catch (e) {
			this._error = e.response?.data?.error || 'Could not revoke link.'
			this.render()
		}
	}

	async toggleHistory(id) {
		if (this._historyOpen.has(id)) {
			this._historyOpen.delete(id)
			this.render()
			return
		}
		this._historyOpen.add(id)
		this.render()
		if (!this._audit[id]) {
			try {
				const { data } = await axios.get(generateUrl(`/apps/otp_share/api/links/${id}/audit`))
				this._audit[id] = data
			} catch (e) {
				this._audit[id] = { entries: [], error: 'Could not load history.' }
			}
			this.render()
		}
	}

	expiryHtml() {
		const tomorrow = new Date()
		tomorrow.setDate(tomorrow.getDate() + 1)
		const max = new Date()
		max.setDate(max.getDate() + 365)
		const chips = []
		if (this._defaultDays === null || ![1, 7, 30].includes(this._defaultDays)) {
			const label = this._defaultDays === null
				? 'Default'
				: `Default (${this._defaultDays} day${this._defaultDays === 1 ? '' : 's'})`
			chips.push({ value: 'default', label })
		}
		chips.push(
			{ value: '1', label: '1 day' },
			{ value: '7', label: '7 days' },
			{ value: '30', label: '30 days' },
			{ value: 'custom', label: 'Custom' },
		)
		const chipHtml = chips.map((chip) => `
			<button type="button" class="otp-share-chip${this._expiryChoice === chip.value ? ' is-selected' : ''}"
				data-expiry="${chip.value}" aria-pressed="${this._expiryChoice === chip.value}">${esc(chip.label)}</button>`).join('')
		const custom = this._expiryChoice === 'custom' ? `
			<label class="otp-share-custom-date">Expiry date
				<input type="date" class="otp-share-date-input" min="${isoDay(tomorrow)}" max="${isoDay(max)}" value="${esc(this._customDate)}">
			</label>` : ''
		return `<div class="otp-share-expiry"><span class="otp-share-expiry-label">Link expiry</span>
			<div class="otp-share-chips">${chipHtml}</div>${custom}</div>`
	}

	copyBoxHtml() {
		if (!this._createdUrl) return ''
		return `<div class="otp-share-copy-box">
			<strong>Copy this link now</strong>
			<p class="otp-share-copy-warning">This link is shown only once. Copy it now — it cannot be shown again.</p>
			<p class="otp-share-meta">Expires: ${esc(fmtDate(this._createdExpiry))}</p>
			<input type="text" readonly class="otp-share-copy-field" value="${esc(this._createdUrl)}">
			<button type="button" class="primary otp-share-copy-button" data-action="copy">${this._copied ? 'Copied ✓' : 'Copy link'}</button>
			<button type="button" data-action="dismiss-copy">Done</button>
		</div>`
	}

	summaryHtml(data) {
		const entries = data.entries || []
		const s = data.summary || {}
		const count = (types) => entries.filter((e) => types.includes(e.event)).length
		const views = s.views ?? count(['link_viewed', 'file_viewed'])
		const downloads = s.downloads ?? count(['file_downloaded'])
		const zip = s.zipDownloads ?? s.zip_downloads ?? count(['zip_downloaded'])
		const people = s.people ?? s.uniquePeople ?? new Set(entries.map((e) => personLabel(e))).size
		const integrity = data.integrity
		const integrityLabel = integrity
			? (integrity.valid ? 'Integrity ✓ verified' : 'Integrity ✗ check failed')
			: 'Integrity —'
		const chip = (label, value) => `<span class="otp-share-summary-chip"><strong>${esc(value)}</strong> ${esc(label)}</span>`
		return `<div class="otp-share-summary">
			${chip('views', views)}${chip('people', people)}${chip('downloads', downloads)}${chip('ZIP', zip)}
			<span class="otp-share-summary-chip otp-share-integrity${integrity && !integrity.valid ? ' is-bad' : ''}">${esc(integrityLabel)}</span>
		</div>`
	}

	byPersonHtml(data) {
		const rows = data.summary?.byPerson || data.summary?.by_person || []
		if (!rows.length) return ''
		const body = rows.map((row) => `<tr>
			<td>${esc(row.email || row.name || 'Unknown')}${row.name && row.email ? `<br><span class="otp-share-meta">${esc(row.name)}</span>` : ''}</td>
			<td>${esc(row.views ?? 0)}</td><td>${esc(row.downloads ?? 0)}</td>
			<td>${esc(row.zipDownloads ?? row.zip_downloads ?? 0)}</td>
			<td>${esc(fmtDate(row.lastSeen ?? row.last_seen))}</td></tr>`).join('')
		return `<div class="otp-share-table-wrap"><table class="otp-share-table">
			<thead><tr><th>Person</th><th>Views</th><th>Downloads</th><th>ZIP</th><th>Last seen</th></tr></thead>
			<tbody>${body}</tbody></table></div>`
	}

	timelineHtml(id, data) {
		const entries = data.entries || []
		const filter = this._filters[id] || 'all'
		const shown = filter === 'all' ? entries : entries.filter((e) => e.event === filter)
		if (!shown.length) return '<p class="otp-share-meta">No events match this filter.</p>'
		const groups = new Map()
		for (const entry of shown) {
			const day = new Date(entry.createdAt * 1000).toLocaleDateString()
			if (!groups.has(day)) groups.set(day, [])
			groups.get(day).push(entry)
		}
		return [...groups.entries()].map(([day, dayEntries]) => `
			<div class="otp-share-day"><h5>${esc(day)}</h5><ul class="otp-share-timeline">
			${dayEntries.map((entry) => `<li>
				<span class="otp-share-event-time">${esc(new Date(entry.createdAt * 1000).toLocaleTimeString())}</span>
				<strong>${esc(EVENT_LABELS[entry.event] || entry.event)}</strong>
				<span>${esc(personLabel(entry))}</span>
				${entry.detail ? `<span class="otp-share-meta">${esc(entry.detail)}</span>` : ''}
				${entry.ip ? `<span class="otp-share-meta">${esc(entry.ip)}</span>` : ''}
				${entry.userAgent ? `<span class="otp-share-meta otp-share-ua">${esc(entry.userAgent)}</span>` : ''}
			</li>`).join('')}
			</ul></div>`).join('')
	}

	historyHtml(link) {
		if (!this._historyOpen.has(link.id)) return ''
		const data = this._audit[link.id]
		if (!data) return '<p class="otp-share-meta">Loading history…</p>'
		if (data.error) return `<p class="otp-share-error">${esc(data.error)}</p>`
		const entries = data.entries || []
		const types = [...new Set(entries.map((e) => e.event))]
		const filter = this._filters[link.id] || 'all'
		const options = ['all', ...types].map((type) => `
			<option value="${esc(type)}"${filter === type ? ' selected' : ''}>${type === 'all' ? 'All events' : esc(EVENT_LABELS[type] || type)}</option>`).join('')
		return `<div class="otp-share-history">
			${this.summaryHtml(data)}
			${this.byPersonHtml(data)}
			<div class="otp-share-history-tools">
				<label>Event <select data-filter="${link.id}">${options}</select></label>
				<button type="button" data-export="${link.id}">Export CSV</button>
			</div>
			${this.timelineHtml(link.id, data)}
		</div>`
	}

	linkHtml(link) {
		const expired = link.expiresAt && link.expiresAt * 1000 < Date.now()
		const status = link.revokedAt ? 'Revoked' : (expired ? 'Expired' : 'Active')
		const open = this._historyOpen.has(link.id)
		return `<li class="otp-share-link">
			<div class="otp-share-link-row">
				<span class="otp-share-status is-${status.toLowerCase()}">${status}</span>
				<span class="otp-share-meta">Created ${esc(fmtDate(link.createdAt))} · Expires ${esc(fmtDate(link.expiresAt))}</span>
			</div>
			<div class="otp-share-link-actions">
				<button type="button" data-history="${link.id}" aria-expanded="${open}">${open ? 'Hide history' : 'History'}</button>
				${!link.revokedAt && !expired ? `<button type="button" data-revoke="${link.id}">Revoke</button>` : ''}
			</div>
			${this.historyHtml(link)}
		</li>`
	}

	render() {
		if (!this._node) { this.innerHTML = ''; return }
		this.innerHTML = `<div class="otp-share-tab">
			<p>Create a secure link. Recipients enter their email, receive a one-time code, and can then view or download this ${this._node.type === 'folder' ? 'folder' : 'file'}.</p>
			${this.expiryHtml()}
			<button type="button" class="primary" data-action="create">Create OTP link</button>
			${this.copyBoxHtml()}
			${this._error ? `<p class="otp-share-error">${esc(this._error)}</p>` : ''}
			${this._links.length ? `<ul class="otp-share-links">${this._links.map((link) => this.linkHtml(link)).join('')}</ul>` : '<p class="otp-share-meta">No links yet for this item.</p>'}
			<p><a href="${generateUrl('/apps/otp_share/manage')}" target="_blank" rel="noreferrer">Manage all my OTP links</a></p>
		</div>`
		this.querySelector('[data-action="create"]')?.addEventListener('click', () => this.create())
		this.querySelector('[data-action="copy"]')?.addEventListener('click', () => this.copyCreated())
		this.querySelector('[data-action="dismiss-copy"]')?.addEventListener('click', () => {
			this._createdUrl = ''; this._copied = false; this.render()
		})
		this.querySelector('.otp-share-copy-field')?.addEventListener('click', (e) => e.target.select())
		this.querySelectorAll('[data-expiry]').forEach((el) => el.addEventListener('click', () => {
			this._expiryChoice = el.dataset.expiry
			this.render()
		}))
		this.querySelector('.otp-share-date-input')?.addEventListener('change', (e) => {
			this._customDate = e.target.value
		})
		this.querySelectorAll('[data-revoke]').forEach((el) => el.addEventListener('click', () => this.revoke(el.dataset.revoke)))
		this.querySelectorAll('[data-history]').forEach((el) => el.addEventListener('click', () => this.toggleHistory(el.dataset.history)))
		this.querySelectorAll('[data-filter]').forEach((el) => el.addEventListener('change', () => {
			this._filters[el.dataset.filter] = el.value
			this.render()
		}))
		this.querySelectorAll('[data-export]').forEach((el) => el.addEventListener('click', () => {
			window.open(generateUrl(`/apps/otp_share/api/links/${el.dataset.export}/audit/export`), '_blank')
		}))
	}
}

if (!customElements.get('otp-share-sidebar-tab')) {
	customElements.define('otp-share-sidebar-tab', OtpShareSidebarTab)
}

registerSidebarTab({
	id: 'otp-share',
	displayName: 'OTP Share',
	iconSvgInline: ICON,
	tagName: 'otp-share-sidebar-tab',
	order: 50,
	enabled: () => true,
})
