<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import axios, { isAxiosError } from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { generateOcsUrl } from '@nextcloud/router'
import { NcButton, NcCheckboxRadioSwitch, NcNoteCard, NcPasswordField, NcSelect, NcSettingsSection, NcTextField } from '@nextcloud/vue'
import { onMounted, ref } from 'vue'

interface Preset {
	id: string
	name: string
	description: string
	callProfile: string
	callLegProfile: string
}

interface Profile {
	id: string
	name: string
}

type Result = { type: 'success' | 'error', message: string } | null

interface AdminConfig {
	enabled: boolean
	apiUrl: string
	apiUser: string
	hasPassword: boolean
	webBridgeUrl: string
	verifyTls: boolean
	allowLocalAddress: boolean
	displayName: string
	presets: Preset[]
}

const APP_ID = 'integration_ciscomeetingserver'

const config = ref(loadState<AdminConfig>(APP_ID, 'admin-config'))
const savedApiUrl = ref(config.value.apiUrl)
const password = ref('')
const busy = ref(false)
const result = ref<Result>(null)
const presetResult = ref<Result>(null)
const callProfiles = ref<Profile[]>([])
const callLegProfiles = ref<Profile[]>([])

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
function failure(error: unknown, fallback: string): Result {
	const message = isAxiosError(error) ? error.response?.data?.ocs?.data?.message : undefined
	return { type: 'error', message: message || fallback }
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
			allowLocalAddress: config.value.allowLocalAddress,
			enabled: config.value.enabled,
			displayName: config.value.displayName,
		})
		config.value.hasPassword = password.value !== '' || (config.value.hasPassword && config.value.apiUrl === savedApiUrl.value)
		savedApiUrl.value = config.value.apiUrl
		password.value = ''
		result.value = { type: 'success', message: t(APP_ID, 'Settings saved') }
	} catch (error) {
		result.value = failure(error, t(APP_ID, 'Could not save the settings'))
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
			allowLocalAddress: config.value.allowLocalAddress,
		})
		result.value = {
			type: 'success',
			message: t(APP_ID, 'Connected to Cisco Meeting Server {version}', { version: response.data.ocs.data.softwareVersion }),
		}
	} catch (error) {
		result.value = failure(error, t(APP_ID, 'Could not connect to Cisco Meeting Server'))
	} finally {
		busy.value = false
	}
}

/**
 * Load the profiles of the saved connection; without them, profile ids can still be typed
 */
async function loadProfiles(): Promise<void> {
	if (config.value.apiUrl === '') {
		return
	}
	try {
		const response = await axios.get(generateOcsUrl('/apps/{appId}/settings/profiles', { appId: APP_ID }))
		callProfiles.value = response.data.ocs.data.callProfiles
		callLegProfiles.value = response.data.ocs.data.callLegProfiles
	} catch (error) {
		presetResult.value = failure(error, t(APP_ID, 'Could not load the profiles from Cisco Meeting Server'))
	}
}

onMounted(loadProfiles)

/**
 * Label of a profile id: its name if it has one
 *
 * @param profiles The profiles the id is from
 * @param id The profile id
 */
function profileLabel(profiles: Profile[], id: string): string {
	return profiles.find((profile) => profile.id === id)?.name || id
}

/**
 * Add an empty preset at the end
 */
function addPreset(): void {
	config.value.presets.push({ id: '', name: '', description: '', callProfile: '', callLegProfile: '' })
}

/**
 * Swap a preset with its neighbour
 *
 * @param index The preset's position
 * @param offset -1 to move it up, 1 to move it down
 */
function movePreset(index: number, offset: number): void {
	const presets = config.value.presets
	;[presets[index], presets[index + offset]] = [presets[index + offset]!, presets[index]!]
}

/**
 * Save the presets
 */
async function savePresets(): Promise<void> {
	busy.value = true
	presetResult.value = null
	try {
		const response = await axios.put(generateOcsUrl('/apps/{appId}/settings/presets', { appId: APP_ID }), {
			presets: config.value.presets,
		})
		config.value.presets = response.data.ocs.data.presets
		presetResult.value = { type: 'success', message: t(APP_ID, 'Presets saved') }
	} catch (error) {
		presetResult.value = failure(error, t(APP_ID, 'Could not save the presets'))
	} finally {
		busy.value = false
	}
}
</script>

<template>
	<NcSettingsSection
		:name="t(APP_ID, 'Cisco Meeting Server')"
		:description="t(APP_ID, 'Organizers can create a meeting space on Cisco Meeting Server from the calendar event editor.')">
		<h3>{{ t(APP_ID, 'Connection') }}</h3>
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
			<NcCheckboxRadioSwitch v-model="config.allowLocalAddress" type="switch">
				{{ t(APP_ID, 'Allow the API on a local network address') }}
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
		<h3>{{ t(APP_ID, 'Presets') }}</h3>
		<p class="cms-settings__description">
			{{ t(APP_ID, 'Kinds of meetings users can choose from when they add a meeting, e.g. a regular meeting and a webinar. The first one is the default. Without presets, users are not asked.') }}
		</p>
		<form class="cms-settings" @submit.prevent="savePresets">
			<fieldset
				v-for="(preset, index) in config.presets"
				:key="index"
				class="cms-preset">
				<NcTextField
					v-model="preset.name"
					:label="t(APP_ID, 'Name')"
					:maxlength="64"
					required />
				<NcTextField
					v-model="preset.description"
					:label="t(APP_ID, 'Description')"
					:maxlength="200"
					:helper-text="t(APP_ID, 'Shown below the name when users choose')" />
				<NcSelect
					:model-value="preset.callProfile || null"
					:options="callProfiles.map((profile) => profile.id)"
					:get-option-label="(id: string) => profileLabel(callProfiles, id)"
					:input-label="t(APP_ID, 'Call profile')"
					:placeholder="t(APP_ID, 'Default of Cisco Meeting Server')"
					taggable
					@update:model-value="preset.callProfile = $event ?? ''" />
				<NcSelect
					:model-value="preset.callLegProfile || null"
					:options="callLegProfiles.map((profile) => profile.id)"
					:get-option-label="(id: string) => profileLabel(callLegProfiles, id)"
					:input-label="t(APP_ID, 'Call leg profile')"
					:placeholder="t(APP_ID, 'Default of Cisco Meeting Server')"
					taggable
					@update:model-value="preset.callLegProfile = $event ?? ''" />
				<div class="cms-settings__actions">
					<NcButton :disabled="index === 0" @click="movePreset(index, -1)">
						{{ t(APP_ID, 'Move up') }}
					</NcButton>
					<NcButton :disabled="index === config.presets.length - 1" @click="movePreset(index, 1)">
						{{ t(APP_ID, 'Move down') }}
					</NcButton>
					<NcButton variant="error" @click="config.presets.splice(index, 1)">
						{{ t(APP_ID, 'Remove') }}
					</NcButton>
				</div>
			</fieldset>
			<div>
				<NcButton @click="addPreset">
					{{ t(APP_ID, 'Add preset') }}
				</NcButton>
			</div>
			<NcNoteCard v-if="presetResult" :type="presetResult.type" :text="presetResult.message" />
			<div class="cms-settings__actions">
				<NcButton type="submit" variant="primary" :disabled="busy">
					{{ t(APP_ID, 'Save presets') }}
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

	&__description {
		max-width: 600px;
		margin-bottom: calc(var(--default-grid-baseline) * 3);
		color: var(--color-text-maxcontrast);
	}
}

.cms-preset {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 3);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}
</style>
