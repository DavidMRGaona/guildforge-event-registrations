<script setup lang="ts">
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { csrfHeaders, isCsrfFailure } from '@/utils/csrf';
import { useVerificationGate } from '@/composables/useVerificationGate';
import type {
    ParticipantInformationEditor,
    ParticipantInformationResponse,
} from '../types/registration';

/**
 * Whoever proposed the event changes its «Información para los inscritos» from the event page
 * (event-registrations#151), at any time and without review. The server decides who gets this
 * editor and checks it again when saving; the count is the server's: code points, a line break
 * counting once.
 */
const props = defineProps<{
    eventId: string;
    editor: ParticipantInformationEditor;
}>();

const emit = defineEmits<{
    saved: [data: ParticipantInformationResponse['data']];
}>();

const { t } = useI18n();
const gate = useVerificationGate();
const fieldId = useId();
const helpId = useId();
const countId = useId();
const errorId = useId();

const editing = ref(false);
const text = ref('');
const saving = ref(false);
const error = ref<string | null>(null);
const saved = ref<string | null>(null);
const editButton = ref<HTMLButtonElement | null>(null);
const textarea = ref<HTMLTextAreaElement | null>(null);

const statusMessage = computed(() => (editing.value ? '' : (saved.value ?? '')));
const length = computed(() => [...text.value.replace(/\r\n?/g, '\n')].length);
const tooLong = computed(() => length.value > props.editor.max_length);
const describedBy = computed(() =>
    [helpId, countId, error.value === null ? null : errorId].filter(Boolean).join(' ')
);

async function open(): Promise<void> {
    text.value = props.editor.text;
    error.value = null;
    saved.value = null;
    editing.value = true;
    await nextTick();
    textarea.value?.focus();
}

async function close(): Promise<void> {
    editing.value = false;
    await nextTick();
    editButton.value?.focus();
}

async function save(): Promise<void> {
    if (tooLong.value || saving.value) return;

    saving.value = true;
    error.value = null;

    try {
        const response = await fetch(`/eventos/${props.eventId}/inscripcion/informacion`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                ...csrfHeaders(),
            },
            credentials: 'include',
            body: JSON.stringify({ participant_information: text.value }),
        });

        if (gate.isVerificationRequired(response)) {
            gate.goToNotice();
            return;
        }

        if (isCsrfFailure(response)) {
            error.value = t('eventRegistrations.errors.sessionExpired');
            return;
        }

        const data = (await response.json()) as Partial<ParticipantInformationResponse> & {
            message?: string;
            errors?: Record<string, string[]>;
        };

        if (!response.ok || data.data === undefined) {
            error.value =
                data.errors?.participant_information?.[0] ??
                data.message ??
                t('eventRegistrationsInformation.error');
            return;
        }

        emit('saved', data.data);
        saved.value = data.message ?? t('eventRegistrationsInformation.saved');
        await close();
    } catch {
        error.value = t('eventRegistrationsInformation.error');
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div>
        <button
            v-if="!editing"
            ref="editButton"
            type="button"
            data-testid="participant-information-edit"
            class="w-full rounded-lg border border-default px-4 py-2 text-sm font-medium text-base-secondary transition-colors hover:bg-muted focus:outline-none focus:ring-2 focus:ring-primary"
            @click="open"
        >
            {{ t('eventRegistrationsInformation.edit') }}
        </button>

        <!-- Always in the page, so screen readers announce the text when it appears -->
        <p
            role="status"
            data-testid="participant-information-status"
            class="text-center text-sm text-success"
            :class="{ 'mt-2': statusMessage !== '' }"
        >
            {{ statusMessage }}
        </p>

        <form v-if="editing" class="space-y-2" novalidate @submit.prevent="save">
            <label :for="fieldId" class="block text-sm font-medium text-base-primary">
                {{ t('eventRegistrationsInformation.label') }}
            </label>
            <p :id="helpId" class="text-sm text-base-muted">
                {{ t('eventRegistrationsInformation.help') }}
            </p>
            <textarea
                :id="fieldId"
                ref="textarea"
                v-model="text"
                rows="5"
                :aria-describedby="describedBy"
                :aria-invalid="tooLong || error !== null ? 'true' : undefined"
                class="block w-full rounded-lg border border-default bg-surface p-3 text-sm text-base-primary focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary"
            />
            <p
                :id="countId"
                class="text-right text-xs"
                :class="tooLong ? 'font-semibold text-error' : 'text-base-muted'"
            >
                {{
                    t('eventRegistrationsInformation.count', {
                        count: length,
                        max: editor.max_length,
                    })
                }}
            </p>
            <p v-if="error !== null" :id="errorId" role="alert" class="text-sm text-error">
                {{ error }}
            </p>
            <div class="flex gap-3">
                <button
                    type="button"
                    class="flex-1 rounded-lg border border-default px-4 py-2 text-sm font-medium text-base-secondary transition-colors hover:bg-muted focus:outline-none focus:ring-2 focus:ring-primary"
                    @click="close"
                >
                    {{ t('common.cancel') }}
                </button>
                <button
                    type="submit"
                    :disabled="tooLong || saving"
                    class="flex-1 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary disabled:cursor-not-allowed disabled:opacity-60"
                >
                    {{ saving ? t('common.loading') : t('eventRegistrationsInformation.save') }}
                </button>
            </div>
        </form>
    </div>
</template>
