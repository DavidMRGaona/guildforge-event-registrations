import type { LinkedTextLines } from '@/types/linkedText';

export type RegistrationState = 'pending' | 'confirmed' | 'waiting_list' | 'cancelled' | 'rejected';

// The end of the event wins over its start, and the start over a passed deadline
export type CancellationClosedReason = 'event_ended' | 'event_started' | 'deadline_passed';

export interface RegistrationConfig {
    event_id: string;
    registration_enabled: boolean;
    max_participants: number | null;
    waiting_list_enabled: boolean;
    max_waiting_list: number | null;
    registration_opens_at: string | null;
    registration_closes_at: string | null;
    cancellation_deadline: string | null;
    requires_confirmation: boolean;
    requires_payment: boolean;
    members_only: boolean;
    custom_fields: CustomField[];
    // The event's «Información para los inscritos»: lines only for whoever is registered
    // (confirmed or waiting) or organises the event, an empty list for everybody else
    participant_information: LinkedTextLines;
    // Only for whoever proposed the event, who may change it from the page
    participant_information_editor: ParticipantInformationEditor | null;
    // Computed fields
    current_participants: number;
    current_waiting_list: number;
    available_spots: number;
    is_open: boolean;
    is_full: boolean;
    // Whether the user may cancel now: before the cancellation deadline and before the event starts
    can_cancel: boolean;
    // Why the user can no longer cancel; null while they can
    cancellation_closed_reason: CancellationClosedReason | null;
    // Whether the current visitor meets the members-only requirement (always true when the event is open to everyone)
    meets_members_only: boolean;
}

export interface ParticipantInformationEditor {
    /** The text as written, to edit it */
    text: string;
    /** Characters at most, a line break counting once */
    max_length: number;
}

/** What PUT /eventos/{id}/inscripcion/informacion answers */
export interface ParticipantInformationResponse {
    data: Pick<RegistrationConfig, 'participant_information' | 'participant_information_editor'>;
    message: string;
}

export interface CustomField {
    name: string;
    label: string;
    type: 'text' | 'email' | 'select' | 'checkbox' | 'textarea';
    required: boolean;
    options?: string[];
}

export interface UserRegistration {
    id: string;
    event_id: string;
    user_id: string;
    state: RegistrationState;
    state_label: string;
    state_color: string;
    position: number | null;
    form_data: Record<string, string>;
    notes: string | null;
    confirmed_at: string | null;
    cancelled_at: string | null;
    created_at: string | null;
    updated_at: string | null;
}

// What GET /mis-inscripciones tells of the event; null when the event is not published
export interface RegisteredEvent {
    id: string;
    title: string;
    slug: string;
    start_date: string;
    end_date: string;
    location: string | null;
    url: string;
}

export interface MyRegistration extends UserRegistration {
    event: RegisteredEvent | null;
}

export interface MyRegistrationsResponse {
    data: MyRegistration[];
}

export interface RegistrationListItem {
    id: string;
    event_id: string;
    user_id: string;
    user_name: string | null;
    user_email: string | null;
    state: RegistrationState;
    state_label: string;
    state_color: string;
    position: number | null;
    confirmed_at: string | null;
    created_at: string | null;
}

export interface RegistrationFormData {
    form_data: Record<string, string>;
    notes?: string;
}

export interface RegistrationStatusResponse {
    data: RegistrationConfig;
}

export interface UserRegistrationResponse {
    data: UserRegistration | null;
}

export interface RegistrationResponse {
    data: UserRegistration;
    message: string;
}

export interface RegistrationErrorResponse {
    message: string;
    error: string;
}

export function getStateColor(state: RegistrationState): string {
    switch (state) {
        case 'confirmed':
            return 'green';
        case 'pending':
            return 'yellow';
        case 'waiting_list':
            return 'blue';
        case 'cancelled':
            return 'gray';
        case 'rejected':
            return 'red';
        default:
            return 'gray';
    }
}

export function isActiveState(state: RegistrationState): boolean {
    return state === 'confirmed';
}

export function isWaitingState(state: RegistrationState): boolean {
    return state === 'waiting_list' || state === 'pending';
}

export function isFinalState(state: RegistrationState): boolean {
    return state === 'cancelled' || state === 'rejected';
}

/** A survey of the event one person can reach, through the core's survey links contract */
export interface EventSurveyLink {
    title: string;
    url: string;
    action: 'respond' | 'view_results';
}

/** The event's surveys for the person viewing it: null without a surveys module or nothing to link */
export interface EventSurveyLinks {
    /** The event's surveys page, for whoever manages them */
    manageUrl: string | null;
    surveys: EventSurveyLink[];
    /** The help guide on these surveys for this person, from the surveys module */
    guideId: string | null;
}

/** An event of «Próximos eventos» or «Últimos eventos asistidos» on the public profile, as the server's section hands it over */
export interface ProfileEvent {
    title: string;
    /** A path of the site, from the event's own route */
    url: string;
    /** ISO 8601 with the display zone's offset */
    startsAt: string | null;
    location: string | null;
}
