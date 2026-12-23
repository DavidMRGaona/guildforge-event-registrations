export default {
    eventRegistrationsInformation: {
        edit: 'Edit the information for participants',
        label: 'Information for participants',
        help: 'What to bring, how to get in, whom to contact… Only whoever is registered (confirmed or on the waiting list) and the organisers see it, also in the registration mails. Links can be clicked.',
        count: '{count} / {max}',
        save: 'Save',
        saved: 'Information for participants saved.',
        error: 'It could not be saved. Try again.',
    },
    eventRegistrationsSurveys: {
        manage: 'Event surveys',
        respond: 'Answer "{title}"',
        results: 'Results of "{title}"',
    },
    eventRegistrationsEligibility: {
        membersOnly: 'Members only',
        membersOnlyNotice: 'Only members of the association can register.',
    },
    eventRegistrationsForm: {
        required: 'This field is required.',
        choose: 'Choose an option',
    },
    eventRegistrationsRejection: {
        button: 'Registration rejected',
    },
    eventRegistrationsCapacity: {
        confirmed: '{count} confirmed | {count} confirmed',
    },
    eventRegistrationsCancellation: {
        closed: {
            eventEnded: 'The event has already ended',
            eventStarted:
                'The event has already started: you can no longer cancel your registration',
            deadlinePassed:
                'The cancellation deadline has passed: you can no longer cancel your registration',
        },
    },
    eventRegistrationsProfile: {
        tabLabel: 'My registrations',
        title: 'My registrations',
        loading: 'Loading your registrations…',
        upcoming: 'Upcoming events',
        past: 'Past events',
        unavailable: 'Unavailable events',
        empty: 'You have not registered for any event yet.',
        browseEvents: 'Browse events',
        unavailableEvent: 'Event not available',
        waitingListPosition: 'Position {position} on the waiting list',
        retry: 'Try again',
        reload: 'Reload the page',
        verificationRequired: 'To see your registrations, verify your email.',
        errors: {
            loadFailed: 'Your registrations could not be loaded.',
            sessionExpired: 'Your session has expired. Reload the page to sign in again.',
        },
        states: {
            pending: 'Pending',
            confirmed: 'Confirmed',
            waiting_list: 'Waiting list',
            cancelled: 'Cancelled',
            rejected: 'Rejected',
        },
    },
};
