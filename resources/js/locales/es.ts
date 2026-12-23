export default {
    eventRegistrationsInformation: {
        edit: 'Editar la información para los inscritos',
        label: 'Información para los inscritos',
        help: 'Qué traer, dónde se entra, cómo contactar… Solo la ven quien está inscrito (confirmado o en lista de espera) y quien organiza, también en los correos de inscripción. Los enlaces se pueden pulsar.',
        count: '{count} / {max}',
        save: 'Guardar',
        saved: 'Información para los inscritos guardada.',
        error: 'No se ha podido guardar. Inténtalo de nuevo.',
    },
    eventRegistrationsSurveys: {
        manage: 'Encuestas del evento',
        respond: 'Responder "{title}"',
        results: 'Resultados de "{title}"',
    },
    eventRegistrationsEligibility: {
        membersOnly: 'Solo para socios',
        membersOnlyNotice: 'Solo pueden inscribirse los socios de la asociación.',
    },
    eventRegistrationsForm: {
        required: 'Este campo es obligatorio.',
        choose: 'Elige una opción',
    },
    eventRegistrationsRejection: {
        button: 'Inscripción rechazada',
    },
    eventRegistrationsCapacity: {
        confirmed: '{count} confirmado | {count} confirmados',
    },
    eventRegistrationsCancellation: {
        closed: {
            eventEnded: 'El evento ya ha terminado',
            eventStarted: 'El evento ya ha comenzado: ya no puedes cancelar la inscripción',
            deadlinePassed:
                'Ha pasado la fecha límite de cancelación: ya no puedes cancelar la inscripción',
        },
    },
    eventRegistrationsProfile: {
        tabLabel: 'Mis inscripciones',
        title: 'Mis inscripciones',
        loading: 'Cargando tus inscripciones…',
        upcoming: 'Próximos eventos',
        past: 'Eventos pasados',
        unavailable: 'Eventos no disponibles',
        empty: 'Todavía no te has inscrito en ningún evento.',
        browseEvents: 'Ver eventos',
        unavailableEvent: 'Evento no disponible',
        waitingListPosition: 'Puesto {position} en la lista de espera',
        retry: 'Reintentar',
        reload: 'Recargar la página',
        verificationRequired: 'Para ver tus inscripciones, verifica tu email.',
        errors: {
            loadFailed: 'No se han podido cargar tus inscripciones.',
            sessionExpired:
                'Tu sesión ha caducado. Recarga la página para volver a iniciar sesión.',
        },
        states: {
            pending: 'Pendiente',
            confirmed: 'Confirmado',
            waiting_list: 'Lista de espera',
            cancelled: 'Cancelado',
            rejected: 'Rechazado',
        },
    },
};
