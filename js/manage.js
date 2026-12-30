/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Management page: search by file name, filter audit history by event,
 * export audit CSV and revoke links. History is collapsed in the
 * template (<details>); there is deliberately no Copy button here
 * because each link is shown only once, at creation.
 */
(function () {
	'use strict'

	const webroot = (window.OC && window.OC.webroot) || ''

	// Search by file name.
	const search = document.querySelector('[data-otp-search]')
	const cards = Array.from(document.querySelectorAll('.otp-share-card[data-file-name]'))
	const noResults = document.querySelector('[data-otp-no-results]')
	if (search) {
		search.addEventListener('input', function () {
			const query = search.value.trim().toLowerCase()
			let visible = 0
			cards.forEach(function (card) {
				const match = !query || (card.getAttribute('data-file-name') || '').includes(query)
				card.hidden = !match
				if (match) visible++
			})
			if (noResults) noResults.hidden = visible !== 0
		})
	}

	// Event filter within each card's day-grouped timeline.
	document.querySelectorAll('[data-otp-filter]').forEach(function (select) {
		select.addEventListener('change', function () {
			const card = select.closest('.otp-share-card')
			if (!card) return
			const wanted = select.value
			card.querySelectorAll('[data-otp-event]').forEach(function (item) {
				item.hidden = wanted !== 'all' && item.getAttribute('data-otp-event') !== wanted
			})
			card.querySelectorAll('[data-otp-day]').forEach(function (day) {
				const anyVisible = Array.from(day.querySelectorAll('[data-otp-event]'))
					.some(function (item) { return !item.hidden })
				day.hidden = !anyVisible
			})
		})
	})

	// Export audit history as CSV.
	document.querySelectorAll('[data-otp-export]').forEach(function (button) {
		button.addEventListener('click', function () {
			const id = button.getAttribute('data-otp-export')
			window.open(webroot + '/apps/otp_share/api/links/' + encodeURIComponent(id) + '/audit/export', '_blank')
		})
	})

	// Revoke, with confirmation.
	document.querySelectorAll('[data-otp-revoke], [data-revoke]').forEach(function (button) {
		button.addEventListener('click', async function () {
			const id = button.getAttribute('data-otp-revoke') || button.getAttribute('data-revoke')
			if (!window.confirm('Revoke this link? Anyone holding it will no longer be able to open the file.')) {
				return
			}
			button.disabled = true
			try {
				const response = await fetch(webroot + '/apps/otp_share/api/links/' + encodeURIComponent(id), {
					method: 'DELETE',
					headers: {
						requesttoken: (window.OC && window.OC.requestToken) || '',
						Accept: 'application/json',
					},
				})
				if (!response.ok) {
					throw new Error('revoke failed')
				}
				window.location.reload()
			} catch (e) {
				button.disabled = false
				window.alert('Could not revoke the link. Please try again.')
			}
		})
	})
})()
