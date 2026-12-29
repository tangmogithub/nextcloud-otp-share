/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Management page: revoke buttons call the existing
 * DELETE /apps/otp_share/api/links/{id} endpoint.
 */
(function () {
	'use strict'
	document.querySelectorAll('[data-revoke]').forEach(function (button) {
		button.addEventListener('click', async function () {
			const id = button.getAttribute('data-revoke')
			if (!window.confirm('Revoke this link? Anyone holding it will no longer be able to open the file.')) {
				return
			}
			button.disabled = true
			try {
				const webroot = (window.OC && window.OC.webroot) || ''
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
