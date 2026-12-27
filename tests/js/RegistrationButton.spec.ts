import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import RegistrationButton from '../../resources/js/components/RegistrationButton.vue';
import type { CustomField, RegistrationConfig } from '../../resources/js/types/registration';
import { page } from './support/page';

const guideVisible = vi.hoisted(() => ({ value: true }));

// Whether the person may read the sign-up guide is the server's call: each test decides it
vi.mock('@/composables/useKnowledgeVisibility', async () => {
    const { ref } = await import('vue');

    return {
        useKnowledgeVisibility: (): { isVisible: () => boolean; ready: { value: boolean } } => ({
            isVisible: (): boolean => guideVisible.value,
            ready: ref(true),
        }),
    };
});

function config(overrides: Partial<RegistrationConfig> = {}): RegistrationConfig {
    return {
        event_id: 'event-1',
        registration_enabled: true,
        max_participants: 12,
        waiting_list_enabled: false,
        max_waiting_list: null,
        registration_opens_at: null,
        registration_closes_at: null,
        cancellation_deadline: null,
        requires_confirmation: false,
        requires_payment: false,
        members_only: false,
        custom_fields: [],
        participant_information: [],
        participant_information_editor: null,
        current_participants: 0,
        current_waiting_list: 0,
        available_spots: 12,
        is_open: true,
        is_full: false,
        can_cancel: false,
        cancellation_closed_reason: null,
        meets_members_only: true,
        ...overrides,
    };
}

function mountButton(initialConfig: RegistrationConfig): VueWrapper {
    return mount(RegistrationButton, {
        props: { eventId: 'event-1', initialConfig },
    });
}

describe('RegistrationButton help link', () => {
    it('sits beside the button, out of the participant count', () => {
        guideVisible.value = true;
        const button = mountButton(config());

        const action = button.get('[data-testid="registration-action"]');
        expect(action.find('button').exists()).toBe(true);
        expect(action.find('[data-testid="help-link"]').exists()).toBe(true);
        expect(button.get('[data-testid="registration-capacity"]').text()).toBe(
            '0 / 12 confirmados'
        );
        expect(button.findAll('[data-testid="help-link"]')).toHaveLength(1);
    });

    it('stays beside the button when there is no count, and leaves no line below', () => {
        guideVisible.value = true;
        const button = mountButton(config({ max_participants: null, current_participants: 0 }));

        expect(
            button.find('[data-testid="registration-action"] [data-testid="help-link"]').exists()
        ).toBe(true);
        expect(button.find('[data-testid="registration-capacity"]').exists()).toBe(false);
    });

    it('goes beside the title of the form while it takes the place of the button', async () => {
        guideVisible.value = true;
        page.props = { auth: { user: { id: 'user-1' } } };
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve(new Response(JSON.stringify({ data: null }))))
        );
        const field: CustomField = { name: 'size', label: 'Talla', type: 'text', required: false };
        const button = mountButton(
            config({ max_participants: null, current_participants: 0, custom_fields: [field] })
        );
        await flushPromises();

        await button.get('[data-testid="registration-action"] button').trigger('click');

        expect(button.find('form').exists()).toBe(true);
        expect(button.find('[data-testid="registration-action"]').exists()).toBe(false);
        expect(button.get('[data-testid="registration-form-title"]').text()).toBe('Inscribirse?');
        expect(button.find('[data-testid="registration-capacity"]').exists()).toBe(false);
        expect(button.findAll('[data-testid="help-link"]')).toHaveLength(1);
        vi.unstubAllGlobals();
    });

    it('is left out when the person may not read the guide', () => {
        guideVisible.value = false;
        const button = mountButton(config());

        expect(button.get('[data-testid="registration-capacity"]').text()).toContain(
            '0 / 12 confirmados'
        );
        expect(button.find('[data-testid="help-link"]').exists()).toBe(false);
    });
});

describe('RegistrationButton information for participants', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('shows the lines the server sends, as text and links', () => {
        const button = mountButton(
            config({
                participant_information: [
                    [{ text: 'Sala 3: llama al timbre', href: null }],
                    [{ text: 'https://example.test/acceso', href: 'https://example.test/acceso' }],
                ],
            })
        );

        const block = button.get('section');
        expect(block.text()).toContain('Información para los inscritos');
        expect(block.text()).toContain('Sala 3: llama al timbre');
        expect(block.get('a').attributes('href')).toBe('https://example.test/acceso');
    });

    it('draws nothing for whoever gets no lines, and no editor', () => {
        const button = mountButton(config());

        expect(button.find('section').exists()).toBe(false);
        expect(button.find('[data-testid="participant-information-edit"]').exists()).toBe(false);
    });

    it('lets whoever proposed the event change it and shows the new text', async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true,
            status: 200,
            headers: new Headers({ 'Content-Type': 'application/json' }),
            redirected: false,
            url: '/eventos/event-1/inscripcion/informacion',
            json: async () => ({
                data: {
                    participant_information: [[{ text: 'Sala 5', href: null }]],
                    participant_information_editor: { text: 'Sala 5', max_length: 1000 },
                },
                message: 'Información para los inscritos guardada.',
            }),
        });
        vi.stubGlobal('fetch', fetchMock);

        const button = mountButton(
            config({
                participant_information: [[{ text: 'Sala 3', href: null }]],
                participant_information_editor: { text: 'Sala 3', max_length: 1000 },
            })
        );

        // The status region is there before anything is saved, so the message is announced
        expect(
            button.get('[data-testid="participant-information-status"]').attributes('role')
        ).toBe('status');

        await button.get('[data-testid="participant-information-edit"]').trigger('click');
        const textarea = button.get('textarea');
        expect((textarea.element as HTMLTextAreaElement).value).toBe('Sala 3');
        expect(button.text()).toContain('6 / 1000');

        await textarea.setValue('Sala 5');
        await button.get('form').trigger('submit');
        await flushPromises();

        expect(fetchMock).toHaveBeenCalledWith(
            '/eventos/event-1/inscripcion/informacion',
            expect.objectContaining({
                method: 'PUT',
                body: JSON.stringify({ participant_information: 'Sala 5' }),
            })
        );
        expect(button.find('textarea').exists()).toBe(false);
        expect(button.get('section').text()).toContain('Sala 5');
        expect(button.get('[data-testid="participant-information-status"]').text()).toBe(
            'Información para los inscritos guardada.'
        );
    });

    it('counts a line break once and refuses more than the maximum', async () => {
        const button = mountButton(
            config({ participant_information_editor: { text: '', max_length: 5 } })
        );

        await button.get('[data-testid="participant-information-edit"]').trigger('click');
        await button.get('textarea').setValue('ab\r\ncd');
        expect(button.text()).toContain('5 / 5');
        expect(button.get('button[type="submit"]').attributes('disabled')).toBeUndefined();

        await button.get('textarea').setValue('abcdef');
        expect(button.text()).toContain('6 / 5');
        expect(button.get('button[type="submit"]').attributes('disabled')).toBeDefined();
    });
});

describe('RegistrationButton answers the server refuses', () => {
    const nickname: CustomField = {
        name: 'nickname',
        label: 'Apodo',
        type: 'text',
        required: true,
    };

    function serve(status: RegistrationConfig, refusal: unknown): void {
        vi.stubGlobal(
            'fetch',
            vi.fn((url: string, options?: RequestInit) => {
                if (options?.method === 'POST') {
                    return Promise.resolve(new Response(JSON.stringify(refusal), { status: 422 }));
                }
                const data = url.endsWith('/estado') ? status : null;

                return Promise.resolve(new Response(JSON.stringify({ data }), { status: 200 }));
            })
        );
    }

    beforeEach(() => {
        page.props = { auth: { user: { id: 'user-1' } } };
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('opens the form as it is now, with each message next to its question', async () => {
        // The question was added after this page was opened
        serve(config({ custom_fields: [nickname] }), {
            message: 'Revisa las respuestas marcadas en el formulario.',
            errors: { 'form_data.nickname': ['Este campo es obligatorio.'] },
        });
        const button = mountButton(config());
        await flushPromises();

        await button.get('button').trigger('click');
        await flushPromises();

        const input = button.get('#nickname');
        expect(input.attributes('aria-invalid')).toBe('true');
        expect(button.get(`#${input.attributes('aria-describedby')}`).text()).toBe(
            'Este campo es obligatorio.'
        );
        expect(button.text()).toContain('Revisa las respuestas marcadas en el formulario.');
    });

    it('keeps the form and what was typed when the event cannot be read again', async () => {
        const size: CustomField = { ...nickname, name: 'size', label: 'Talla' };
        vi.stubGlobal(
            'fetch',
            vi.fn((url: string, options?: RequestInit) => {
                if (options?.method === 'POST') {
                    const errors = { 'form_data.size': ['Elige una de las opciones.'] };

                    return Promise.resolve(
                        new Response(JSON.stringify({ message: 'Revisa.', errors }), {
                            status: 422,
                        })
                    );
                }

                return Promise.resolve(
                    url.endsWith('/estado')
                        ? new Response('', { status: 500 })
                        : new Response(JSON.stringify({ data: null }), { status: 200 })
                );
            })
        );
        const button = mountButton(config({ custom_fields: [nickname, size] }));
        await flushPromises();
        await button.get('button').trigger('click');
        await button.get('#nickname').setValue('Ana');
        await button.get('#size').setValue('XXL');
        await button.get('#notes').setValue('Llego a las siete');

        await button.get('form').trigger('submit');
        await flushPromises();

        expect(button.get<HTMLInputElement>('#nickname').element.value).toBe('Ana');
        expect(button.get<HTMLInputElement>('#size').element.value).toBe('XXL');
        expect(button.get<HTMLTextAreaElement>('#notes').element.value).toBe('Llego a las siete');
        expect(button.text()).toContain('Elige una de las opciones.');
    });

    it('opens no form when the refusal is not about the answers', async () => {
        serve(config(), { message: 'El evento está completo.' });
        const button = mountButton(config());
        await flushPromises();

        await button.get('button').trigger('click');
        await flushPromises();

        expect(button.text()).toContain('El evento está completo.');
        expect(button.find('form').exists()).toBe(false);
    });
});
