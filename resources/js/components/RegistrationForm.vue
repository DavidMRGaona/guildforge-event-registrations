<script setup lang="ts">
import { FormCheckbox, FormSelect } from '@/components/form';
import HelpLink from '@/components/knowledge/HelpLink.vue';
import LoadingSpinner from '@/components/ui/LoadingSpinner.vue';
import { ref, computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CustomField, RegistrationFormData } from '../types/registration';

interface Props {
    customFields: CustomField[];
    loading?: boolean;
    /** What the server refused, by field name: shown where the form's own errors are */
    serverErrors?: Record<string, string>;
    /** The help on registering, beside the title; none for whoever may not read it */
    guide?: string;
}

const props = withDefaults(defineProps<Props>(), {
    loading: false,
    serverErrors: () => ({}),
    guide: undefined,
});

const emit = defineEmits<{
    submit: [data: RegistrationFormData];
    cancel: [];
}>();

const { t } = useI18n();

const formData = ref<Record<string, string>>({});
const notes = ref('');
const errors = ref<Record<string, string>>({});

watch(
    () => props.serverErrors,
    (serverErrors) => {
        errors.value = { ...serverErrors };
    },
    { immediate: true }
);

// Initialize form data with empty values
props.customFields.forEach((field) => {
    formData.value[field.name] = '';
});

const isValid = computed(() => {
    for (const field of props.customFields) {
        if (field.required && !formData.value[field.name]) {
            return false;
        }
    }
    return true;
});

/** A ticked box is sent as text, the only kind of value the server accepts per field. */
const CHECKED = '1';

function isChecked(name: string): boolean {
    return formData.value[name] === CHECKED;
}

function setChecked(name: string, checked: boolean): void {
    formData.value[name] = checked ? CHECKED : '';
}

function setChoice(name: string, value: string | number | null): void {
    formData.value[name] = value === null ? '' : String(value);
}

function optionsOf(field: CustomField): { value: string; label: string }[] {
    return (field.options ?? []).map((option) => ({ value: option, label: option }));
}

function errorIdOf(name: string): string {
    return `${name}-error`;
}

function validate(): boolean {
    errors.value = {};

    for (const field of props.customFields) {
        if (field.required && !formData.value[field.name]) {
            errors.value[field.name] = t('eventRegistrationsForm.required');
        }
    }

    return Object.keys(errors.value).length === 0;
}

function handleSubmit(): void {
    if (!validate()) return;

    const data: RegistrationFormData = {
        form_data: formData.value,
    };

    if (notes.value) {
        data.notes = notes.value;
    }

    emit('submit', data);
}
</script>

<template>
    <div class="rounded-lg border border-default bg-surface p-4 shadow-sm">
        <div data-testid="registration-form-title" class="mb-4 flex items-center gap-2">
            <h3 class="text-lg font-semibold text-base-primary">
                {{ t('eventRegistrations.register') }}
            </h3>
            <HelpLink v-if="guide" :guide="guide" class="shrink-0" />
        </div>

        <form @submit.prevent="handleSubmit">
            <!-- Custom fields -->
            <div class="space-y-4">
                <div v-for="field in customFields" :key="field.name">
                    <label
                        v-if="field.type !== 'checkbox'"
                        :for="field.name"
                        class="mb-1 block text-sm font-medium text-base-secondary"
                    >
                        {{ field.label }}
                        <span v-if="field.required" class="text-error">*</span>
                    </label>

                    <!-- Text input -->
                    <input
                        v-if="field.type === 'text' || field.type === 'email'"
                        :id="field.name"
                        v-model="formData[field.name]"
                        :type="field.type"
                        :required="field.required"
                        :aria-invalid="errors[field.name] ? 'true' : undefined"
                        :aria-describedby="errors[field.name] ? errorIdOf(field.name) : undefined"
                        class="w-full rounded-lg border bg-surface px-3 py-2 text-base-primary focus:outline-hidden focus:ring-2"
                        :class="
                            errors[field.name]
                                ? 'border-error focus:border-error focus:ring-error'
                                : 'border-default focus:border-primary-500 focus:ring-primary-500'
                        "
                    />

                    <!-- Textarea -->
                    <textarea
                        v-else-if="field.type === 'textarea'"
                        :id="field.name"
                        v-model="formData[field.name]"
                        :required="field.required"
                        :aria-invalid="errors[field.name] ? 'true' : undefined"
                        :aria-describedby="errors[field.name] ? errorIdOf(field.name) : undefined"
                        rows="3"
                        class="w-full rounded-lg border bg-surface px-3 py-2 text-base-primary focus:outline-hidden focus:ring-2"
                        :class="
                            errors[field.name]
                                ? 'border-error focus:border-error focus:ring-error'
                                : 'border-default focus:border-primary-500 focus:ring-primary-500'
                        "
                    ></textarea>

                    <!-- Select -->
                    <FormSelect
                        v-else-if="field.type === 'select'"
                        :id="field.name"
                        :model-value="formData[field.name] ?? ''"
                        :options="optionsOf(field)"
                        :placeholder="t('eventRegistrationsForm.choose')"
                        :error="errors[field.name] ?? ''"
                        :described-by="errors[field.name] ? errorIdOf(field.name) : undefined"
                        @update:model-value="setChoice(field.name, $event)"
                    />

                    <!-- Checkbox: its own label, on a 44 px target -->
                    <div
                        v-else-if="field.type === 'checkbox'"
                        class="flex min-h-[44px] items-center"
                    >
                        <FormCheckbox
                            :id="field.name"
                            :model-value="isChecked(field.name)"
                            @update:model-value="setChecked(field.name, $event)"
                        >
                            {{ field.label }}
                            <span v-if="field.required" class="text-error">*</span>
                        </FormCheckbox>
                    </div>

                    <!-- Error message -->
                    <p
                        v-if="errors[field.name]"
                        :id="errorIdOf(field.name)"
                        class="mt-1 text-sm text-error"
                    >
                        {{ errors[field.name] }}
                    </p>
                </div>

                <!-- Notes field -->
                <div>
                    <label for="notes" class="mb-1 block text-sm font-medium text-base-secondary">
                        {{ t('eventRegistrations.fields.notes') }}
                    </label>
                    <textarea
                        id="notes"
                        v-model="notes"
                        rows="2"
                        maxlength="500"
                        class="w-full rounded-lg border border-default bg-surface px-3 py-2 text-base-primary focus:border-primary-500 focus:outline-hidden focus:ring-2 focus:ring-primary-500"
                        :placeholder="t('eventRegistrations.fields.notes') + '...'"
                    ></textarea>
                </div>
            </div>

            <!-- Actions -->
            <div class="mt-6 flex justify-end gap-3">
                <button
                    type="button"
                    class="rounded-lg border border-default px-4 py-2 text-sm font-medium text-base-secondary hover:bg-surface-hover"
                    @click="emit('cancel')"
                >
                    {{ t('common.cancel') }}
                </button>
                <button
                    type="submit"
                    :disabled="!isValid || loading"
                    class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white hover:bg-primary-700 focus:outline-hidden focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 focus:ring-offset-surface disabled:cursor-not-allowed disabled:bg-muted disabled:text-base-muted"
                >
                    <span v-if="loading" class="flex items-center">
                        <LoadingSpinner class="mr-2" size="sm" color="text-current" />
                        {{ t('common.loading') }}
                    </span>
                    <span v-else>{{ t('eventRegistrations.register') }}</span>
                </button>
            </div>
        </form>
    </div>
</template>
