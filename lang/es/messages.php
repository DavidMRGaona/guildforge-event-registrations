<?php

declare(strict_types=1);

return [
    // Navigation
    'navigation' => 'Inscripciones',
    'navigation_group' => 'Contenido',

    // Outside the team, whoever has no public name: the account name never leaves it
    'no_public_name' => 'Participante sin nombre público',

    // States
    'states' => [
        'pending' => 'Pendiente',
        'confirmed' => 'Confirmado',
        'waiting_list' => 'Lista de espera',
        'cancelled' => 'Cancelado',
        'rejected' => 'Rechazado',
    ],

    // Buttons and actions
    'register' => 'Inscribirse',
    'cancel_registration' => 'Cancelar inscripción',
    'registration_closed' => 'Inscripciones cerradas',
    'event_full' => 'Evento completo',
    'join_waiting_list' => 'Unirse a lista de espera',
    'your_position' => 'Tu posición: :position',

    // Fields
    'fields' => [
        'user' => 'Usuario',
        'email' => 'Email',
        'state' => 'Estado',
        'position' => 'Posición',
        'confirmed_at' => 'Confirmado el',
        'created_at' => 'Fecha de inscripción',
        'account_gone' => 'Cuenta dada de baja',
        'admin_notes' => 'Notas del administrador',
        'admin_notes_help' => 'La persona inscrita puede leer estas notas si pide una copia de sus datos. No escribas aquí datos de otras personas.',
        'admin_notes_anonymized' => 'La cuenta se ha anonimizado: ya no se pueden añadir notas sobre ella.',
        'notes' => 'Notas',
        'form_data' => 'Datos adicionales',
    ],

    // Actions
    'actions' => [
        'confirm' => 'Confirmar',
        'reject' => 'Rechazar',
        'move_to_waiting' => 'Mover a lista de espera',
        'stats' => 'Estadísticas',
        'confirm_selected' => 'Confirmar seleccionados',
        'reject_selected' => 'Rechazar seleccionados',
        'export' => 'Exportar',
    ],

    // Surveys (through the core's survey subject contract)
    'surveys' => [
        'source_label' => 'Evento',
        'attributes' => [
            'members_only' => 'Solo socios',
        ],
    ],

    // Activity (through the core's activity contract)
    'activity' => [
        'event_label' => 'Eventos asistidos',
    ],

    // Bulk actions
    'bulk' => [
        'confirm_description' => '¿Estás seguro de que quieres confirmar las inscripciones seleccionadas?',
        'reject_description' => '¿Estás seguro de que quieres rechazar las inscripciones seleccionadas?',
        'confirmed_count' => '{1} Se ha confirmado 1 inscripción.|[2,*] Se han confirmado :count inscripciones.',
        'rejected_count' => '{1} Se ha rechazado 1 inscripción.|[2,*] Se han rechazado :count inscripciones.',
        'skipped_cannot_confirm' => '{1} Se ha saltado 1 que no se podía confirmar (cancelada, rechazada o ya confirmada).|[2,*] Se han saltado :count que no se podían confirmar (canceladas, rechazadas o ya confirmadas).',
        'skipped_cannot_reject' => '{1} Se ha saltado 1 que no se podía rechazar (cancelada o ya rechazada).|[2,*] Se han saltado :count que no se podían rechazar (canceladas o ya rechazadas).',
        'skipped_full' => '{1} Se ha saltado 1 por falta de plazas.|[2,*] Se han saltado :count por falta de plazas.',
    ],

    // Modal confirmations
    'modal' => [
        'confirm_description' => '¿Estás seguro de que quieres confirmar esta inscripción?',
        'reject_description' => '¿Estás seguro de que quieres rechazar esta inscripción?',
        'move_to_waiting_description' => '¿Estás seguro de que quieres mover esta inscripción a la lista de espera?',
    ],

    // Notifications
    'notifications' => [
        'confirmed' => 'Inscripción confirmada',
        'rejected' => 'Inscripción rechazada',
        'moved_to_waiting' => 'Movido a lista de espera',
        'bulk_confirmed' => 'Inscripciones confirmadas',
        'none_to_confirm' => 'No hay inscripciones para confirmar',
        'none_to_reject' => 'No hay inscripciones para rechazar',
        'bulk_rejected' => 'Inscripciones rechazadas',
        'event_full' => 'No quedan plazas libres: el evento está completo.',
    ],

    // Stats
    'stats' => [
        'confirmed' => 'Confirmados',
        'confirmed_description' => 'Total de inscripciones confirmadas',
        'waiting_list' => 'Lista de espera',
        'waiting_list_description' => 'Total en lista de espera',
        'pending' => 'Pendientes',
        'pending_description' => 'Inscripciones pendientes de confirmar',
    ],

    // Config page
    'config' => [
        'title' => 'Configuración',
        'description' => 'Configura las opciones de inscripción para este evento',
        'general' => 'General',
        'registration_enabled' => 'Inscripciones habilitadas',
        'capacity' => 'Capacidad',
        'max_participants' => 'Máximo de participantes',
        'max_participants_help' => 'Dejar vacío para sin límite',
        'waiting_list_enabled' => 'Lista de espera habilitada',
        'max_waiting_list' => 'Máximo en lista de espera',
        'max_waiting_list_help' => 'Dejar vacío para sin límite',
        'dates' => 'Fechas',
        'registration_opens_at' => 'Apertura de inscripciones',
        'registration_closes_at' => 'Cierre de inscripciones',
        'cancellation_deadline' => 'Fecha límite de cancelación',
        'not_after_event_start' => 'No puede ser posterior al inicio del evento (:date)',
        'options' => 'Opciones',
        'requires_confirmation' => 'Requiere confirmación manual',
        'requires_confirmation_help' => 'Las inscripciones quedan pendientes hasta que un administrador las confirme',
        'members_only' => 'Solo socios',
        'members_only_help' => 'Solo pueden inscribirse los socios: los usuarios con el rol de socio elegido en Configuración del sitio → Autenticación.',
        'notifications' => 'Notificaciones',
        'notification_email' => 'Email de notificación',
        'notification_email_help' => 'Recibe un correo cada vez que alguien se inscribe, con su nombre público, su email y el estado de la inscripción. El correo no enlaza al panel.',
        'confirmation_message' => 'Información para los inscritos',
        'confirmation_message_help' => 'Qué traer, dónde se entra, cómo contactar… Sale en los correos a quien se inscribe (recibida, confirmada, lista de espera, plaza disponible y recordatorio) y en la página del evento, solo para quien está inscrito (confirmado o en lista de espera) y quien lo organiza. Texto con enlaces, hasta :max caracteres. Quien propuso el evento también puede cambiarla desde la página del evento. No se borra con los datos de una persona.',
        'save' => 'Guardar configuración',
        'saved' => 'Configuración guardada',
        'create' => 'Configurar inscripciones',
        'edit_title' => 'Editar configuración de inscripciones',
        'empty_title' => 'Sin configuración',
        'empty_description' => 'Configura los ajustes de inscripción para este evento',
    ],

    // Export
    'export' => [
        'deleted_user' => 'Usuario eliminado',
    ],

    // Errors
    'errors' => [
        'invalid_answers' => 'Revisa las respuestas marcadas en el formulario.',
        'account_unavailable' => 'Tu cuenta ya no está activa.',
        'participant_information_without_registrations' => 'La información para los inscritos solo se puede cambiar mientras el evento tiene las inscripciones activadas.',
        'cannot_edit_participant_information' => 'Solo quien propuso el evento puede cambiar la información para los inscritos.',
        'registration_closed' => 'Las inscripciones están cerradas',
        'event_full' => 'El evento está completo',
        'already_registered' => 'Ya estás inscrito en este evento',
        'registration_rejected' => 'Tu inscripción en este evento fue rechazada. Si crees que es un error, contacta con la organización.',
        'not_found' => 'Inscripción no encontrada',
        'cannot_cancel' => 'No se puede cancelar la inscripción',
        'unauthenticated' => 'Debes iniciar sesión',
        'members_only' => 'Solo los socios pueden inscribirse en este evento',
        'event_started' => 'El evento ya ha comenzado',
        'cannot_cancel_started' => 'No puedes cancelar la inscripción: el evento ya ha comenzado',
        'event_not_found' => 'Evento no encontrado',
    ],

    // Success
    'success' => [
        'participant_information_saved' => 'Información para los inscritos guardada.',
        'registered' => 'Te has inscrito correctamente',
        'cancelled' => 'Inscripción cancelada',
    ],

    // Validation
    'validation' => [
        'answer_required' => 'Este campo es obligatorio.',
        'answer_not_offered' => 'Elige una de las opciones que se ofrecen.',
        'form_data_array' => 'Los datos del formulario deben ser válidos',
        'notes_max' => 'Las notas no pueden superar los 500 caracteres',
    ],

    // Permissions
    'permissions' => [
        'view_any' => 'Ver listado de inscripciones',
        'view' => 'Ver detalle de inscripción',
        'create' => 'Crear inscripciones',
        'update' => 'Editar inscripciones',
        'delete' => 'Eliminar inscripciones',
        'manage_config' => 'Gestionar configuración de inscripciones',
        'export' => 'Exportar inscripciones',
        'manage_surveys' => 'Gestionar las encuestas de los eventos',
        'manage_settings' => 'Gestionar los ajustes del módulo de inscripciones',
    ],

    // Mail preferences
    'mail' => [
        'section' => 'Inscripciones a eventos',
        'subject_event' => 'Evento',
        'registrations' => [
            'label' => 'Mis inscripciones',
            'description' => 'Inscripción, confirmación, rechazo, cancelación y plaza libre en la lista de espera.',
            'reason' => 'Confirman algo que has hecho o cambian tus planes.',
        ],
        'reminders' => [
            'label' => 'Recordatorios de eventos',
            'description' => 'Aviso unas horas antes de un evento en el que tienes plaza.',
        ],
        'management' => [
            'label' => 'Inscripciones nuevas',
            'description' => 'Aviso en la web cuando alguien se inscribe en un evento, para quien gestiona las inscripciones.',
        ],
    ],

    // Notices in the bell
    'notices' => [
        'registered' => 'Tu inscripción a ":event" está pendiente de revisión',
        'registered_confirmed' => 'Tu inscripción a ":event" está confirmada',
        'registered_waiting_list' => 'Estás en la lista de espera de ":event"',
        'confirmed' => 'Tu inscripción a ":event" ha sido confirmada',
        'promoted' => 'Hay plaza para ti en ":event"',
        'cancelled' => 'Tu inscripción a ":event" ha sido cancelada',
        'rejected' => 'Tu inscripción a ":event" no ha sido aceptada',
        'reminder' => 'Recordatorio: ":event" empieza pronto',
        'manager_registered' => ':user se inscribió en ":event"',
        'manager_registered_grouped' => '{0} :user se inscribió en ":event"|{1} :user y 1 más se inscribieron en ":event"|[2,*] :user y :count más se inscribieron en ":event"',
        'manager_state' => 'Estado: :state',
        'manager_state_position' => 'Estado: :state (puesto :position)',
    ],

    // Emails
    'emails' => [
        'greeting' => '¡Hola, :name!',
        'event_details' => 'Detalles del evento:',
        'date' => 'Fecha',
        'location' => 'Ubicación',
        'view_event' => 'Ver evento',
        'view_events' => 'Ver eventos',

        // Confirmation email
        'confirmed_subject' => 'Inscripción confirmada: :event',
        'confirmed_body' => 'Tu inscripción al evento ":event" ha sido confirmada.',

        // Waiting list email
        'waiting_list_subject' => 'Lista de espera: :event',
        'your_position' => 'Tu posición en la lista de espera es: **:position**',
        'waiting_list_info' => 'Te notificaremos si se libera una plaza.',

        // Promotion email
        'promoted_subject' => '¡Plaza disponible en :event!',
        'promoted_body' => '¡Buenas noticias! Se ha liberado una plaza en el evento ":event".',
        'promoted_info' => 'Tu inscripción ha sido confirmada automáticamente.',

        // Cancellation email
        'cancelled_subject' => 'Inscripción cancelada: :event',
        'cancelled_body' => 'Tu inscripción al evento ":event" ha sido cancelada.',
        'cancelled_info' => 'Si deseas volver a inscribirte, puedes hacerlo desde la página del evento.',

        // Registration email
        'registered_subject' => 'Inscripción recibida: :event',
        'registered_body' => 'Hemos recibido tu inscripción al evento ":event".',
        'registered_pending' => 'Tu inscripción está pendiente de confirmación por parte de un administrador.',
        'registered_confirmed_body' => 'Te has inscrito en el evento ":event" y tu plaza está confirmada.',
        'registered_waiting_list_body' => 'Te has apuntado a la lista de espera del evento ":event".',

        // Rejection email
        'rejected_subject' => 'Inscripción rechazada: :event',
        'rejected_body' => 'Lamentamos informarte de que tu inscripción al evento ":event" ha sido rechazada.',

        // Admin notification email
        'admin_greeting' => '¡Hola!',
        'admin_new_registration_subject' => 'Nueva inscripción: :event',
        'admin_new_registration_body' => ':user (:email) se ha inscrito al evento ":event".',
        'admin_registration_state' => 'Estado de la inscripción: **:state**',
        'admin_waiting_list_position' => 'Posición en lista de espera: **:position**',
        'admin_requires_confirmation' => 'Esta inscripción requiere confirmación manual.',

        // Reminder email
        'reminder_subject' => 'Recordatorio: :event, :date',
        'reminder_body' => 'Te recordamos tu inscripción en el evento ":event", que empieza el :date.',
        'reminder_cancel' => 'Si al final no puedes venir, cancela tu inscripción desde la página del evento para dejar la plaza libre.',

        // Editable from «Contenido de los correos» (event-registrations#151)
        'editable' => [
            'registration_received' => [
                'label' => 'Inscripción recibida',
                'description' => 'A quien se inscribe, cuando su inscripción queda pendiente de que la organización la confirme.',
            ],
            'registration_confirmed' => [
                'label' => 'Inscripción confirmada',
                'description' => 'A quien se inscribe, cuando tiene plaza: al inscribirse, si no hace falta confirmarla, o cuando la organización la confirma.',
            ],
            'waiting_list' => [
                'label' => 'Lista de espera',
                'description' => 'A quien se inscribe, cuando el evento está lleno y entra en la lista de espera.',
            ],
            'waiting_list_promoted' => [
                'label' => 'Plaza disponible',
                'description' => 'A quien estaba en la lista de espera, cuando se libera una plaza y pasa a tenerla.',
            ],
            'event_reminder' => [
                'label' => 'Recordatorio del evento',
                'description' => 'A quien tiene plaza, antes de que empiece el evento.',
            ],
            'registration_rejected' => [
                'label' => 'Inscripción rechazada',
                'description' => 'A quien se inscribe, cuando la organización rechaza su inscripción.',
            ],
            'registration_cancelled' => [
                'label' => 'Inscripción cancelada',
                'description' => 'A quien se inscribe, cuando se cancela su inscripción.',
            ],
            'placeholders' => [
                'name' => 'Nombre de quien se inscribe',
                'site' => 'Nombre del sitio',
                'event' => 'Título del evento',
                'date' => 'Fecha y hora de inicio del evento',
                'location' => 'Lugar del evento',
                'event_url' => 'Enlace a la página del evento',
                'position' => 'Posición en la lista de espera',
            ],
            'variants' => [
                'by_organisers' => 'Confirmada por la organización',
                'on_sign_up' => 'Confirmada al inscribirse',
            ],
            'sample' => [
                'name' => 'Ana',
                'event' => 'Jornada de rol',
                'location' => 'Local de la asociación',
                'participant_information' => 'La partida es en la sala 3: llama al timbre al llegar.',
            ],
        ],
    ],

    // Settings
    'settings' => [
        'navigation' => 'Inscripciones',
        'title' => 'Ajustes de inscripciones',
        'save' => 'Guardar configuración',
        'saved' => 'Configuración guardada',
        'general' => 'General',
        'default_registration_enabled' => 'Inscripciones habilitadas por defecto',
        'default_registration_enabled_help' => 'Si está activado, las inscripciones estarán habilitadas por defecto en los nuevos eventos',
        'default_waiting_list' => 'Lista de espera habilitada por defecto',
        'default_requires_confirmation' => 'Requiere confirmación por defecto',
        'default_max_participants' => 'Máximo de participantes por defecto',
        'default_max_waiting_list' => 'Máximo en lista de espera por defecto',
        'emails' => 'Emails',
        'send_confirmation_email' => 'Enviar email de confirmación',
        'send_promotion_email' => 'Enviar email de promoción',
        'send_cancellation_email' => 'Enviar email de cancelación',
        'send_reminder_email' => 'Enviar recordatorio antes del evento',
        'send_reminder_email_help' => 'Un correo a cada inscripción confirmada las horas indicadas antes del inicio. Desactivado por defecto.',
        'reminder_hours_before' => 'Antelación del recordatorio (horas)',
        'send_registration_email' => 'Enviar email de inscripción',
    ],
    'proposal_request' => [
        'label' => 'Inscripciones',
        'question' => '¿Quieres inscripciones?',
        'capacity' => 'Aforo',
        'capacity_help' => 'Número máximo de personas. Déjalo vacío si no hay límite.',
        'waiting_list' => 'Lista de espera',
        'already_configured' => 'El evento ya tiene configuradas las inscripciones.',
        'without_capacity' => 'Inscripciones sin límite de aforo',
        'with_capacity' => 'Inscripciones con aforo de :capacity',
        'with_capacity_and_waiting_list' => 'Inscripciones con aforo de :capacity y lista de espera',
    ],

    // The person's public profile (core >= 3.79): only they and the staff who can open the event's registrations tab in the panel see these
    'public_profile' => [
        'upcoming' => [
            'label' => 'Próximos eventos',
            'description' => 'Los próximos eventos en los que tienes la inscripción confirmada. Solo los ves tú y el personal que puede abrir la pestaña de inscripciones de ese evento en el panel.',
        ],
        'attended' => [
            'label' => 'Eventos asistidos',
        ],
        'past' => [
            'label' => 'Últimos eventos asistidos',
            'description' => 'Los últimos eventos que han terminado con tu inscripción confirmada. Solo los ves tú y el personal que puede abrir la pestaña de inscripciones de ese evento en el panel.',
        ],
    ],
];
