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
	code_requested: 'Code requested',
	code_request_rejected: 'Code request rejected',
	verified: 'Verified',
	code_verified: 'Verified',
	verify_failed: 'Verification failed',
	verify_locked: 'Verification locked',
	link_viewed: 'Link viewed',
	view: 'Viewed',
	download: 'Downloaded',
	zip: 'ZIP downloaded',
}

function esc(value) {
	return String(value ?? '').replace(/[&<>"']/g, (c) => ({
		'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
	}[c]))
}

let userTimezone; function fmtDate(ts) {
	if (!ts) return '—'
	try { const parts = {}; new Intl.DateTimeFormat('en-GB', { timeZone: userTimezone, day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZoneName: 'longOffset' }).formatToParts(new Date(ts * 1000)).forEach((p) => { parts[p.type] = p.value }); const label = (parts.timeZoneName || 'GMT').replace(/^GMT$/, 'GMT+0').replace(/^GMT([+-])0(\d)(?::00)?$/, 'GMT$1$2').replace(/:00$/, ''); return `${parts.day}/${parts.month}/${parts.year} ${parts.hour}:${parts.minute} ${label}` } catch (e) { return new Date(ts * 1000).toLocaleString() }
}

function isoDay(date) {
	const pad = (n) => String(n).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function personLabel(entry) {
	return entry.email || entry.userId || 'Unknown'
}

function parseRecipientsInput(raw) {
	const value = String(raw || '').trim()
	if (!value) return { entries: [], error: '' }
	const entries = value.split(',').map((entry) => entry.trim().toLowerCase().replace(/^\*@/, '').replace(/^@/, ''))
	if (entries.length > 50) return { entries, error: 'A link can be restricted to at most 50 recipients.' }
	const domainRe = /^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/
	for (const entry of entries) {
		const valid = entry.includes('@')
			? /^[^\s@]+@[^\s@]+$/.test(entry) && domainRe.test(entry.split('@')[1])
			: domainRe.test(entry)
		if (!valid) return { entries, error: `Invalid recipient "${entry}". Use an email address or a domain such as partner.com.` }
	}
	return { entries: [...new Set(entries)], error: '' }
}

// Recipient builder (1.7.0): domain = Everyone @domain (WHOLE DOMAIN); email = SPECIFIC PERSON; mixing allowed.
function recipientLabel(entry) { return entry.includes('@') ? entry + ' (SPECIFIC PERSON)' : 'Everyone @' + entry + ' (WHOLE DOMAIN)' }
function validateRecipientAddition(entry, entries) {
	if (entries.includes(entry)) return 'Duplicate: ' + recipientLabel(entry) + ' is already added.'
	if (entry.includes('@')) { const domain = entry.split('@')[1]; if (entries.includes(domain)) return 'Covered: ' + entry + ' is already covered by Everyone @' + domain + ' (WHOLE DOMAIN).' }
	else { const covered = entries.find((e) => e.endsWith('@' + entry)); if (covered) return 'Covered: Everyone @' + entry + ' (WHOLE DOMAIN) already covers ' + covered + ' — remove that chip first.' }
	return ''
}
function renderMessagePreview(template, vars) { let out = String(template || ''); for (const key of Object.keys(vars)) out = out.split('{' + key + '}').join(vars[key]); return out }
function maskedRecipientsHint(entries) {
	const masked = (entries || []).map((entry) => {
		if (!entry.includes('@')) return `*@${entry}`
		const [local, domain] = entry.split('@')
		return `${local.length <= 2 ? `${local[0]}***` : `${local[0]}***${local[local.length - 1]}`}@${domain}`
	})
	if (!masked.length) return ''
	return masked.slice(0, 3).join(', ') + (masked.length > 3 ? ` and ${masked.length - 3} more` : '')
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
			this._recipients = ''
			this._createdRecipients = ''
			this._allowedDomains = []; this._recipientEntries = []; this._recipientError = ''; this._message = ''; this._otpEmailMessage = ''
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
			this._recipients = ''
			this._createdRecipients = ''
			this._allowedDomains = []; this._recipientEntries = []; this._recipientError = ''; this._message = ''; this._otpEmailMessage = ''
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
			userTimezone = data.timezone || userTimezone; this._links = data.links || []
				this._allowedDomains = data.allowedDomains || []; this._otpEmailMessage = data.otpEmailMessage || ''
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
		const pending = this.querySelector('.otp-share-recipients-input')?.value.trim(); if (pending) { this.addRecipient(pending); if (this._recipientError) return } const recipients = { entries: this._recipientEntries, error: this._recipientError }
			if (recipients.error) {
				this._error = recipients.error
				this.render()
				return
			}
			const payload = { fileId: this._node.fileid, recipients: recipients.entries.join(', '), message: this._message.trim() || null }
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
					this._createdRecipients = data.link?.recipients || recipients.entries.join(', ')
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
			await navigator.clipboard.writeText(this.createdMessage())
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

	createdMessage() {
			const entries = parseRecipientsInput(this._createdRecipients).entries
			const hint = entries.length ? maskedRecipientsHint(entries) : maskedRecipientsHint(this._allowedDomains)
			const allowed = hint ? `Only ${hint} can request a code for this link.` : 'Only recipients on the admin allowed domains can request a code for this link.'
			return `Hello, I have shared a file with you using OTP Share:
${this._createdUrl}

Open the link and request a one-time code (OTP) by email to access it. ${allowed}
This link expires: ${fmtDate(this._createdExpiry)}.`
		}

		copyBoxHtml() {
		if (!this._createdUrl) return ''
		return `<div class="otp-share-copy-box">
			<strong>Copy this message now</strong>
			<p class="otp-share-copy-warning">This link is shown only once. Copy it now — it cannot be shown again.</p>
			<p class="otp-share-meta">Expires: ${esc(fmtDate(this._createdExpiry))}</p>
			<textarea readonly rows="7" class="otp-share-copy-field otp-share-copy-message">${esc(this.createdMessage())}</textarea>
			<button type="button" class="primary otp-share-copy-button" data-action="copy">${this._copied ? 'Copied ✓' : 'Copy message'}</button>
			<button type="button" data-action="dismiss-copy">Done</button>
		</div>`
	}

	summaryHtml(data) {
		const s = data.summary || {}
		const totals = s.totals || {}
		const integrity = data.integrity
		const integrityLabel = integrity
			? (integrity.ok ? 'Integrity ✓ verified' : 'Integrity ✗ check failed')
			: 'Integrity —'
		const chip = (label, value) => `<span class="otp-share-summary-chip"><strong>${esc(value ?? 0)}</strong> ${esc(label)}</span>`
		return `<div class="otp-share-summary">
			${chip('views', totals.views)}${chip('people', s.uniquePeople)}${chip('downloads', totals.downloads)}${chip('ZIP', totals.zipDownloads)}
			<span class="otp-share-summary-chip otp-share-integrity${integrity && !integrity.ok ? ' is-bad' : ''}">${esc(integrityLabel)}</span>
		</div>`
	}

	byPersonHtml(data) {
		const rows = data.summary?.byPerson || []
		if (!rows.length) return ''
		const body = rows.map((row) => `<tr>
			<td>${esc(row.email || 'Unknown')}</td>
			<td>${esc(row.views ?? 0)}</td><td>${esc(row.downloads ?? 0)}</td>
			<td>${esc(row.zipDownloads ?? 0)}</td>
			<td>${esc(fmtDate(row.lastSeen))}</td></tr>`).join('')
		return `<div class="otp-share-table-wrap"><table class="otp-share-table">
			<thead><tr><th>Person</th><th>Views</th><th>Downloads</th><th>ZIP</th><th>Last seen</th></tr></thead>
			<tbody>${body}</tbody></table></div>`
	}

	timelineHtml(id, data) {
		const entries = data.entries || []
		const filter = this._filters[id] || 'all'
		const shown = filter === 'all' ? entries : entries.filter((e) => e.action === filter)
		if (!shown.length) return '<p class="otp-share-meta">No events match this filter.</p>'
		const groups = new Map()
		for (const entry of shown) {
			const day = fmtDate(entry.createdAt).slice(0, 10)
			if (!groups.has(day)) groups.set(day, [])
			groups.get(day).push(entry)
		}
		return [...groups.entries()].map(([day, dayEntries]) => `
			<div class="otp-share-day"><h5>${esc(day)}</h5><ul class="otp-share-timeline">
			${dayEntries.map((entry) => `<li>
				<span class="otp-share-event-time">${esc(fmtDate(entry.createdAt))}</span>
				<strong>${esc(EVENT_LABELS[entry.action] || entry.action)}</strong>
				<span>${esc(personLabel(entry))}</span>
				${entry.filePath ? `<span class="otp-share-meta">${esc(entry.filePath)}</span>` : ''}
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
		const types = [...new Set(entries.map((e) => e.action))]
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
			<p class="otp-share-meta otp-share-recipients">${link.recipients ? `Restricted to: ${esc(link.recipients)}` : `Default allowed email domains (policy): ${esc(this._allowedDomains.length ? this._allowedDomains.join(', ') : 'none configured')}`}</p>
			<div class="otp-share-link-actions">
				<button type="button" data-history="${link.id}" aria-expanded="${open}">${open ? 'Hide history' : 'History'}</button>
				${!link.revokedAt && !expired ? `<button type="button" data-revoke="${link.id}">Revoke</button>` : ''}
			</div>
			${this.historyHtml(link)}
		</li>`
	}

	addRecipient(raw) {
		const parts = String(raw || '').split(/[,;]/).map((s) => s.trim()).filter(Boolean)
		if (!parts.length) { this._recipientError = 'Invalid: enter a domain (@domain) or an email address.'; this.render(); return }
		for (const part of parts) {
			const parsed = parseRecipientsInput(part)
			if (parsed.error || !parsed.entries.length) { this._recipientError = 'Invalid: ' + part + ' is not a valid domain or email address.'; this.render(); return }
			for (const entry of parsed.entries) { const err = validateRecipientAddition(entry, this._recipientEntries); if (err) { this._recipientError = err; this.render(); return } this._recipientEntries.push(entry) }
		}
		this._recipientError = ''; this.render(); this.querySelector('.otp-share-recipients-input')?.focus()
	}
	recipientsBuilderHtml() {
		const d = this._allowedDomains[0] || 'example.com'
		const chips = this._recipientEntries.map((e, i) => `<span class="otp-share-chip">${esc(recipientLabel(e))}<button type="button" data-remove-recipient="${i}" aria-label="Remove ${esc(recipientLabel(e))}">×</button></span>`).join('')
		const summary = this._recipientEntries.length ? this._recipientEntries.map(recipientLabel).join('; ') : (this._allowedDomains.length ? 'Default: ' + this._allowedDomains.map((x) => 'Everyone @' + x + ' (WHOLE DOMAIN)').join('; ') + ' — Default allowed email domains (policy)' : 'Default: any email domain (no policy restriction)')
		return `<div class="otp-share-recipients-builder"><label class="otp-share-recipients-label">Restrict to recipients (optional)<span class="otp-share-recipient-row"><input type="text" class="otp-share-recipients-input" placeholder="@${esc(d)} or person@${esc(d)}" autocomplete="off"><button type="button" data-action="add-recipient">Add</button></span></label><div class="otp-share-examples"><button type="button" data-example="@${esc(d)}">Everyone @${esc(d)}</button><button type="button" data-example="person@${esc(d)}">person@${esc(d)}</button><button type="button" data-example="@${esc(d)},person@partner.example">Mix: Everyone @${esc(d)} + person@partner.example</button></div>${chips ? `<div class="otp-share-chips">${chips}</div>` : ''}${this._recipientError ? `<p class="otp-share-error">${esc(this._recipientError)}</p>` : ''}<p class="otp-share-meta otp-share-recipients-summary">${esc(summary)}</p><p class="otp-share-meta">Enter a domain (@domain or domain) for Everyone @domain — the WHOLE DOMAIN — or an email for a SPECIFIC PERSON, then Add or press Enter. Mixing is allowed (max 50). Leave empty to use the Default allowed email domains (policy).</p></div>`
	}
	messageHtml() {
		const effective = this._message || this._otpEmailMessage
		const preview = renderMessagePreview(effective, { file: this._node?.name || 'file', sender: 'you', expiry: String(this._expiryChoice || 'no expiry'), recipients: maskedRecipientsHint(this._recipientEntries.length ? this._recipientEntries : this._allowedDomains) })
		return `<label class="otp-share-message-label">Custom OTP email message (optional, per link)<textarea class="otp-share-message-input" maxlength="1000" rows="3" placeholder="${esc(this._otpEmailMessage || 'Shown above the code in the OTP email and on the recipient page.')}">${esc(this._message)}</textarea></label><p class="otp-share-meta">Max 1000 characters (<span class="otp-share-message-count">${this._message.length}</span>/1000). Placeholders: {file} {sender} {expiry} {recipients} (recipients are masked). Leave empty to use the admin template.</p>${effective.includes('{file}') ? '<p class="otp-share-error">Privacy warning: {file} reveals the file name in the OTP email and on the recipient page before verification.</p>' : ''}<p class="otp-share-meta">Live preview:</p><p class="otp-share-message-preview">${esc(preview || 'No custom message.')}</p>`
	}
	render() {
		if (!this._node) { this.innerHTML = ''; return }
		this.innerHTML = `<div class="otp-share-tab">
			<p>Create a secure link. Recipients enter their email, receive a one-time code, and can then view or download this ${this._node.type === 'folder' ? 'folder' : 'file'}.</p>
			${this.recipientsBuilderHtml()}${this.messageHtml()}${this.expiryHtml()}<button type="button" class="primary" data-action="create">Create OTP link</button>
			${this.copyBoxHtml()}
			${this._error ? `<p class="otp-share-error">${esc(this._error)}</p>` : ''}
			${this._links.length ? `<ul class="otp-share-links">${this._links.map((link) => this.linkHtml(link)).join('')}</ul>` : '<p class="otp-share-meta">No links yet for this item.</p>'}
			<p><a href="${generateUrl('/apps/otp_share/manage')}" target="_blank" rel="noreferrer">Manage all my OTP links</a></p>
		</div>`
		this.querySelector('[data-action="create"]')?.addEventListener('click', () => this.create())
		this.querySelector('[data-action="add-recipient"]')?.addEventListener('click', () => this.addRecipient(this.querySelector('.otp-share-recipients-input')?.value))
		this.querySelector('.otp-share-recipients-input')?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); this.addRecipient(e.target.value) } })
		this.querySelectorAll('[data-remove-recipient]').forEach((el) => el.addEventListener('click', () => { this._recipientEntries.splice(Number(el.dataset.removeRecipient), 1); this._recipientError = ''; this.render() }))
		this.querySelectorAll('[data-example]').forEach((el) => el.addEventListener('click', () => this.addRecipient(el.dataset.example)))
		this.querySelector('.otp-share-message-input')?.addEventListener('input', (e) => { this._message = e.target.value; const effective = this._message || this._otpEmailMessage; const preview = this.querySelector('.otp-share-message-preview'); if (preview) preview.textContent = renderMessagePreview(effective, { file: this._node?.name || 'file', sender: 'you', expiry: String(this._expiryChoice || 'no expiry'), recipients: maskedRecipientsHint(this._recipientEntries.length ? this._recipientEntries : this._allowedDomains) }) || 'No custom message.'; const count = this.querySelector('.otp-share-message-count'); if (count) count.textContent = String(this._message.length) })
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
			this.querySelector('.otp-share-recipients-input')?.addEventListener('input', (e) => {
				this._recipients = e.target.value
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
