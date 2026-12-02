# Contrato Offline-First — EduvexDocente API v1

Contrato **único y vigente** para los clientes offline (Android/Flutter/Kotlin). Este documento
reemplaza a los antiguos `API_ROADMAP.md`, `kotlin-client.md`, `testing.md`, `authentication.md`,
`configuration.md`, `gradebook.md`, `attendance.md` y `synchronization.md` (eliminados: planificación
interna o desactualizados). El backend es Laravel 13 + PostgreSQL; la API es REST `/api/v1` con
tokens **Sanctum Bearer**.

Regla de oro del cliente: **la DB local es la única fuente de verdad para la UI**; el remoto solo la
alimenta (initial sync, pull) o recibe intención del docente (push). La UI nunca llama a la red.

---

## 1. Base URL y convenciones transversales

```
https://eduvexdocente.test/api/v1        (Herd, desarrollo local)
```

### Envelope (obligatorio en TODOS los endpoints)

Éxito:

```json
{ "success": true, "data": { }, "meta": { "api_version": "v1" } }
```

Error:

```json
{ "success": false, "message": "Mensaje legible en español.",
  "errors": { "campo": ["detalle de validación"] }, "meta": { "api_version": "v1" } }
```

Reglas: leer SIEMPRE `success` antes que el HTTP status; `meta.api_version` fija el contrato;
mensajes ya localizados. Ante `data: null` + `meta.not_modified: true` → no hubo cambios.

### Catálogo de errores

| HTTP | Cuándo |
|---|---|
| 400 | error genérico no cubierto abajo |
| 401 | token ausente/inválido/expirado o credenciales incorrectas |
| 403 | sin perfil docente, sin ability (`meta.code = "insufficient_abilities"`), o `password_change_required` |
| 404 | recurso inexistente O fuera del alcance del docente (anti-IDOR, no se distingue) |
| 422 | validación o regla de negocio (p.ej. período de calificación cerrado) |
| 429 | rate limit excedido (login 5/min; push 60/min) + header `Retry-After` |

5xx nunca son regla de negocio; ante 5xx/red el outbox reintenta con backoff (toda escritura es idempotente).

### Cabeceras

| Cabecera | Dirección | Uso |
|---|---|---|
| `Authorization: Bearer` | request | en todo endpoint salvo login |
| `ETag` | responder `GET /configuration` | hash de versión; reenviar como `?version=` |
| `Retry-After` | responder 429 | segundos a esperar |
| `Accept-Encoding: gzip` | request | obligatorio en móvil |

### Identificadores y fechas

- Todos los IDs son `bigint` del servidor. El cliente **nunca** genera IDs de entidad; sus
  referencias propias son UUID v4 (`operation_id`, `device_id`, y los `client_uid` de registros que
  crea offline).
- Fechas/horas en ISO-8601 UTC (`2026-08-22T14:30:05Z`). Fechas escolares sin hora: `YYYY-MM-DD`.
  Horarios: `HH:mm` (zona de la institución, `configuration.institution.timezone`).

---

## 2. Autenticación

| Método | Ruta | Body | Respuesta |
|---|---|---|---|
| POST | `/auth/login` | `{login, password}` | 200 `{access_token, token_type, expires_at, user}` |
| GET | `/auth/me` | — | 200 UserResource (mismo shape `user` del login) |
| POST | `/auth/logout` | — | 200 `{message}` · 401 si el token ya murió (idempotente) |

- `login` acepta **email** (case-insensitive) o **DNI** (se eliminan espacios). Usuarios inactivos
  reciben el mismo 401 genérico.
- Token con TTL `config('api.token.ttl_minutes')` (default 1440 min) y **abilities por módulo**
  según permisos Spatie (nada de `['*']`).

### Abilities y enforcement

| Ability | Endpoints |
|---|---|
| `configuration.read` | `GET /configuration`, `GET /settings/bootstrap` |
| `students.read` | `GET /students` (se otorga con permisos de CUALQUIER módulo) |
| `sync.pull` / `sync.push` | `GET /sync/pull`, `POST /sync/push` (cross-module) |
| `schedule.read` | `GET /teachermanagement/schedules` |
| `attendance.read` | `GET /teachermanagement/attendances*`, `.../register`, `.../summary` |
| `attendance.write` | `PUT /teachermanagement/attendances/register` |
| `grades.read` | `GET /academic/gradebook`, `GET /academic/gradebook/download` |
| `grades.write` | `/grades/*` (bloques, actividades, notas, exámenes, recuperaciones) |

Sin la ability: **403** con `meta.code = "insufficient_abilities"` y `meta.required_abilities[]`.

Notas: guardar `access_token` en almacenamiento seguro; programar re-login proactivo con
`expires_at`; el outbox NO se pierde entre sesiones. Si `must_change_password = true` el login se
bloquea con 403 `password_change_required` (dirigir al flujo web). Guiar la UI por
`configuration.modules.*`, no por roles crudos. Re-login no borra outbox ni DB local.

---

## 3. Initial sync (una vez por instalación/login)

Secuencia exacta, en este orden (idempotente: repetirla solo hace upserts locales):

```
1. POST /auth/login                      → access_token + user
2. GET  /configuration?version=…         → contexto + catálogos + calendario + reglas (ETag)
3. GET  /teachermanagement/schedules     → horario docente
4. GET  /students                        → estudiantes de los grados asignados (cursor-paginado)
5. GET  /academic/gradebook/download     → bloques+actividades+notas+exámenes+supletorios propios
6. GET  /teachermanagement/attendances   → asistencias/observaciones propias ya registradas
→ READY OFFLINE
```

Guardar `configuration_version` (ETag). Tamaño estimado con datos de un curso real: < 5 MB.

---

## 4. Configuración y dataset inicial

### GET /configuration

```
GET /api/v1/configuration?version=<hash-previo>
```

Si `version` coincide con el hash actual → `{success:true, data:null, meta:{not_modified:true,
configuration_version:"…"}}` (ahoja todo el payload). Si no → payload completo. Campos clave:

| Campo | Semántica para el cliente |
|---|---|
| `configuration_version` | hash para `?version=` en cada arranque con red |
| `institution.timezone` | zona para leer horarios |
| `academic_period` | año lectivo activo y sus períodos; cada período con `grading_open_date`/`grading_close_date` e `is_supletorio` |
| `academic_structure` | shifts → niveles → grados (catálogos; para docentes limitados a SUS asignaciones) |
| `subjects` | catálogo de asignaturas |
| `teaching_assignments` | pares únicos `(subject_id, grade_id)` = los libros de calificaciones que puede abrir |
| `teacher` | `is_teacher` + perfil |
| `grading.scheme` | `formative/summative/exam/project_percentage` (reglas §5.4) + `supports_recovery` |
| `attendance.statuses` | códigos P/A/I/J/N/AI/AA con categoría (present/late/unjustified/justified/novedad/abandonment) |
| `attendance.novedad_types` | catálogo de novedades |
| `schedule.days_of_week`, `schedule.schedule_types` | catálogos de días y tipos |
| `calendar.days` | año escolar completo (~200 filas): fechas hábiles/feriados y su `trimester_id` |
| `permissions`, `modules` | permisos filtrados por módulo; `modules.*` habilita secciones de UI |
| `client.features` | banderas controladas por el servidor (puede estar vacío; tolerar) |

Reglas de actualización local:

1. Cada arranque con red: `GET /configuration?version=` y aplicar diff.
2. Si cambió `academic_period.id` (nuevo año): datasets transaccionales del año anterior pasan a
   read-only y se re-ejecuta el initial sync (§3).
3. `grades`, `subjects`, `class_schedules` son las FK que todo lo demás referencia; nunca regenerarlas.

### GET /students

```
GET /api/v1/students?grade_id=5&cursor=
```

DTO mínimo (sin email/dni/roles): `{id, student_code, name, lastname, full_name, grade_id,
enrollment_status, profile_photo_url}`. Paginación por cursor en `meta.next_cursor` + `meta.has_more`
(página default 200, orden estable por id). `grade_id` fuera de las asignaciones del docente → 404.

### GET /teachermanagement/schedules

`?day=` · `?schedule_type=OFFICIAL|EVALUATION|TEST|MAKEUP` · `?year_id=`. Devuelve `schedules[]`
con `id` (referencia obligatoria para asistencia y gradebook), `day`, `start_time/end_time`,
`classroom`, `schedule_type`, `is_active`, y `subject`/`grade`/`trimester_id` embebidos.

### GET /settings/bootstrap (compatibilidad)

Mega-paquete heredado. **No usar en desarrollos nuevos**; su contenido ya vive en
`/configuration` + `/students` + `/schedules`.

---

## 5. Gradebook (libro de calificaciones)

Modelo conceptual real:

```
Curso(grade) + Asignatura(subject) + Trimestre(academic_period)
   └── AssessmentBlock  (bloque, propiedad del docente)
         └── Activity   (max_score, fecha)
               └── ActivityGrade (nota por estudiante, UNIQUE(activity,student))
   └── StudentExam / StudentProject     (sumativa)
   └── SupplementaryExam                (supletorio fin-de-año, sin trimestre)
   └── ActivityRecovery / ExamRecovery  (recuperaciones; aplicar sobrescribe la nota)
```

Escala 0–10 (`min:0,max:10`). Escritura solo dentro de la ventana `grading_open_date..grading_close_date`
→ 422 "El período de calificación está cerrado.".

### Lectura

| Endpoint | Uso |
|---|---|
| `GET /academic/gradebook?subject_id&grade_id&trimester_id` | vista completa online (payload grande) con bloques+actividades+notas, exámenes, proyectos, recuperaciones, supletorios y `summary[]` calculado por el servidor |
| `GET /academic/gradebook/download` | descarga todo lo del docente del año (con `activities.grades`) para poblar la DB local; filtros `subject_id/grade_id/trimester_id` opcionales |

Respuestas 404 si la asignación no es del docente o el período es supletorio.

### Reglas de cálculo (para previsualización local; el servidor SIEMPRE gana)

```kotlin
// Promedio de bloque: actividad sin nota cuenta como 0; floor a 2 decimales
fun blockAverage(grades: List<Double?>): Double? =
    if (grades.isEmpty()) null
    else floor(grades.sumOf { it ?: 0.0 } / grades.size * 100) / 100

// Formativo = promedio de los bloques NO nulos (bloques vacíos se excluyen); floor a 2 dec.
// Total = round(formativa*pf% + exam*pe% + proyecto*pp%, 2); faltantes cuentan 0 si hay algún dato.
// status: total >= 7 aprobado; >= 5 supletorio; else reprobado.
```

### Escritura REST (misma regla de negocio que el push)

Todas: perfil docente obligatorio (403), propiedad del bloque/actividad → 404 si no es propio,
ventana de calificación (solo donde aplica) → 422, estudiantes matriculados en el grado → 422.

| Método | Ruta | Body | Efecto | Idempotencia |
|---|---|---|---|---|
| POST | `/grades/blocks` | `{name, subject_id, grade_id, trimester_id[, year_id, description, internal_percentage, order, is_active]}` | crea bloque (201) | no |
| POST | `/grades/activities` | `{assessment_block_id, name, max_score[, date, description, status]}` | crea actividad (201) | no |
| PUT | `/grades/activities/{id}` | ídem creación | actualiza actividad | sí |
| PUT | `/grades/activities/{id}/grades` | `{grades:[{student_id, grade}]}` (`grade` nullable) | upsert batch notas | sí (UNIQUE) |
| PUT | `/grades/exams` | `{subject_id, grade_id, trimester_id[, year_id], grades}` | upsert exámenes | sí |
| PUT | `/grades/projects` | ídem | upsert proyectos | sí |
| PUT | `/grades/supplementary` | `{subject_id, grade_id[, year_id], grades}` | upsert supletorio; `grade:null` ELIMINA el registro | sí |
| POST | `/grades/activities/{id}/recoveries` | `{student_id, recovery_grade[, update_method]}` | crea intento (requiere nota previa; clamp 0..max_score) | intento secuencial |
| POST | `/grades/recoveries/{id}/apply` | — | aplica: marca aplicada + sobrescribe nota final | semántica guardada (`is_applied`) |

### Offline (push) — gradebook

Lo permitido offline (todo definido en §7):

- **Notas:** `activity_grade` (upsert_batch), `summative_grades` (upsert_batch, `type: exam|project`),
  `supplementary_grades` (upsert_batch). Shap de payload idéntico al REST; idempotentes por clave
  natural.
- **Estructura — create (NUEVO):** `assessment_block` / `activity` con `action: create`.
  - Idempotente por `client_uid` (UUID opcional; **si no llega el servidor lo auto-genera** y lo
    devuelve). Dedupe con filas borradas: reenviar el mismo `client_uid` responde `accepted` sin
    duplicar.
  - Echo: `{ "id": <server_id>, "client_uid": "…" [, "assessment_block_id": <id> ] }` → el cliente
    **aplica el echo a la DB local** (asigna `id` de servidor y borra el `client_uid` pendiente).
  - La actividad referencia a su bloque por `assessment_block_id`. El bloque **debe existir ya en el
    servidor**: flujo = crear bloque → aplicar echo → encolar la creación de la actividad (no se
    puede encadenar dentro de un mismo batch; son round-trips secuenciales).
  - Reglas de validación del create: mismas del REST (`subject_id/grade_id/trimester_id + name`
    para bloque; `assessment_block_id + name + max_score` para actividad) + `client_uid` opcional.
  - Bloque fuera de la asignación del docente o actividad sobre bloque de otro docente → `rejected`.
- **Estructura — delete:** `assessment_block` / `activity` con `action: delete` por `id` de servidor.
  Replay de un delete ya consumido → `accepted` con `echo.noop: true`. La cascada
  (bloque → actividades → notas) se publica vía tombstones del pull (§8).
- **Edición NO permitida offline**: `action: update` en `assessment_block`/`activity` sigue `rejected`.
- **Recuperaciones:** `activity_recovery` / `exam_recovery` con `register | apply | delete`
  (idempotentes por `client_uid`; apply/delete no-op si no existe). Ver §7.

---

## 6. Asistencia

> **Alcance:** aquí solo se documenta la asistencia del **docente por horario** (`class_schedules`
> de su asignación, endpoints `/teachermanagement/attendances`). La asistencia del **tutor por
> grado** (libro de asistencia del curso/tutoría) es OTRO contrato, en otro módulo, y **no forma
> parte de este documento ni del sync**; no asumir que estas reglas le aplican.

### Semántica crítica

- `P` (presente) es **implícito**: NO existe fila. Solo se registran filas para el resto de estados
  y para `N` (presente con novedad).
- La **novedad es ortogonal al estado**: enviar `P` + novedad se persiste como `N`; cualquier otro
  estado conserva su semántica y lleva la novedad como dato adicional.
- En resúmenes, la novedad cuenta **SOLO** para `N`: un ausente (`I/J/AI/AA`) con novedad se cuenta
  como falta y no infla `novedad_count`.
- **Regla de oro:** el registro de un día es un **snapshot completo** del estado FINAL de todos los
  estudiantes del curso (enviar `P` borra la fila previa). Esto hace el reintento offline seguro y
  elimina tombstones de asistencia.

| Código | Significado | Fila |
|---|---|---|
| `P` | Presente | **SIN fila** |
| `A` | Atraso | fila (`arrival_time` opcional) |
| `I` | Falta injustificada | fila |
| `J` | Falta justificada | fila |
| `N` | Presente con novedad | fila |
| `AI` / `AA` | Abandono institucional / de aula | fila |

### Endpoints

| Método | Ruta | Uso |
|---|---|---|
| GET | `/teachermanagement/attendances` | descarga (filtros `year_id/schedule_id/date`; `limit`+`offset` para páginar `observations` y `attendances` por separado) |
| GET | `/teachermanagement/attendances/register?schedule_id=&date=` | detalle del día (schedule + students con estado actual + `summary`) |
| PUT | `/teachermanagement/attendances/register` | registro snapshot del día (body abajo) |
| GET | `/teachermanagement/attendances/summary` | resumen por `trimester_id` o rango `date_from/date_to` |

Body del PUT:

```json
{ "schedule_id": 12, "date": "2026-08-21", "classtopic": "…", "observation": null,
  "novedad": null, "novedad_type": null,
  "statuses": { "31": "P", "32": "A", "33": "I" },
  "observations": { "32": "Llegó 25 min tarde" },
  "novedades": { "34": "Uso indebido de celular" },
  "novedad_types": { "34": "Uso indebido de celular" },
  "client_uuids": { "32": "0192f0ab-…" } }
```

`statuses` requiere a TODOS los estudiantes matriculados del curso (422 si falta). Comportamiento:
upsert `class_observations` del día (`classtopic` requerido) + por estudiante soft-delete (`P` sin
novedad), upsert fila (`N` u otro estado). `client_uuids` da trazabilidad por registro (maps
student_id → uuid).

**Offline:** una operación `attendance_day` → `replace_day` con el MISMO body que el PUT (§7).

---

## 7. Push — POST /sync/push

### Request

```
POST /api/v1/sync/push
Authorization: Bearer <token>
```

```json
{
  "device_id": "b3f1c9e2-77d4-4a2e-9b01-5f0c8a91e2f3",
  "operations": [
    {
      "operation_id": "0192f0ab-8c1d-7e2a-b3f4-05f0c8a91e2f",
      "entity": "assessment_block",
      "action": "create",
      "client_updated_at": "2026-08-21T08:15:00Z",
      "payload": { "client_uid": "0192f0ab-…", "subject_id": 8, "grade_id": 5,
                   "trimester_id": 11, "name": "Unidad 1" }
    },
    {
      "operation_id": "0192f0ac-…",
      "entity": "activity",
      "action": "create",
      "payload": { "client_uid": "0192f0ac-…", "assessment_block_id": 88,
                   "name": "Quiz 1", "max_score": 10 }
    },
    {
      "operation_id": "0192f0ad-…",
      "entity": "attendance_day",
      "action": "replace_day",
      "payload": { "schedule_id": 12, "date": "2026-08-21", "classtopic": "…",
                   "statuses": { "31": "P", "32": "A" } }
    }
  ]
}
```

Cada `payload` usa el **shape EXACTO del endpoint REST equivalente** (§5/§6) + `base_updated_at`
opcional (para detección de conflictos, §9). Límite: máx **200 operaciones** por request (422; el
cliente trocea).

### Entidades y acciones soportadas

| entity | action | payload ≙ | Idempotencia |
|---|---|---|---|
| `attendance_day` | `replace_day` | PUT `/teachermanagement/attendances/register` | snapshot completo del día |
| `activity_grade` | `upsert_batch` | PUT `/grades/activities/{id}/grades` | UNIQUE(activity,student) |
| `summative_grades` | `upsert_batch` | PUT `/grades/exams` · `/grades/projects` (`type`) | UNIQUE natural |
| `supplementary_grades` | `upsert_batch` | PUT `/grades/supplementary` | UNIQUE natural |
| `activity_recovery` | `register` / `apply` / `delete` | POST recuperaciones · POST apply · DELETE | por `client_uid`; no-op si no existe |
| `exam_recovery` | `register` / `apply` / `delete` | ídem | ídem |
| `assessment_block` | **`create`** / `delete` | POST `/grades/blocks` · DELETE `/grades/blocks/{id}` | create por `client_uid` (auto-UID); delete no-op replay |
| `activity` | **`create`** / `delete` | POST `/grades/activities` · DELETE `/grades/activities/{id}` | ídem |

Cualquier otra combinación entidad/acción (p.ej. `activity/update`) → `rejected`.

### Echos por entidad (aplicar al outbox local antes de borrar la fila)

| entity/action | echo |
|---|---|
| `attendance_day` | `{schedule_id, date, summary: {total, absent, …}}` |
| `activity_grade` / `summative_grades` / `supplementary_grades` | `{updated: N}` |
| `activity_recovery` / `exam_recovery` register | `{id, client_uid, activity_id|subject_id, student_id, attempt_number, final_grade, is_applied}` |
| `activity_recovery` / `exam_recovery` apply | `{id, client_uid, is_applied, applied_at}` (no-op ⇔ `{id:null, client_uid, noop:true}`) |
| `activity_recovery` / `exam_recovery` delete | `{id, client_uid, deleted:true[, noop:true]}` |
| `assessment_block` / `activity` delete | `{id, deleted:true[, noop:true]}` (replay ya consumido → `noop:true`) |
| `assessment_block` / `activity` **create** | `{id, client_uid[, assessment_block_id]}` (replay ya creado → mismo `id`, sin duplicar) |

### Response 200 (siempre 200 salvo 401/429/5xx)

```json
{
  "success": true,
  "data": {
    "results": [
      { "operation_id": "…", "entity": "assessment_block", "action": "create", "status": "accepted",
        "echo": { "id": 88, "client_uid": "0192f0ab-…" } },
      { "operation_id": "…", "entity": "activity_grade", "action": "upsert_batch", "status": "accepted",
        "echo": { "updated": 2 } },
      { "operation_id": "…", "entity": "activity_grade", "action": "upsert_batch", "status": "conflict",
        "server_record": { "student_id": 31, "grade": 9.0, "updated_at": "…" },
        "resolution_hint": "server_newer" }
    ],
    "conflicts": [ /* mismas operaciones en conflicto que en results[] */ ],
    "server_time": "2026-08-22T14:30:05Z",
    "next_steps": { "pull_recommended": true }
  },
  "meta": { "api_version": "v1" }
}
```

### Estados por operación

| status | Significado | Acción del cliente |
|---|---|---|
| `accepted` | aplicado (o ya estaba aplicado — idempotente); puede traer `echo`, `notice: overwritten_by_newer_same_author` o `forced: true` | outbox → done; **aplicar `echo` a DB local**; luego borrar la fila |
| `rejected` | validación/regla negó la operación (`errors{}`), incluidas reglas duras aun con `force:true` | outbox → failed; mostrar motivo; NO reintento automático |
| `conflict` | servidor más nuevo con valor distinto (otro autor) | outbox → conflict; UI de revisión; incluye `server_record` + `resolution_hint: server_newer` |

Con asterisco en `accepted`, el cliente reescribe el registro local con la intención del docente y
el `echo` (solo para `base_updated_at`-conflictos; en create/delete el echo aplica siempre).

### Reglas duras sin override

`force:true` sobreescribe conflictos de versión, pero **no** las reglas de negocio: ventana de
calificación cerrada, propiedad ajeno, estudiante no matriculado → siempre `rejected`.

---

## 8. Pull — GET /sync/pull

```
GET /api/v1/sync/pull?collections=gradebook,attendance&cursor=<opaco>
```

```json
{ "success": true, "data": {
    "changes": {
      "gradebook": {
        "upserts": [ { "activity_id": 55, "student_id": 31, "grade": 8.5, "updated_at": "…" } ],
        "tombstones": [ { "entity": "activity_grade", "id": 401 },
                         { "entity": "activity", "id": 88 },
                         { "entity": "assessment_block", "id": 21 } ]
      },
      "attendance": {
        "upserts": [ { "id": 901, "schedule_id": 12, "student_id": 32, "date": "2026-08-21",
                       "status": "A", "observation": null, "arrival_time": null, "updated_at": "…" } ],
        "tombstones": []
      }
    },
    "cursor": "eyJ2IjoxLCJhdHRlbmRhbmNlIjoiMjAyNi0wOC0yMiAyMTozMDowNSIsImF0dGVuZGFuY2VfaWQiOjAsImdyYWRlYm9vayI6IjIwMjYtMDgtMjIgMjE6MzA6MDUiLCJncmFkZWJvb2tfaWQiOjB9",
    "has_more": { "gradebook": false, "attendance": false },
    "server_time": "2026-08-22T14:30:05Z"
  }, "meta": { "api_version": "v1" } }
```

Semántica:

- **Cursor opaco** = base64(JSON `{v:1, <colección>: watermark, <colección>_id: tiebreaker}`)
  emitido por el servidor. El cursor siempre incluye el watermark de **cada colección solicitada**
  (pedir solo una no descarta el progreso de la otra). Los watermarks viajan en la **misma pared de
  tiempo que `updated_at`** (app.timezone, formato `Y-m-d H:i:s`) — **nunca** comparar contra
  ISO/UTC del cliente (desplaza la ventana y el pull vuelve vacío o duplicado).
- **Paginación keyset determinista**: orden `(updated_at ASC, id ASC)` y filtro
  `(updated_at > wm) OR (updated_at = wm AND id > wm_id)`. El `id` desempata filas del mismo
  segundo para no repetir ni saltear la frontera.
- **Colección completa**: `has_more[col]=false` y su watermark avanza al último registro procesado.
- **Colección truncada por el límite**: `has_more[col]=true` y su watermark avanza al **último
  registro realmente incluido** (nunca al anterior). El siguiente request con ese cursor entrega la
  continuación exacta; el cursor cambia cuando hubo progreso real.
- **Invariante anti-bucle**: si `has_more[col]=true`, el siguiente request con ese cursor debe
  devolver filas nuevas de esa colección. Repetir la misma página con `has_more=true` es un error
  de servidor.
- **Compatibilidad**: cursores viejos sin una colección o sin `<colección>_id` se decodifican con
  defaults seguros (`1970-01-01 00:00:00`, `id=0`), re-pidiendo esa colección desde el inicio.
- Ventanas inclusivas: puede re-entregar tombstones del mismo segundo; el merge local es idempotente
  (upsert si `server.updated_at > local.synced_at` y la fila local no está dirty).
- `tombstones`: soft-deletes desde la tabla `sync_tombstones` (asistencia al borrar fila de `P`;
  gradebook por la cascada estructuras). Aplicar = borrar localmente.
- Abilities: `sync.pull`/`sync.push` (cross-module).

---

## 9. Conflictos

El servidor compara `payload.base_updated_at` (el `updated_at` que el cliente vio al descargar,
opcional pero recomendado) contra el `updated_at` real del registro.

| Caso | Resultado |
|---|---|
| Servidor no cambió | accepted normal |
| Mismo autor más nuevo | accepted + `notice: overwritten_by_newer_same_author` (newest-wins) |
| Autor distinto más nuevo, valores difieren | `conflict` + `server_record` + hint (o accepted + `forced:true` si la op lleva `force:true`) |
| Fuera de ventana de calificación | rejected (regla dura, nunca override) |
| Asistencia o estructura/recoveries | no pasan por versionado (máquina de estado / snapshot): create por `client_uid`, delete no-op, asistencia snapshot gana. El `conflict` informativo de asistencia: la última snapshot completa vence |

Resolución en UI: mostrar diff local vs `server_record`; acciones "Aceptar servidor" / "Aplicar mío"
(reenvía con `force:true`). Nada se resuelve silenciosamente entre dos autores distintos.

---

## 10. Outbox (tabla local)

```sql
CREATE TABLE sync_outbox (
  operation_id TEXT PRIMARY KEY,          -- UUIDv4 generado en el dispositivo
  entity TEXT NOT NULL,
  action TEXT NOT NULL,
  payload TEXT NOT NULL,                  -- JSON con shape REST
  client_updated_at TEXT NOT NULL,
  created_at TEXT NOT NULL,
  attempts INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'pending', -- pending|done|failed|conflict
  last_error TEXT
);
CREATE INDEX idx_outbox_status ON sync_outbox(status);
```

Reglas:

- FIFO por `created_at`; agrupar N ops por request (≤ 200).
- Reintentos: backoff exponencial + jitter solo sobre fallos de RED/5xx/429; **nunca** sobre
  `rejected`. `operation_id` se conserva entre reintentos (el servidor lo devuelve igual).
- **Aplicar el `echo` ANTES de borrar la fila** (evita perder datos si la app muere).
- Throttling: API v1 global 120/min; `/sync/push` específico 60/min (clave: id del token Sanctum,
  fallback IP). Ante 429: pausar, reintentar tras `Retry-After` con los MISMOS `operation_id`.
- Borrar outbox solo al `done`, logout o purge.

---

## 11. Casos de falla (contrato)

- Red caída a mitad del push ⇒ reenviar TODO el lote pendiente (idempotente).
- 401 ⇒ pausar sync, pedir re-login; outbox intacto.
- `rejected` ⇒ nunca reintento automático; es un error de negocio.
- App muerta ⇒ nada se pierde: outbox y DB local persisten.
- Cambio de año/institución ⇒ invalidación controlada (§4).

---

## 12. Resumen de endpoints

| Método | Ruta | Ability | Offline |
|---|---|---|---|
| POST | `/auth/login` | pública | no |
| GET | `/auth/me` | `auth.me` | caché opcional |
| POST | `/auth/logout` | `auth.logout` | no |
| GET | `/configuration` | `configuration.read` | initial sync (ETag) |
| GET | `/students` | `students.read` | initial sync |
| GET | `/teachermanagement/schedules` | `schedule.read` | initial sync |
| GET | `/academic/gradebook` · `/academic/gradebook/download` | `grades.read` | download → caché offline |
| POST/PUT/DELETE | `/grades/*` | `grades.write` | vía push |
| GET/PUT | `/teachermanagement/attendances*` | `attendance.read`/`attendance.write` | vía push |
| GET | `/sync/pull` | `sync.pull` | núcleo offline |
| POST | `/sync/push` | `sync.push` | núcleo offline |