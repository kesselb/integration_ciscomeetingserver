<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import axios, { isAxiosError } from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { generateOcsUrl } from '@nextcloud/router'
import { NcButton, NcCheckboxRadioSwitch, NcNoteCard, NcPasswordField, NcSettingsSection, NcTextField } from '@nextcloud/vue'
import { ref } from 'vue'

interface AdminConfig {
	enabled: boolean
	apiUrl: string
	apiUser: string
	hasPassword: boolean
	webBridgeUrl: string
	verifyTls: boolean
	displayName: string
}

const APP_ID = 'integration_ciscomeetingserver'

const config = ref(loadState<AdminConfig>(APP_ID, 'admin-config'))
const savedApiUrl = ref(config.value.apiUrl)
const password = ref('')
const busy = ref(false)
const result = ref<{ type: 'success' | 'error', message: string } | null>(null)

/**
 * The password to send: null keeps the saved one
 */
function passwordToSend(): string | null {
	return password.value === '' ? null : password.value
}

/**
 * Show the server's message for a failed request
 *
 * @param error The request error
 * @param fallback Message if the server sent none
 */
function showFailure(error: unknown, fallback: string): void {
	const message = isAxiosError(error) ? error.response?.data?.ocs?.data?.message : undefined
	result.value = { type: 'error', message: message || fallback }
}

/**
 * Save the settings
 */
async function save(): Promise<void> {
	busy.value = true
	result.value = null
	try {
		await axios.put(generateOcsUrl('/apps/{appId}/settings', { appId: APP_ID }), {
			apiUrl: config.value.apiUrl,
			apiUser: config.value.apiUser,
			apiPassword: passwordToSend(),
			webBridgeUrl: config.value.webBridgeUrl,
			verifyTls: config.value.verifyTls,
			enabled: config.value.enabled,
			displayName: config.value.displayName,
		})
		config.value.hasPassword = password.value !== '' || (config.value.hasPassword && config.value.apiUrl === savedApiUrl.value)
		savedApiUrl.value = config.value.apiUrl
		password.value = ''
		result.value = { type: 'success', message: t(APP_ID, 'Settings saved') }
	} catch (error) {
		showFailure(error, t(APP_ID, 'Could not save the settings'))
	} finally {
		busy.value = false
	}
}

/**
 * Check the connection with the values in the form
 */
async function test(): Promise<void> {
	busy.value = true
	result.value = null
	try {
		const response = await axios.post(generateOcsUrl('/apps/{appId}/settings/test', { appId: APP_ID }), {
			apiUrl: config.value.apiUrl,
			apiUser: config.value.apiUser,
			apiPassword: passwordToSend(),
			verifyTls: config.value.verifyTls,
		})
		result.value = {
			type: 'success',
			message: t(APP_ID, 'Connected to Cisco Meeting Server {version}', { version: response.data.ocs.data.softwareVersion }),
		}
	} catch (error) {
		showFailure(error, t(APP_ID, 'Could not connect to Cisco Meeting Server'))
	} finally {
		busy.value = false
	}
}
</script>

<template>
	<NcSettingsSection
		:name="t(APP_ID, 'Cisco Meeting Server')"
		:description="t(APP_ID, 'Organizers can create a meeting space on Cisco Meeting Server from the calendar event editor.')">
		<form class="cms-settings" @submit.prevent="save">
			<NcTextField
				v-model="config.apiUrl"
				type="url"
				:label="t(APP_ID, 'API URL')"
				placeholder="https://cms.example.com:445"
				:helper-text="t(APP_ID, 'Web admin address of the Call Bridge API')" />
			<NcTextField
				v-model="config.apiUser"
				:label="t(APP_ID, 'API user')"
				autocomplete="off" />
			<NcPasswordField
				v-model="password"
				:label="t(APP_ID, 'API password')"
				:placeholder="config.hasPassword ? t(APP_ID, 'Saved, leave empty to keep') : undefined"
				autocomplete="new-password" />
			<NcTextField
				v-model="config.webBridgeUrl"
				type="url"
				:label="t(APP_ID, 'Web app URL')"
				placeholder="https://join.example.com"
				:helper-text="t(APP_ID, 'Address guests join meetings from')" />
			<NcTextField
				v-model="config.displayName"
				:label="t(APP_ID, 'Display name')"
				placeholder="Cisco Meeting Server"
				:maxlength="64"
				:helper-text="t(APP_ID, 'Name users see in the calendar')" />
			<NcCheckboxRadioSwitch v-model="config.verifyTls" type="switch">
				{{ t(APP_ID, 'Verify TLS certificate of the API') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="config.enabled" type="switch">
				{{ t(APP_ID, 'Offer meetings in the calendar') }}
			</NcCheckboxRadioSwitch>
			<NcNoteCard v-if="result" :type="result.type" :text="result.message" />
			<div class="cms-settings__actions">
				<NcButton :disabled="busy" @click="test">
					{{ t(APP_ID, 'Test connection') }}
				</NcButton>
				<NcButton type="submit" variant="primary" :disabled="busy">
					{{ t(APP_ID, 'Save') }}
				</NcButton>
			</div>
		</form>
	</NcSettingsSection>
</template>

<style scoped lang="scss">
.cms-settings {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	max-width: 600px;

	&__actions {
		display: flex;
		gap: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
