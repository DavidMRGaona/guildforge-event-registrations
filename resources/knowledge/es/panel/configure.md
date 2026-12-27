---
id: event-registrations.panel.configure
title: Abrir las inscripciones de un evento
summary: Habilita las inscripciones de un evento y decide sus plazas, su lista de espera, sus fechas, si se revisan a mano, si son solo para socios, la información para los inscritos y a qué dirección avisar de cada inscripción.
category: activities
audience: panel
order: 160
keywords: [email de notificación, correo a la organización, aviso de inscripción, habilitar inscripciones, abrir inscripciones, activar inscripciones, configurar inscripciones, plazas, aforo, máximo de participantes, lista de espera, fecha de apertura, fecha de cierre, fecha límite de cancelación, confirmación manual, revisar inscripciones, solo socios, cerrar inscripciones, información para los inscritos, qué traer, cómo llegar, mensaje de confirmación, correo de confirmación, mensaje propio]
related: [event-registrations.panel.overview, event-registrations.panel.manage-registrations, event-registrations.panel.settings, core.panel.manage-events, core.panel.association-role]
conditions:
  permissions:
    all: ['events.update', 'event-registrations:registrations.manage_config']
---
Las inscripciones de cada evento se configuran en su ficha, en la pestaña **Configuración**. El evento tiene que existir: si lo estás creando, guárdalo primero.

## Abrir la configuración

1. En el menú lateral, abre **Contenido** y elige **Eventos**.
2. Entra en el evento.
3. Abre la pestaña **Configuración**.
4. Activa **Inscripciones habilitadas**. Al activarlo aparecen las demás secciones.
5. Rellena lo que necesites y pulsa **Guardar configuración**. Sale el aviso "Configuración guardada".

> [!IMPORTANT]
> Esta pestaña se guarda con su propio botón, **Guardar configuración**. **Guardar cambios**, el botón de la pestaña **Detalles**, no guarda las inscripciones.

En cuanto lo guardas, la página del evento en la web muestra el botón **Inscribirse**, siempre que el evento esté publicado. También aparece la pestaña **Inscripciones** en la ficha. Si no la ves aún, recarga la página.

Un evento que nunca se ha guardado aquí usa los valores por defecto de la configuración del módulo, que explica la guía de ajustes.

## Capacidad

- **Máximo de participantes**: cuántas personas pueden tener plaza. Déjalo vacío para no poner límite.
- **Lista de espera habilitada**: con las plazas llenas, la gente puede ponerse en la cola. Sin ella, el botón dice **Evento completo**.
- **Máximo en lista de espera**: cuántas personas caben en la cola. Déjalo vacío para no poner límite.

## Fechas

- **Apertura de inscripciones**: desde cuándo se puede uno inscribir. Vacío, desde ya.
- **Cierre de inscripciones**: hasta cuándo. Tiene que ser posterior a la apertura.
- **Fecha límite de cancelación**: hasta cuándo puede cancelar quien está inscrito. Vacío, hasta el inicio del evento.

Ni el cierre ni la fecha límite pueden ser posteriores al inicio del evento: el inicio cierra las inscripciones y las cancelaciones pase lo que pase. Desde ese momento la lista de espera tampoco corre.

## Opciones

- **Requiere confirmación manual**: cada inscripción queda **Pendiente** hasta que la confirmas en la pestaña **Inscripciones**. Las pendientes no ocupan plaza.
- **Solo socios**: solo se pueden inscribir quienes tienen el rol de {{association_role}}, el que se elige en **Configuración del sitio** → **Autenticación**. Los demás ven el botón **Solo para socios**, sin poder pulsarlo.

## Información para los inscritos

En **Notificaciones** puedes escribir la **Información para los inscritos** de este evento: qué traer, dónde se entra, cómo llegar, a quién llamar. Por ejemplo, "Trae tu ejército pintado" o "La partida es en la sala 3: llama al timbre al llegar".

- Sale, con el título "Información para los inscritos", en los correos de inscripción a quien se inscribe: inscripción recibida, inscripción confirmada, lista de espera, plaza disponible y recordatorio. No sale en los de rechazo ni de cancelación, ni en el aviso a la organización.
- Sale también en la página del evento, debajo del botón de inscripción, pero solo para quien está inscrito (confirmado o en lista de espera), quien propuso el evento y quien gestiona las inscripciones en el panel. Nadie más la ve, así que puedes poner datos de contacto o de acceso.
- Es texto con enlaces, de hasta 1000 caracteres. Las direcciones que empiezan por `http://` o `https://` se pueden pulsar. Los asteriscos o el HTML salen tal cual. Los saltos de línea se respetan y una línea en blanco separa párrafos.
- Se puede cambiar en cualquier momento, también con el evento publicado. Cada correo lleva la que haya cuando sale: un recordatorio enviado días después lleva la vigente. Los correos ya enviados no cambian.
- Quien propuso el evento desde la web también puede cambiarla desde la página del evento, sin pasar por revisión. Cada cambio queda registrado con quién lo hizo y cuándo, nunca con el texto.
- Vacía, los correos salen como siempre y la página no muestra nada.
- Es un texto del evento: no se borra con los datos de una persona. Pon el contacto de alguien solo si está de acuerdo, y quítalo cuando ya no haga falta.

El texto que es igual en todos los eventos (cómo pagar, normas de la asociación) va mejor en **Contenido de los correos**: lo explica la guía "Ajustes de inscripciones".

## Email de notificación

En **Notificaciones**, el **Email de notificación** recibe un correo cada vez que alguien se inscribe en el evento: dice quién es, con su nombre público (o "Participante sin nombre público" si no lo tiene) y su email, y el estado de su inscripción (confirmada, pendiente o en lista de espera, con su puesto). Sirve para cualquier dirección, por ejemplo la de quien organiza el evento o un buzón compartido de la organización.

- El correo no enlaza al panel, porque la dirección puede ser de alguien que no entra en él. La lista completa está en la pestaña **Inscripciones**.
- Vacío, no se envía nada. Quien gestiona las inscripciones en el panel recibe igualmente el aviso de la campana, que lleva a esa pestaña.
- No sale para eventos que ya han terminado.
- Si la persona de esa dirección pide que se borren sus datos, el campo se vacía y dejan de enviarse los correos.

## Cerrar o quitar las inscripciones

Para cerrar las inscripciones antes de tiempo, pon un **Cierre de inscripciones** o desactiva **Inscripciones habilitadas** y guarda. Desactivarlas quita el botón de la web, pero no borra a nadie: los inscritos siguen en la pestaña **Inscripciones**, y las plazas, las fechas y las opciones se conservan para cuando vuelvas a activarlas.

## Si algo no sale bien

- **"No puede ser posterior al inicio del evento (…)"**: el cierre o la fecha límite de cancelación caen después del inicio. Adelántalos o déjalos vacíos.
- **La web no muestra el botón**: comprueba que **Inscripciones habilitadas** está activado y guardado, y que el evento está publicado.
- **Nadie puede inscribirse aunque el botón sale**: mira la **Apertura de inscripciones** y el **Cierre de inscripciones**, y si el evento ya ha empezado.

[[action:filament.admin.resources.events.index|Ver los eventos]]
