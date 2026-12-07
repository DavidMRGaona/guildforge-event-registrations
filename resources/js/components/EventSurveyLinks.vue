<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { usePage } from '@inertiajs/vue3';
import HelpLink from '@/components/knowledge/HelpLink.vue';
import { buttonClasses } from '@/utils/buttonClasses';
import type { EventSurveyLinks } from '../types/registration';

interface EventProp {
    id: string;
    [key: string]: unknown;
}

interface Props {
    event?: EventProp;
}

const props = defineProps<Props>();
const page = usePage();
const { t } = useI18n();

const links = ref<EventSurveyLinks | null>(null);

// Beside the event, actions look like the core's buttons and fill the column (core#893): answering
// is the one call to action, managing and results are secondary
const secondaryClasses = buttonClasses({ variant: 'outline', size: 'sm', block: true });
const respondClasses = buttonClasses({ variant: 'primary', size: 'sm', block: true });

const isAuthenticated = computed(() => {
    const auth = page.props.auth as { user: unknown } | undefined;
    return auth?.user !== null && auth?.user !== undefined;
});

// Visitors have no surveys: only a signed-in person is asked about
onMounted(async () => {
    const eventId = props.event?.id;
    if (!eventId || !isAuthenticated.value) return;

    try {
        const response = await fetch(`/eventos/${eventId}/encuestas`, {
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) return;
        const body = (await response.json()) as { data: EventSurveyLinks | null };
        links.value = body.data;
    } catch (e) {
        // Survey links are an extra: the page works the same without them
        console.error('Failed to fetch event survey links:', e);
    }
});
</script>

<template>
    <!-- Plain links: the surveys' pages belong to another module. The help on these surveys
         sits beside the links, not on a line of its own, so it reads as theirs. No outer margin:
         the event page spaces the actions -->
    <div v-if="links" data-testid="survey-links" class="flex items-center gap-2">
        <div data-testid="survey-link-list" class="flex min-w-0 flex-1 flex-col gap-2">
            <a v-if="links.manageUrl" :href="links.manageUrl" :class="secondaryClasses">
                {{ t('eventRegistrationsSurveys.manage') }}
            </a>
            <a
                v-for="survey in links.surveys"
                :key="survey.url"
                :href="survey.url"
                class="text-center break-words"
                :class="survey.action === 'respond' ? respondClasses : secondaryClasses"
            >
                {{
                    survey.action === 'respond'
                        ? t('eventRegistrationsSurveys.respond', { title: survey.title })
                        : t('eventRegistrationsSurveys.results', { title: survey.title })
                }}
            </a>
        </div>
        <HelpLink v-if="links.guideId" :guide="links.guideId" class="shrink-0" />
    </div>
</template>
