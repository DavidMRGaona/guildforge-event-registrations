<?php

declare(strict_types=1);

return [
    'unpublished_event' => 'Unpublished event',
    'registrations' => [
        'label' => 'Event registrations',
        'categories' => [
            'registration' => [
                'label' => 'Your registrations: event, state, position on the waiting list and dates',
                'purpose' => 'Managing your place and telling you what affects it',
            ],
            'answers' => [
                'label' => 'Your answers to the registration form and your notes',
                'purpose' => 'Organising the event',
            ],
            'organisation_notes' => [
                'label' => 'Internal notes of the organisers about your registration',
                'purpose' => 'Managing your registration',
            ],
        ],
        'fields' => [
            'event_date' => 'Event date',
            'state' => 'State',
            'position' => 'Position on the waiting list',
            'registered_at' => 'Registered',
            'confirmed_at' => 'Confirmed',
            'cancelled_at' => 'Cancelled',
            'reminder_sent_at' => 'Reminder sent',
            'notes' => 'Your notes',
            'organisation_notes' => 'Notes of the organisers',
        ],
        'unknown_question' => 'A question no longer in the form',
        'numbered_question' => 'Question ":question"',
        'yes' => 'Yes',
        'no' => 'No',
    ],
    'notification_addresses' => [
        'label' => 'Registration notices by email',
        'category' => 'Your address as the "Notification email" of an event',
        'purpose' => 'Telling of each registration in the event',
        'field' => 'Notification email',
    ],
];
