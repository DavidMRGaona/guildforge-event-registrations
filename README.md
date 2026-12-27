# Inscripciones a eventos

Inscripciones a los eventos de GuildForge: aforo, lista de espera con promoción automática, confirmación manual, eventos solo para socios, emails al usuario y al organizador, exportación a CSV y gestión desde el panel.

## Características

- **Inscripción desde la ficha del evento**: el botón se inyecta solo en la página del evento.
- **Mis inscripciones en Ajustes de la cuenta**: una pestaña de Ajustes de la cuenta lista las inscripciones del usuario, separadas en próximos eventos, eventos pasados y «Eventos no disponibles» (las de eventos que no están publicados), con la fecha, el lugar, el estado y la posición en la lista de espera.
- **Aforo y lista de espera**: máximo de participantes y de plazas en espera. Cuando se libera una plaza confirmada (el inscrito cancela, o desde el panel se rechaza, se pasa a lista de espera, se cambia de estado o se elimina, o su cuenta se desactiva o se anonimiza), las primeras personas de la lista pasan a confirmadas hasta llenar las plazas libres. Quien se pasa a lista de espera desde el panel va al final y no recupera la plaza en ese momento, aunque nadie más espere. Desde el inicio del evento no se promociona a nadie.
- **Confirmación manual**: las inscripciones quedan pendientes hasta que alguien las confirma desde el panel.
- **Fechas**: apertura y cierre de inscripciones y fecha límite para cancelar. El inicio del evento cierra inscripciones, cancelaciones y lista de espera aunque las fechas configuradas sean posteriores, y desde ese momento nadie pasa de la lista de espera a confirmado. Las acciones del panel (confirmar, rechazar, mover a lista de espera, editar, eliminar) no tienen ese límite.
- **Solo socios**: si se activa en el evento, solo pueden inscribirse (o entrar en la lista de espera) los socios de la asociación, es decir, los usuarios con el rol de socio del core. La ficha del evento no ofrece la inscripción a quien no lo es (el botón muestra "Solo para socios") y el servidor la rechaza igualmente con "Solo los socios pueden inscribirse en este evento" (HTTP 403).
- **Verificación de email**: si el core exige verificar el email y la cuenta aún no lo ha hecho, la ficha del evento muestra el botón desactivado con el motivo («Para inscribirte, verifica tu email.» o «Para cancelar tu inscripción, verifica tu email.») y un enlace a la página de verificación, y la pestaña «Mis inscripciones» explica que hay que verificar el email para ver las inscripciones. Ver [Verificación de email](#verificación-de-email).
- **Emails**: inscripción recibida (con la posición si queda en lista de espera), confirmación desde el panel, plaza liberada y cancelación; aviso opcional a un email del organizador. No se envían emails de eventos ya terminados. Los correos a quien se inscribe se pueden adaptar desde **Contenido de los correos** del core. Ver [Correos editables](#correos-editables).
- **Información para los inscritos**: un texto con enlaces por evento (qué traer, dónde se entra) que sale en los correos a quien participa y en la página del evento, solo para quien está inscrito y quien lo organiza. Ver [Información para los inscritos](#información-para-los-inscritos).
- **Exportación**: descarga en CSV de las inscripciones de un evento.
- **Widget del dashboard**: totales de inscripciones confirmadas, en lista de espera y pendientes.
- **Encuestas**: con el módulo de encuestas instalado, cada evento publicado se puede encuestar al terminar, y quien participó (los inscritos confirmados y lo que digan otros módulos, como los jugadores y directores de sus mesas) la responde desde la ficha. Ver [Encuestas](#encuestas).
- **Zonas horarias**: las fechas se guardan en la zona de almacenamiento del sitio (UTC cuando el sitio lo usa) y todo lo que ve una persona (emails, CSV, panel) se muestra en la zona de visualización del sitio (por defecto Europe/Madrid).

## Requisitos

- GuildForge core `^3.128.0` (textos de los módulos en la política de privacidad; antes, protección de los textos exportados contra fórmulas; antes, contrato de datos personales; antes, texto literal de lo que escriben las personas en las líneas fijas de los correos; antes, contenido editable de los correos e «Información para los inscritos»; antes, participantes de un evento para su encuesta; antes, eventos de uso de la analítica del core; antes, clases de botón del core en los enlaces a las encuestas de la ficha de evento; antes, almacenamiento de fechas en UTC, zona horaria de visualización, contrato de encuestas y campo «Encuesta al terminar», calendario personal, perfil público)
- PHP >= 8.5, Laravel >= 13, Filament 5

El core rechaza el módulo si no se cumplen (`module.json` → `requires`).

## Instalación

1. Descarga `event-registrations-X.Y.Z.zip` de la última release de `DavidMRGaona/guildforge-event-registrations` en GitHub.
2. En el panel, activa el modo mantenimiento (**Configuración del sitio** → pestaña **Mantenimiento**).
3. En **Módulos**, pulsa **Instalar / actualizar** y sube el ZIP.
4. Pulsa **Habilitar** en el módulo: la primera vez ejecuta sus migraciones.
5. Desactiva el modo mantenimiento.

Las versiones nuevas se aplican desde **Actualizaciones de módulos** (también con el modo mantenimiento activo) o con `php artisan module:update event-registrations`.

### En desarrollo

Con el repositorio clonado en `src/modules/event-registrations`:

```bash
php artisan module:discover
php artisan module:enable event-registrations
```

Los componentes Vue se compilan con las herramientas del core, desde `src/`:

```bash
docker exec guildforge_node npm run build:module -- event-registrations
```

En las releases los assets se compilan en el workflow y van dentro del ZIP.

## Uso en el panel

Al editar un evento aparecen dos pestañas:

- **Configuración** (siempre visible): opciones de inscripción del evento.
- **Inscripciones** (visible si las inscripciones están habilitadas o el evento ya tiene inscripciones): listado con filtro por estado y las acciones confirmar, rechazar, mover a lista de espera, editar y eliminar; en bloque, confirmar, rechazar y eliminar.

La acción **Exportar** de la pestaña **Inscripciones** descarga `inscripciones-<slug>.csv` con nombre, email, estado, posición, fecha de confirmación y fecha de inscripción, también de los usuarios desactivados. El archivo va en UTF-8 con BOM para que las hojas de cálculo respeten los acentos y usa `;` como separador (el que espera Excel con la configuración regional española). Los valores que una hoja de cálculo ejecutaría como fórmula (los que empiezan por `=`, `+`, `-`, `@`, tabulador o retorno de carro) se exportan precedidos de un apóstrofo. También lo lleva lo que sigue a una coma, un punto y coma, un tabulador o un salto de línea, por si alguien abre el archivo con otro separador. Solo la ven quienes tienen el permiso `registrations.export`.

### Configuración por evento

| Campo | Descripción |
|-------|-------------|
| Inscripciones habilitadas | Activa o desactiva las inscripciones del evento |
| Máximo de participantes | Límite de plazas (vacío = sin límite) |
| Lista de espera habilitada | Admite lista de espera cuando el evento está completo |
| Máximo en lista de espera | Límite de la lista de espera (vacío o 0 = sin límite) |
| Apertura de inscripciones | Desde cuándo se aceptan inscripciones |
| Cierre de inscripciones | Hasta cuándo se aceptan inscripciones; no puede ser posterior al inicio del evento, que las cierra siempre |
| Fecha límite de cancelación | Hasta cuándo puede cancelar el usuario; no puede ser posterior al inicio del evento, y sin fecha se puede cancelar hasta el inicio |
| Requiere confirmación manual | Las inscripciones quedan pendientes hasta que se confirman |
| Solo socios | Solo pueden inscribirse los socios (rol de socio del core) |
| Email de notificación | Recibe un aviso con cada inscripción nueva, con el nombre público de quien se inscribe (ver [Qué nombre se enseña](#qué-nombre-se-enseña)). Se vacía al borrar los datos de esa dirección (ver [Datos personales](#datos-personales-core--3117)) |
| Información para los inscritos | Texto con enlaces de hasta 1000 caracteres (columna `confirmation_message`); ver [Información para los inscritos](#información-para-los-inscritos) |

### Quién es socio

Un socio es un usuario con el rol de socio del core, el que se elige en **Configuración del sitio** → **Autenticación** (`socio` por defecto). El rol `member`, que tiene cualquier usuario registrado, no basta. El módulo se lo pregunta al core en cada comprobación, así que un cambio en ese ajuste se aplica sin tocar el módulo. Los administradores no tienen excepción: sin el rol de socio tampoco pueden inscribirse en un evento solo para socios.

La comprobación se hace en dos sitios con la misma regla: al inscribirse (el servidor responde 403) y en el estado del evento (`meets_members_only`), que la ficha usa para desactivar el botón. Los visitantes sin sesión siguen viendo el botón, que los lleva a iniciar sesión. Quien ya tenía una inscripción activa la conserva y puede cancelarla aunque haya perdido el rol de socio.

### Ajustes del módulo

Se editan en el panel: **Sistema** → **Configuración** → **Inscripciones**. Hace falta el permiso «Gestionar los ajustes del módulo de inscripciones», que no se concede a ningún rol por defecto. Los valores por defecto se aplican a los eventos que todavía no tienen configuración propia.

| Ajuste | Descripción |
|--------|-------------|
| Inscripciones habilitadas por defecto | Estado inicial de los eventos sin configuración |
| Lista de espera habilitada por defecto | Ídem para la lista de espera |
| Requiere confirmación por defecto | Ídem para la confirmación manual |
| Máximo de participantes por defecto | Aforo inicial (vacío = sin límite) |
| Máximo en lista de espera por defecto | Límite inicial de la lista de espera (vacío o 0 = sin límite) |
| Enviar email de inscripción | Email al inscribirse (confirmada, pendiente o en lista de espera) |
| Enviar email de confirmación | Email de inscripción confirmada (ver [Emails](#emails)) |
| Enviar email de promoción | Email cuando se libera una plaza y alguien pasa de la lista de espera a confirmado |
| Enviar email de cancelación | Email cuando el usuario cancela su inscripción o sale de la lista de espera |
| Enviar recordatorio antes del evento | Recordatorio a las inscripciones confirmadas (desactivado por defecto) |
| Antelación del recordatorio (horas) | Horas antes del inicio en que sale el recordatorio (24 por defecto) |

Los valores guardados desde el panel se conservan en la base de datos del core, así que sobreviven a las actualizaciones. `config/settings.php` solo trae los valores por defecto de cada versión.

### Emails

| Email | Destinatario | Cuándo |
|-------|--------------|--------|
| Inscripción recibida | Usuario | Al inscribirse; el asunto y el texto dicen si queda confirmada, pendiente o en lista de espera (con su posición) |
| Inscripción confirmada | Usuario | Cuando se confirma desde el panel; también en las confirmaciones automáticas (al inscribirse o por promoción) si el email de inscripción o el de promoción está desactivado |
| Plaza disponible | Usuario | Cuando pasa de la lista de espera a confirmado |
| Inscripción cancelada | Usuario | Cuando cancela su inscripción o sale de la lista de espera |
| Recordatorio | Usuario | Una vez, las horas configuradas antes del inicio, si está confirmada y el recordatorio está activado (`event-registrations:send-reminders`, cada hora) |
| Nueva inscripción | Email de notificación del evento | Con cada inscripción, si el evento tiene ese email configurado (además, aviso en la campana a quien gestiona: ver abajo) |

No se envían emails de eventos ya terminados.

### Correos editables

Los siete correos a quien se inscribe se registran como correos editables del core (`registerEditableMails()`, core ≥ 3.111): la asociación cambia el asunto, la frase general del correo, una despedida y, salvo en los de rechazo y cancelación, añade hasta dos botones, desde **Sistema** → **Configuración** → **Contenido de los correos** (hace falta el permiso del core para editar el contenido de los correos). El saludo, las líneas con los datos del evento y el botón principal («Ver evento», o «Ver eventos» en el rechazo) no cambian. Sin personalizar, cada correo sale igual que antes. El contenido se lee al montar el correo en el worker de la cola.

| Clave | Correo | Frase que sustituye el texto de la asociación | Botones extra |
|-------|--------|----------------------------------------------|---------------|
| `event-registrations.registration_received` | Inscripción recibida (pendiente) | «Tu inscripción está pendiente de confirmación…» | Sí |
| `event-registrations.registration_confirmed` | Inscripción confirmada, al inscribirse o desde el panel (dos variantes en la vista previa) | Ninguna: el texto solo añade | Sí |
| `event-registrations.waiting_list` | Lista de espera | «Te notificaremos si se libera una plaza.» | Sí |
| `event-registrations.waiting_list_promoted` | Plaza disponible | «Tu inscripción ha sido confirmada automáticamente.» | Sí |
| `event-registrations.event_reminder` | Recordatorio | «Si al final no puedes venir, cancela tu inscripción…» | Sí |
| `event-registrations.registration_rejected` | Inscripción rechazada (solo texto) | Ninguna: el texto solo añade | No |
| `event-registrations.registration_cancelled` | Inscripción cancelada (solo texto) | «Si deseas volver a inscribirte…» | No |

Marcadores de todos: `name` (nombre de la cuenta), `site` (nombre del sitio), `event` (título), `date` (inicio en la zona de visualización, `dd/mm/aaaa HH:MM`), `location` (puede estar vacío) y `event_url` (enlace a la página del evento). «Lista de espera» añade `position`. La vista previa usa un evento de ejemplo dentro de una semana a las 18:00 en la zona de visualización. El aviso «Nueva inscripción» a la organización no es editable.

### Información para los inscritos

Cada evento tiene un texto «Información para los inscritos» (generaliza el antiguo «Mensaje de confirmación» y se guarda en la misma columna, `confirmation_message`, con los valores de antes). Usa las piezas comunes del core (core#1006):

- **Texto**: texto con enlaces `http`/`https`, hasta `ParticipantInformation::MAX_LENGTH` (1000) caracteres, con un salto de línea contando uno (`ParticipantInformationLength`). Se guarda tal cual lo escriben, sin los espacios de los extremos; un texto solo de blancos o caracteres invisibles se guarda vacío.
- **Quién lo edita**: quien gestiona la configuración del evento en el panel (`registrations.manage_config`) y, desde la página del evento, quien lo propuso (`proposed_by`), en cualquier momento, también publicado, sin revisión. Desde la web, solo mientras el evento tiene las inscripciones activadas. Cada cambio deja una línea `info` en el log, «Event participant information changed», con `actor_id` y `event_id`, nunca el texto; mientras se impersona no se escribe, porque el cambio se deshace.
- **Correos**: sale como bloque destacado (`ParticipantInformationMail`) antes del texto de la asociación en inscripción recibida, confirmada, lista de espera, plaza disponible y recordatorio. Se lee al montar el correo, no al encolarlo. No sale en el rechazo, la cancelación ni el aviso a la organización.
- **Página del evento**: `GET …/inscripcion/estado` envía las líneas (`participant_information`) solo a quien tiene una inscripción confirmada o en lista de espera, a quien propuso el evento y a quien tiene `registrations.manage_config`; a los demás, una lista vacía, nunca el texto. El botón las pinta con el componente público del core `ParticipantInformation.vue`.

### Avisos en la campana (core ≥ 3.58)

Cada email a una cuenta (todos menos «Nueva inscripción») deja además un aviso en la campana de la web, con un enlace a `/eventos/<slug>`. Las categorías `event-registrations.registrations` (obligatoria) y `event-registrations.reminders` declaran `site: true`, así que Ajustes de la cuenta muestra «En la web» junto a «Por correo». El aviso se vuelve a comprobar al entregarlo: si el evento ya no está publicado, no se guarda. El asunto es el evento (`event-registrations.event`): silenciarlo en Ajustes de la cuenta o en el pie de un correo calla también sus avisos, y al borrar el evento se olvidan los avisos y los silencios (`MailSubjectMuteServiceInterface::forgetSubject()`).

**A quien gestiona** (#114): cada inscripción nueva (`UserRegisteredToEvent`, listener `NotifyRegistrationManagers`) deja un aviso solo en la web (`NewRegistrationToManageNotification`, categoría opcional `event-registrations.management`, `mail: false`) a quien tiene a la vez `admin.access`, `events.update`, `registrations.view_any` y `registrations.update` (`PermissionHolderFinder::usersWhoCan()`), es decir, a quien puede abrir la pestaña **Inscripciones** del evento a la que enlaza. La categoría solo la ve en Ajustes de la cuenta quien cumple lo mismo, y se vuelve a comprobar al entregar el aviso (también que el evento siga existiendo). Las inscripciones de un evento sin leer se agrupan (`event-registrations.signups:<id>`, «Ana y 4 más se inscribieron en «…»»), con quien se inscribe como `actorId`: nunca se avisa de la propia inscripción. Tampoco de eventos ya terminados. El correo «Nueva inscripción» al email del evento no cambia.

### Qué nombre se enseña

El nombre de la cuenta (`users.name`), que suele ser el nombre y los apellidos reales, es solo para el equipo (#192). Fuera del panel, `RegistrantName` da el nombre público y, sin él, "Participante sin nombre público".

| Dónde | Con nombre público | Sin nombre público |
|---|---|---|
| Correo al "Email de notificación" del evento, que puede ser de cualquiera | El nombre público | "Participante sin nombre público" |
| Campana de quien gestiona inscripciones | El nombre público | El nombre de la cuenta |
| Pestaña **Inscripciones** del panel y su exportación | El nombre de la cuenta | El nombre de la cuenta |
| Saludo de los correos a la propia persona | El nombre de la cuenta | El nombre de la cuenta |

`AccountNameNeverShownTest` recorre todas las salidas y falla si vuelve a salir el nombre de la cuenta.

### Datos personales (core ≥ 3.117)

El módulo implementa el contrato de datos personales del core (core#1055) con dos fuentes:

| Fuente | De quién | Qué entrega | Al borrar |
|---|---|---|---|
| `event-registrations.registrations` | Cuentas (siempre hay cuenta: no hay invitados ni plazo que aplicar) | Evento, estado, posición, fechas, respuestas del formulario con sus preguntas, notas y notas del administrador | Vacía respuestas, preguntas, notas y notas del administrador. Estado, plaza y posición no cambian y el id de la cuenta se queda. Después, las inscripciones en eventos que no han empezado se cancelan (ver «Cuentas que se van») |
| `event-registrations.notification-addresses` | La dirección, sin distinguir mayúsculas ni espacios: una cuenta solo por su email verificado | En qué eventos es el «Email de notificación» | Vacía el campo |

- **Preguntas**: cada inscripción guarda en `form_questions` la etiqueta y el tipo de cada pregunta tal como se leían. Las anteriores a esa columna usan las preguntas actuales del evento, y una que ya no está sale como «Pregunta que ya no está en el formulario». Los nombres de los campos no salen nunca.
- **Lo borrado no vuelve**: guardar una inscripción o una configuración leída antes de un borrado solo escribe lo que esa operación cambia (`hasNewAnswers()`, `hasNewNotes()`, `hasNewAdminNotes()`, `hasNewNotificationEmail()`). El diálogo de edición del panel no admite notas sobre una cuenta anonimizada (`RegistrationEditor`, bajo el mismo bloqueo de fila que el borrado) y la pestaña **Configuración** solo guarda el email si quien la usa lo cambia.
- **Altas de una cuenta que se va**: inscribirse, reinscribirse o entrar en la lista de espera toma primero la fila de la cuenta, como el borrado (`RegistrationAccountInterface`), y se rechaza si está desactivada o anonimizada (`403`).
- **Cuentas que se van**: al desactivarse o anonimizarse una cuenta (`UserDeactivated`, `UserAnonymized`), `ReleaseSpotsOfGoneAccount` cancela en cola sus inscripciones confirmadas, pendientes y en espera de los eventos que no han empezado, y las plazas que tenía pasan a la lista de espera. Desactivar no borra nada de lo escrito. No se avisa a quien se va, solo a quien recibe la plaza. Quien recupera la cuenta tiene que volver a inscribirse. Los eventos empezados o terminados no cambian. Cada evento reparte en su propio trabajo (`HandOutFreedSpots`, tres intentos con espera), así que un fallo en uno no para a los demás. La inscripción cancelada lleva la marca `spot_to_hand_out` hasta que su plaza se ha repartido: repetirlo no cambia nada y un reintento da solo lo que falta. En un evento sin publicar la plaza se libera, pero nadie asciende ni recibe avisos: se reparte al publicarlo otra vez (`HandOutFreedSpotsOnPublication`), si aún no ha empezado. La lista de espera se salta además cualquier cuenta que ya no esté activa. Los bloqueos siguen el orden de «Operaciones a la vez».
- **Respuestas**: al inscribirse desde la web solo se guardan las que contestan a un campo del formulario del evento. En la copia, varios valores salen separados por comas y los booleanos como «Sí» y «No».
- **Eventos retirados**: si quien propuso un evento retira la propuesta, la copia dice «Evento sin publicar», sin su título ni su fecha.
- **Cola**: las notificaciones que llevan una inscripción, un nombre o una dirección implementan `ShouldBeEncrypted`.
- **Fuera del contrato**: «Información para los inscritos» y las preguntas del formulario son contenido del evento y no se borran con los datos de una persona. El nombre de alguien escrito en la inscripción de otra persona no se busca, y una dirección antigua de quien cambió de email no se encuentra en el «Email de notificación».

### Operaciones a la vez

Inscribirse, cancelar, ascender desde la lista de espera, confirmar, rechazar, mover y editar en el panel, y renumerar la lista bloquean la fila del evento (`EventRegistrationRepositoryInterface::lockEvents()`) antes de contar plazas o dar una posición. Quien llega segundo espera y cuenta lo que dejó el primero, así que no se dan más plazas que las del límite, ni más sitios en la lista de espera, ni dos veces la misma posición. **Editar** no mira las plazas a propósito, pero quien se inscriba a la vez cuenta esa plaza.

- **Orden**, igual en todos los caminos: primero la cuenta (una como mucho), después el evento y al final la inscripción.
- Ascender a alguien toma su cuenta, así que nunca se hace dentro de una transacción que ya tiene el evento: rechazar, mover o cancelar confirman primero lo suyo y después reparten la plaza.
- Una cuenta que se va cancela sus inscripciones sin tomar el evento: solo libera plazas, y `HandOutFreedSpots` las reparte después.

### Widget del dashboard

`RegistrationStatsWidget` muestra los totales de inscripciones confirmadas, en lista de espera y pendientes de todos los eventos. Lo ven los usuarios con el permiso `registrations.view_any`, y se puede ocultar u ordenar desde la configuración del dashboard (**Panel de control**).

### Política de privacidad

Lo que la política de privacidad del sitio dice de las inscripciones está en `src/Infrastructure/Legal/EventRegistrationsPolicyPieces.php` (contrato del core `docs/modules/privacy-policy-pieces.md`), solo en castellano y sin `lang/`. **Si cambia qué datos se guardan, cuánto tiempo o quién los ve, hay que repasar ese texto en el mismo cambio.** `tests/Feature/Legal/PrivacyPolicyPiecesTest.php` compara sus frases con lo que hace el código.

## Analítica de uso (core ≥ 3.105)

El módulo cuenta, para la analítica de uso del core, lo que la gente hace en la web y los pases desde la lista de espera. Lo que el equipo hace desde el panel (confirmar, rechazar, mover, editar) ya lo cuentan los eventos automáticos `panel.*` del core, así que aquí no se repite. Todos se declaran con `registerUsageEvents()` (`Infrastructure/Analytics/RegistrationUsage`) y se registran después de confirmar la operación. Solo llevan valores cerrados, tramos o sí/no: nunca el evento, la inscripción ni la persona.

| Evento | Cuándo | Propiedades |
|--------|--------|-------------|
| `event-registrations.registration.confirmed` | Inscripción desde la web que se confirma sola, o pase desde la lista de espera. No cuenta lo que confirma el equipo | `source` (`registration`, `waiting_list_promotion`), `members_only`, `requires_confirmation`, `requires_payment`, `capacity_bucket` (tramo del límite de participantes; se omite sin límite), `limited` |
| `event-registrations.registration.requested` | Inscripción desde la web que queda pendiente porque el evento exige confirmación | `members_only`, `requires_confirmation`, `requires_payment`, `capacity_bucket`, `limited` |
| `event-registrations.registration.waitlisted` | Inscripción desde la web que entra en la lista de espera. No cuenta lo que mueve el equipo | `capacity_bucket`, `limited` |
| `event-registrations.registration.promoted` | Pase de la lista de espera a confirmado | `trigger` (`cancellation`, `rejection`, `account_gone`, `staff_change`) |
| `event-registrations.registration.cancelled` | Cancelación de la persona desde la web | `previous_state` (estado de la inscripción) |

Un pase desde la lista de espera registra **dos** eventos, a propósito: `promoted` cuenta los pases y `confirmed` (con `source=waiting_list_promotion`) las confirmaciones. Quien promociona es quien provoca la plaza libre (la persona que cancela o el equipo), así que el origen que añade el core es `person` o `staff`. La excepción es una cuenta que se va: el pase lo hace la cola. `trigger` dice qué liberó la plaza: una cancelación, un rechazo, una cuenta que se va, o cualquier otro cambio del equipo.

## Estados de inscripción

| Estado | Etiqueta | Descripción |
|--------|----------|-------------|
| `pending` | Pendiente | Pendiente de confirmación |
| `confirmed` | Confirmado | Inscripción confirmada |
| `waiting_list` | Lista de espera | En lista de espera, con posición |
| `cancelled` | Cancelado | Cancelada por el usuario |
| `rejected` | Rechazado | Rechazada desde el panel |

## Frontend

`RegistrationButton` se inyecta en la ficha del evento (slot `event-detail-actions`) e incluye `RegistrationStatus` y `RegistrationForm`. Si la configuración del evento tiene campos personalizados (`custom_fields`), el botón pide esos datos antes de inscribir y los envía como `form_data`; el panel todavía no permite definirlos. El servidor exige los campos obligatorios y comprueba que la respuesta a una lista es una de sus opciones (`EventRegistrationConfig::answerProblems()`), también al entrar en la lista de espera. Si rechaza alguna, la página muestra el mensaje junto a su campo.

Con una inscripción activa (pendiente, confirmada o en lista de espera), el botón ofrece cancelarla mientras `can_cancel` es `true`, aunque las inscripciones ya estén cerradas; cuando ya no se puede cancelar, el botón sigue visible pero desactivado y dice por qué (el evento ya ha terminado, ya ha comenzado o ha pasado la fecha límite de cancelación, según `cancellation_closed_reason`), igual que en las partidas, y `RegistrationStatus` sigue indicando el estado de la inscripción.

`UserRegistrations` es la pestaña «Mis inscripciones» del perfil (slot `profile-sections`). Pide `GET /mis-inscripciones` al abrirse; si la sesión ha caducado, ofrece recargar la página para volver a iniciar sesión.

### Perfil público (core ≥ 3.79)

El módulo aporta al perfil público (`/miembros/<alias>`) las secciones **«Próximos eventos»** (`event-registrations.upcoming`) y **«Últimos eventos asistidos»** (`event-registrations.past`), las dos en la columna lateral, una tras otra y activadas por defecto, y el contador **«Eventos asistidos»** (`event-registrations.attended`). Cada una se muestra u oculta por separado desde «Editar perfil».

- **Próximos eventos**: hasta 5 eventos publicados en los que la persona tiene la inscripción confirmada y que aún no han terminado (uno en curso cuenta), por orden de inicio. Las fechas se muestran en la zona de visualización del sitio.
- **Últimos eventos asistidos**: los 5 eventos más recientes de los que cuenta «Eventos asistidos», del que terminó más tarde al que terminó antes (con la misma hora de fin, primero el creado más tarde), con título, enlace, fecha (con el año, sin la hora) y lugar. Una sola consulta (`ProfileEvents::lastAttended()`). Sin ninguno, no se dibuja.
- **Eventos asistidos**: eventos publicados ya terminados en los que la inscripción está confirmada. El módulo no registra la asistencia real, así que «confirmada en un evento que ya acabó» es lo más cercano que pueden decir sus datos; las inscripciones pendientes, en lista de espera, rechazadas o canceladas nunca cuentan. Sin ninguno, no se dibuja.
- **Quién lo ve**: el módulo no tiene una lista pública de inscritos. Una persona ve sus propias inscripciones en «Mis inscripciones», y la lista de inscritos de un evento solo se ve en la pestaña «Inscripciones» de la ficha del evento en el panel. Por eso el perfil lo enseña únicamente al **dueño** y a quien podría abrir esa pestaña: acceso al panel (`admin.access`), `events.view_any`, `events.update` y `registrations.view_any`; la administración pasa siempre. Para cualquier otra persona (invitados, otros miembros, personal sin alguno de esos permisos, y quien solo tiene `registrations.view`) las secciones no se dibujan y el contador no existe. Son permisos de rol, no de evento, así que la respuesta es una por persona y se calcula una sola vez por petición.
- **Una sola regla**: `Policies/RegistrationListAccess` guarda esos permisos (`TAB_PERMISSIONS`) y los usan la pestaña, el perfil y el aviso de la campana a quien gestiona inscripciones (`MANAGE_PERMISSIONS`, que añade `registrations.update`). Así el aviso nunca llega a quien después recibiría un 403 al abrir la pestaña.

### Actividad para logros (core ≥ 3.86)

La fuente `event-registrations.event` cuenta, para quien la consuma (el módulo de logros), los eventos asistidos: cada evento publicado que ha terminado, con cada inscripción confirmada de una cuenta como hecho `attendee` en el momento en que termina el evento. El módulo no registra entradas, así que «confirmado en un evento terminado» es lo más cercano a «asistió», y es lo mismo que cuenta la estadística `event-registrations.attended` del perfil.

Se publica una vez cuando el evento termina (`event-registrations:announce-ended-events`, cada 15 minutos, con o sin encuesta) y de nuevo cuando cambia algo de un evento ya terminado: una inscripción confirmada, cancelada o eliminada, el evento despublicado, borrado o con el fin movido, o una cuenta eliminada. Solo cuentan eventos publicados e inscripciones confirmadas; la primera ejecución tras actualizar también publica los eventos que terminaron antes. Cada evento publicado se anota con el fin que se publicó (`event_registrations_activity_ends`), así que uno cuyo fin se mueve vuelve a publicarse cuando termina de verdad.

**Privacidad.** La fuente da la asistencia a los logros aunque el contador «eventos asistidos» del perfil esté oculto para los demás: son dos cosas distintas. El módulo de logros solo enseña a los demás totales («12 eventos»), nunca un evento concreto, y cada persona puede ocultar sus logros. Si la publicación falla después de anotar el evento, no se reintenta: solo un recálculo del consumidor lo recupera.

### Verificación de email

Con *Requerir verificación de email* activo en el core, el servidor rechaza las rutas que requieren sesión a las cuentas que deben verificar su email (en una petición JSON, un 403 con `error: "email_verification_required"` y la cabecera `X-Email-Verification-Required: 1`; en una visita normal, una redirección a la página de verificación). Las cuentas que no deben verificar (verificadas, creadas antes de que se empezara a exigir o con el ajuste apagado) y los visitantes sin sesión no notan ningún cambio.

Los componentes leen ese estado con `useVerificationGate()` del core (`auth.user.mustVerifyEmail`) para no ofrecer lo que el servidor va a rechazar:

- `RegistrationButton` no pide la inscripción del usuario y muestra el botón desactivado con el motivo visible, asociado al botón por `aria-describedby`, y el enlace «Ver cómo →» a la página de verificación. El motivo depende de lo que haría el botón: inscribirse (o entrar en la lista de espera) o cancelar la inscripción. Si el botón ya estaba desactivado por otro motivo (inscripciones cerradas, evento completo, solo socios), no añade el de la verificación. El estado público del evento (`/estado`) se sigue pidiendo, porque no requiere sesión.
- Si el servidor rechaza una inscripción o una cancelación por la verificación aunque la página no lo sabía (por ejemplo, porque el estado cambió en otra pestaña), el botón lleva a la página de verificación en vez de mostrar un error. Si es la lectura de la inscripción la que se rechaza, el botón queda desactivado con el motivo.
- `UserRegistrations` no pide `/mis-inscripciones` y muestra «Para ver tus inscripciones, verifica tu email.» con el enlace a la página de verificación; lo mismo si el servidor responde con el 403 de verificación.

### Rutas

Son rutas web (sesión y CSRF) que responden JSON; el módulo no registra rutas `/api`. Sin sesión, las que la requieren responden 401 a las peticiones JSON; una visita normal del navegador va a la página de inicio de sesión. A una cuenta que debe verificar su email le responden como se explica en [Verificación de email](#verificación-de-email).

| Método | Ruta | Descripción |
|--------|------|-------------|
| `GET` | `/eventos/{eventId}/inscripcion/estado` | Estado público de las inscripciones del evento; `is_open` indica si se admiten inscripciones ahora y `can_cancel` si se admiten cancelaciones ahora (las dos pasan a `false` al empezar el evento); `cancellation_closed_reason` dice por qué ya no se puede cancelar (`event_ended` una vez pasada la fecha de fin; antes, `event_started`, que también cubre un inicio desconocido y gana si además pasó la fecha límite; o `deadline_passed`) y es `null` mientras se puede; `meets_members_only` indica si el visitante actual cumple el requisito de solo socios (siempre `true` si el evento está abierto a todos, `false` sin sesión en un evento solo para socios); `participant_information` lleva las líneas de la información para los inscritos para quien puede verlas (lista vacía para los demás) y `participant_information_editor` (`{text, max_length}`) solo va a quien propuso el evento (`null` para los demás); por eso responde con `Cache-Control: no-store, private` |
| `GET` | `/eventos/{eventId}/inscripcion` | Inscripción del usuario (requiere sesión) |
| `POST` | `/eventos/{eventId}/inscripcion` | Inscribirse (requiere sesión; `notes`, `form_data`) |
| `DELETE` | `/eventos/{eventId}/inscripcion` | Cancelar la inscripción (requiere sesión) |
| `PUT` | `/eventos/{eventId}/inscripcion/informacion` | Cambiar la información para los inscritos (requiere sesión; `participant_information`); solo quien propuso el evento, con las inscripciones activadas: 403 a los demás (a quien lo propuso, con un mensaje propio si el evento no tiene las inscripciones activadas), 422 sin el campo (vacío para quitarla) o si pasa de 1000 caracteres; escribe solo esa columna; 10 por minuto y 60 por hora por cuenta |
| `GET` | `/mis-inscripciones` | Inscripciones del usuario, de la más reciente a la más antigua (requiere sesión) |
| `GET` | `/eventos/{eventId}/encuestas` | Enlaces a las encuestas del evento para el usuario (requiere sesión): `{manageUrl, surveys: [{title, url, action}]}` o `null`; ver [Encuestas](#encuestas) |

Las rutas `/eventos/{eventId}/inscripcion…` responden 404 con «Evento no encontrado» si el evento no existe o no está publicado, también a quien ya tenía una inscripción en él (las que exigen sesión responden antes 401 a un visitante sin sesión). Las acciones del panel no tienen esa restricción.

Las inscripciones que recibe el usuario nunca incluyen las notas internas del panel (`admin_notes`). Cada elemento de `/mis-inscripciones` lleva además `event` con `id`, `title`, `slug`, `start_date`, `end_date`, `location` y `url` (la ficha del evento), o `null` si el evento no está publicado.

`POST` responde 201 si crea la inscripción, 403 si el evento es solo para socios y el usuario no lo es, y 422 si las inscripciones están cerradas (con «El evento ya ha comenzado» cuando la causa es el inicio del evento), el evento está completo, el usuario ya está inscrito o falta una respuesta obligatoria o no es una de las ofrecidas (con `errors`, una entrada `form_data.<campo>` por respuesta).

`DELETE` responde 200 si cancela la inscripción (también la plaza en lista de espera), 404 si el usuario no está inscrito y 422 si ha pasado la fecha límite de cancelación o el evento ya ha comenzado.

```javascript
const response = await fetch(`/eventos/${eventId}/inscripcion`, {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken,
    },
    body: JSON.stringify({ notes: 'Comentarios opcionales' }),
});
```

## Encuestas

Con el módulo de encuestas instalado, los eventos publicados se pueden encuestar (tipo de sujeto `event`), tengan o no inscripción. El módulo habla con él solo a través del contrato del core (`SurveySubjectSourceInterface`); sin él no pasa nada.

- **Quién responde:** quien participó en el evento, como lo une el core (`EventParticipantsInterface`): las inscripciones confirmadas (aunque luego se desactive la inscripción) y lo que digan otros módulos, como los jugadores y directores de sus mesas, también invitados con el correo confirmado. Cada persona una vez y solo cuentas activas. Los pendientes, la lista de espera, los cancelados y los rechazados quedan fuera. Si algún módulo no responde, la encuesta no se abre y se vuelve a intentar: nunca sale a una parte de la gente.
- **Quién las gestiona:** quien tenga `registrations.manage_surveys` (y los administradores). Ver lo que opinan los asistentes no es editar el evento, así que el permiso es propio y no se da a ningún rol por defecto. Esas personas figuran como organizadoras de la encuesta: la ven en su lista y, si el tipo «Evento» está configurado para preguntar al terminar, reciben el aviso.
- **Fin del evento:** los eventos no tienen un momento de fin propio, así que `event-registrations:announce-ended-events` (cada 15 minutos) anuncia una sola vez cada evento cuya fecha de fin ya pasó y que tiene participantes. Solo mira los que terminaron en los últimos 7 días: uno más antiguo, o sin participantes, cuenta como terminado sin encuesta automática, y se le puede preparar una a mano. Si los participantes no se pueden leer, el evento espera a la siguiente pasada. Compara instantes, así que el cambio de hora no adelanta ningún fin. La migración que lo introduce marca como ya anunciados los eventos terminados antes de instalarla, para que el historial no genere encuestas.
- **Cancelación:** borrar un evento antes de su fin avisa al módulo de encuestas, que descarta las encuestas que aún no se habían abierto.
- **Ficha del evento:** debajo del botón de inscripción, quien gestiona las encuestas ve «Encuestas del evento» y cada participante los enlaces para responder o ver los resultados de las suyas.
- **Encuesta al terminar:** el formulario del evento en el panel lleva el campo «Encuesta al terminar» del core, para elegir la plantilla del tipo (por defecto), otra plantilla, una encuesta propia o ninguna. Sin el módulo de encuestas no aparece. Elige quien gestiona las encuestas del evento o quien tiene `surveys.manage`.

## Eventos de dominio

| Evento | Cuándo se dispara |
|--------|-------------------|
| `UserRegisteredToEvent` | Un usuario se inscribe (también al entrar en la lista de espera) |
| `UserUnregisteredFromEvent` | Un usuario cancela su inscripción |
| `RegistrationConfirmed` | Una inscripción queda confirmada (al inscribirse, desde el panel o por promoción) |
| `WaitingListPromoted` | Alguien pasa de la lista de espera a confirmado |
| `RegistrationRejected` | Declarado, pero no se dispara todavía |

## Permisos

Los administradores tienen todos los permisos. Ninguno se propone a `editor`, que es el rol de contenido: se dan a los roles de función que cree la asociación.

| Permiso | Descripción | Rol por defecto |
|---------|-------------|-----------------|
| `registrations.view_any` | Ver el listado de inscripciones y el widget | ninguno |
| `registrations.view` | Ver el detalle de una inscripción | ninguno |
| `registrations.create` | Crear inscripciones | ninguno |
| `registrations.update` | Editar inscripciones | ninguno |
| `registrations.delete` | Eliminar inscripciones | ninguno |
| `registrations.manage_config` | Gestionar la configuración de inscripciones | ninguno |
| `registrations.export` | Exportar las inscripciones de un evento a CSV | ninguno |
| `registrations.manage_surveys` | Gestionar las encuestas de los eventos en la web (prepararlas, enviarlas y ver sus resultados) | ninguno |

## Arquitectura

```
src/modules/event-registrations/
├── config/
│   ├── module.php          # Datos del módulo
│   └── settings.php        # Valores por defecto de los ajustes del panel
├── database/migrations/    # Inscripciones y configuración por evento
├── lang/                   # Traducciones (es, en)
├── resources/
│   ├── css/                # Estilos del módulo
│   ├── js/components/      # Componentes Vue
│   ├── js/locales/         # Textos de la ficha del evento y de Ajustes de la cuenta (es, en)
│   ├── js/types/           # Tipos TypeScript
│   └── views/filament/     # Vistas Blade del panel
├── routes/web.php          # Rutas JSON
├── src/
│   ├── Application/        # DTOs e interfaces de servicios
│   ├── Domain/             # Entidades, enums, eventos, excepciones, repositorios, reloj (Clock)
│   ├── Filament/           # Relation managers, páginas y widget del dashboard
│   ├── Http/               # Controlador y form requests
│   ├── Infrastructure/     # Persistencia Eloquent, servicios, perfil público (Profiles/) y datos personales (PersonalData/)
│   ├── Listeners/          # Emails y promoción de la lista de espera
│   ├── Notifications/      # Emails
│   └── Policies/           # Autorización
├── tests/
│   ├── Feature/
│   ├── Integration/
│   ├── Support/            # Utilidades compartidas (FixedClock)
│   ├── Unit/
│   └── bootstrap.php       # Carga el namespace de los tests
├── module.json             # Manifiesto del módulo
└── phpunit.xml             # Configuración de tests
```

## Tests

Desde `src/` (o dentro del contenedor `guildforge_app`):

```bash
vendor/bin/phpunit -c modules/event-registrations/phpunit.xml
vendor/bin/phpunit -c modules/event-registrations/phpunit.xml --testsuite=Unit
```

`php artisan test` no ejecuta los tests de los módulos.

Los servicios leen la hora de `Domain\Services\Clock` (`SystemClock` en producción, que sigue a `travelTo()`), nunca de `new DateTimeImmutable`. Los tests que sitúan el inicio o los plazos a minutos de ahora fijan el reloj en una hora neutra y crean sus eventos con fechas relativas a esa hora: la fecha por defecto de la factoría sigue al reloj real, que `travelTo()` no mueve. Las dos noches de cambio de hora se prueban en `RegistrationAcrossDaylightSavingTest` con `Tests\Support\FixedClock`, porque el reloj de pruebas de Carbon no puede representar la primera pasada de la hora que se repite en octubre.

Las fechas se guardan como hora peninsular sin desplazamiento, así que una fecha guardada dentro de la hora repetida de octubre (de 02:00 a 02:59) se lee como su segunda pasada (CET). Desaparecerá cuando el core guarde los instantes en UTC (DavidMRGaona/GuildForge#107).

## Publicar una versión

1. Sube `version` en `module.json`.
2. Crea y empuja la etiqueta `vX.Y.Z` (debe coincidir con `version`).
3. El workflow `release.yml` ejecuta los tests contra el core (`main`, o la variable `GUILDFORGE_HOST_REF`), compila los assets y publica `event-registrations-X.Y.Z.zip` con su `.sha256` en la release.

## Licencia

Este módulo es parte de GuildForge y está bajo la misma licencia del proyecto principal.
