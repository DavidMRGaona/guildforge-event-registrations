<?php

declare(strict_types=1);

return [
    'unpublished_event' => 'Evento sin publicar',
    'registrations' => [
        'label' => 'Inscripciones a eventos',
        'categories' => [
            'registration' => [
                'label' => 'Tus inscripciones: evento, estado, posición en la lista de espera y fechas',
                'purpose' => 'Gestionar tu plaza y avisarte de lo que le afecta',
            ],
            'answers' => [
                'label' => 'Tus respuestas al formulario de inscripción y tus notas',
                'purpose' => 'Organizar el evento',
            ],
            'organisation_notes' => [
                'label' => 'Notas internas de la organización sobre tu inscripción',
                'purpose' => 'Gestionar tu inscripción',
            ],
        ],
        'fields' => [
            'event_date' => 'Fecha del evento',
            'state' => 'Estado',
            'position' => 'Posición en la lista de espera',
            'registered_at' => 'Inscripción',
            'confirmed_at' => 'Confirmada',
            'cancelled_at' => 'Cancelada',
            'reminder_sent_at' => 'Recordatorio enviado',
            'notes' => 'Tus notas',
            'organisation_notes' => 'Notas de la organización',
        ],
        'unknown_question' => 'Pregunta que ya no está en el formulario',
        'numbered_question' => 'Pregunta ":question"',
        'yes' => 'Sí',
        'no' => 'No',
    ],
    'notification_addresses' => [
        'label' => 'Avisos de inscripción por correo',
        'category' => 'Tu dirección en el "Email de notificación" de un evento',
        'purpose' => 'Avisar de cada inscripción en el evento',
        'field' => 'Email de notificación',
    ],
];
