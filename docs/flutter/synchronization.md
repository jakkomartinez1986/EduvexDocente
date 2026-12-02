# Estrategia de Sincronización — EduVexDocente Flutter

**Fecha:** 08/09/2026

---

## 1. Modelo de Sincronización

El sistema utiliza un modelo **offline-first con sync bidireccional**:

- **Pull (descarga):** El servidor es la fuente de verdad. Flutter descarga cambios incrementales usando cursor-based pagination.
- **Push (subida):** Flutter envía operaciones locales al servidor. El servidor detecta y resuelve conflictos.

---

## 2. Endpoint de Sincronización Existente

### 2.1 Pull (GET /api/v1/sync/pull)

**Parámetros:**
- `collections` (opcional): CSV de colecciones a descargar. Default: `attendance,gradebook`
- `cursor` (opcional): Cursor base64-encoded para paginación incremental
- `limit` (opcional): Máximo 5000 registros por colección

**Response:**
```json
{
  "attendance": {
    "upserts": [
      {
        "id": 123,
        "schedule_id": 45,
        "student_id": 67,
        "date": "2026-09-08",
        "status": "P",
        "observation": null,
        "arrival_time": null,
        "updated_at": "2026-09-08T10:30:00Z"
      }
    ],
    "tombstones": [
      { "entity": "attendance", "id": 89 }
    ]
  },
  "gradebook": {
    "upserts": [
      {
        "activity_id": 10,
        "student_id": 20,
        "grade": 8.5,
        "updated_at": "2026-09-08T11:00:00Z"
      }
    ],
    "tombstones": []
  },
  "cursor": "eyJ2IjoxLCJhdHRlbmRhbmNlIjoiMjAyNi0wOS0wOCAxMDozMDowMCIsImF0dGVuZGFuY2VfaWQiOjAsImdyYWRlYm9vayI6IjIwMjYtMDktMDggMTE6MDA6MDAiLCJncmFkZWJvb2tfaWQiOjB9",
  "has_more_attendance": false,
  "has_more_gradebook": false
}
```

**Lógica de cursor:**
- Primera sync: enviar sin cursor → obtiene todos los registros desde epoch
- Syncs posteriores: enviar cursor anterior → obtiene solo cambios desde último pull
- El cursor es opaco: incluye el watermark de cada colección (y un `_id` de desempate por keyset)
- Si `has_more.<colección>` es `true`: el cursor ya avanzó al último registro incluido; volver a
  pedir con **ese cursor** entrega la continuación exacta (no la misma página)
- El servidor pagina con orden `(updated_at ASC, id ASC)`; no repetir página con `has_more=true`

### 2.2 Push (POST /api/v1/sync/push)

**Parámetros:**
```json
{
  "device_id": "android-abc123",
  "operations": [
    {
      "operation_id": "uuid-local-1",
      "entity": "attendance_day",
      "action": "replace_day",
      "force": false,
      "payload": {
        "schedule_id": 45,
        "date": "2026-09-08",
        "classtopic": "Tema de clase",
        "statuses": { "1": "P", "2": "A", "3": "P" },
        "observations": { "2": "Llegó tarde" }
      }
    },
    {
      "operation_id": "uuid-local-2",
      "entity": "activity_grade",
      "action": "upsert_batch",
      "force": false,
      "payload": {
        "activity_id": 10,
        "grades": [
          { "student_id": 1, "grade": 8.5 },
          { "student_id": 2, "grade": 7.0 }
        ]
      }
    }
  ]
}
```

**Response:**
```json
{
  "results": [
    {
      "operation_id": "uuid-local-1",
      "entity": "attendance_day",
      "action": "replace_day",
      "status": "accepted",
      "echo": { "schedule_id": 45, "date": "2026-09-08", "summary": {...} }
    },
    {
      "operation_id": "uuid-local-2",
      "entity": "activity_grade",
      "action": "upsert_batch",
      "status": "accepted",
      "echo": { "updated": 2 }
    }
  ],
  "conflicts": [],
  "server_time": "2026-09-08T15:30:00Z",
  "next_steps": { "pull_recommended": true }
}
```

**Status posibles por operación:**
- `accepted`: Operación aplicada exitosamente
- `rejected`: Error de validación (ver `errors`)
- `conflict`: Conflicto detectado (ver `server_record`, `resolution_hint`)
- `forced`: Conflict resolved con force=true

---

## 3. Operaciones Soportadas

### 3.1 attendance_day (replace_day)

Reemplaza toda la asistencia de un día para un horario específico.

**Payload:**
```json
{
  "schedule_id": 45,
  "date": "2026-09-08",
  "classtopic": "Tema de la clase",
  "observation": "Observación general",
  "statuses": {
    "1": "P",   // student_id => status
    "2": "A",
    "3": "P",
    "4": "I"
  },
  "observations": {
    "2": "Llegó 10 minutos tarde"
  }
}
```

**Status codes:**
- `P` = Presente
- `A` = Atraso
- `I` = Falta injustificada
- `J` = Falta justificada
- `N` = Presente con novedad (enviar `P` + novedad se persiste como `N`)
- `AI` = Abandono institucional
- `AA` = Abandono de aula

**Nota importante:** Presente (P) no crea registro en el servidor — se implementa como soft-delete del registro existente. Solo se almacenan registros para estados non-P. En los resúmenes, `novedad`/`novedad_count` cuentan SOLO filas con estado `N`; un ausente con novedad cuenta como falta.

### 3.2 activity_grade (upsert_batch)

Actualiza calificaciones de actividades en lote.

**Payload:**
```json
{
  "activity_id": 10,
  "grades": [
    { "student_id": 1, "grade": 8.5 },
    { "student_id": 2, "grade": null },
    { "student_id": 3, "grade": 6.0 }
  ]
}
```

### 3.3 summative_grades (upsert_batch)

Actualiza calificaciones sumativas (exámenes o proyectos).

**Payload:**
```json
{
  "type": "exam",       // "exam" | "project"
  "subject_id": 5,
  "grade_id": 3,
  "trimester_id": 2,
  "year_id": 1,
  "grades": [
    { "student_id": 1, "grade": 9.0 },
    { "student_id": 2, "grade": 7.5 }
  ]
}
```

### 3.4 supplementary_grades (upsert_batch)

Actualiza calificaciones supletorias.

**Payload:**
```json
{
  "subject_id": 5,
  "grade_id": 3,
  "year_id": 1,
  "grades": [
    { "student_id": 1, "grade": 5.5 }
  ]
}
```

---

## 4. Detección de Conflictos

### 4.1 Tipos de Conflicto

| Tipo | Descripción | Acción por defecto |
|------|-------------|-------------------|
| `conflict` | Otro usuario modificó el registro después de `base_updated_at` | Bloquear (requiere `force`) |
| `same_author_newer` | El mismo docente modificó desde otro dispositivo | Auto-aceptar con warning |

### 4.2 Resolución en Flutter

```dart
class ConflictResolver {
  Future<Resolution> resolve(SyncOperation op, ServerConflict conflict) async {
    // Auto-resolve same_author_newer
    if (conflict.kind == ConflictKind.sameAuthorNewer) {
      return Resolution.acceptWithWarning(
        'Tiene un cambio más reciente en otro dispositivo.'
      );
    }
    
    // Hard conflict -需要 user decision
    if (conflict.kind == ConflictKind.conflict) {
      // Mostrar UI de conflicto
      return showDialog<Resolution>(
        context: context,
        builder: (_) => ConflictDialog(
          serverRecord: conflict.serverRecord,
          localRecord: op.payload,
          onForce: () => Resolution.force(),
          onCancel: () => Resolution.cancel(),
        ),
      );
    }
    
    return Resolution.accept();
  }
}
```

---

## 5. Flujo de Sincronización

### 5.1 Primera Sincronización (post-login)

```
1. POST /auth/login → token
2. GET /auth/me → perfil docente
3. GET /settings/bootstrap → paquete offline completo
4. GET /configuration → configuración + calendar
5. GET /students?grade_id=X (paginado) → todos los estudiantes
6. GET /academic/gradebook/download → calificaciones
7. GET /teachermanagement/attendances → asistencia (opcional paginar: `limit` 1..1000 + recorrer `offset` hasta `pagination.has_more=false`)
8. GET /recoveries/recoverable → elementos recuperables
9. GET /recoveries/applied → recuperaciones aplicadas
10. GET /teacher/parents → padres (NUEVO)
11. Guardar todo en SQLite
12. Marcar sync como completa
```

**Total estimado de requests:** ~8-15 (dependiendo del número de grados para students)

### 5.2 Sync Incremental (background)

```
Cada 5 minutos O al detectar conexión:

1. Push: enviar operaciones pendientes (si las hay)
   POST /sync/push (lotes de hasta 200)
   
2. Pull: descargar cambios del servidor
   GET /sync/pull?cursor=XXX
   - attendance: upserts + tombstones
   - gradebook: upserts + tombstones

3. Actualizar UI (streams de Drift se actualizan automáticamente)
```

### 5.3 Sync al Abrir App

```
1. Verificar conectividad
2. Si online:
   a. Push pending operations
   b. Pull changes
   c. Actualizar configuración (ETag check)
3. Si offline:
   a. Mostrar datos locales
   b. Indicador "Offline"
```

### 5.4 Sync al Volver Online

```
1. ConnectivityService detecta cambio a online
2. SyncEngine inicia sync automático:
   a. Push pending operations
   b. Pull changes
3. UI se actualiza via streams
4. Mostrar "Sincronizando..." → "Sincronizado"
```

---

## 6. Cola de Operaciones (Sync Queue)

### 6.1 Estructura

```dart
class SyncQueueEntry {
  final String operationId;    // UUID v4 local
  final String entity;         // attendance_day, activity_grade, etc.
  final String action;         // replace_day, upsert_batch
  final Map<String, dynamic> payload;
  final SyncStatus status;
  final int attempts;
  final String? lastError;
  final DateTime createdAt;
  final DateTime updatedAt;
  final DateTime? sentAt;
}
```

### 6.2 Lifecycle de una Operación

```
1. Usuario registra asistencia offline
   → SyncQueueEntry created (status: pending)

2. SyncEngine intenta push
   → status: sending
   → POST /sync/push

3a. Servidor acepta
   → status: sent
   → sent_at = now()

3b. Servidor rechaza (error)
   → status: error
   → last_error = "..."
   → attempts += 1

3c. Servidor detecta conflicto
   → status: conflict
   → last_error = "{server_record, resolution_hint}"

4. Si error y attempts < 5:
   → Reintentar en próximo sync cycle

5. Si error y attempts >= 5:
   → Marcar como failed permanently
   → Notificar al usuario
```

### 6.3 Límites

- Máximo 200 operaciones por push (configurado en servidor)
- Máximo 5 reintentos por operación
- Operaciones fallidas se mantienen en la cola para revisión manual
- Limpieza automática de operaciones sent hace > 7 días

---

## 7. Manejo de Datos

### 7.1 Upsert Logic

Para datos que vienen del pull:

```dart
Future<void> upsertAttendance(Map<String, dynamic> data) async {
  await into(attendances).insertOnConflictUpdate(
    AttendancesCompanion.insert(
      id: data['id'],
      classScheduleId: data['schedule_id'],
      studentId: data['student_id'],
      date: data['date'],
      status: data['status'],
      observation: Value(data['observation']),
      arrivalTime: Value(data['arrival_time']),
      syncedAt: DateTime.now(),
    ),
  );
}
```

### 7.2 Tombstone Logic

Para datos eliminados en el servidor:

```dart
Future<void> applyTombstone(String entity, int entityId) async {
  switch (entity) {
    case 'attendance':
      await (delete(attendances)..where((t) => t.id.equals(entityId))).go();
      break;
    case 'activity_grade':
      await (delete(activityGrades)..where((t) => t.id.equals(entityId))).go();
      break;
  }
}
```

### 7.3 Offline Write Logic

Para escrituras offline:

```dart
Future<void> saveAttendanceOffline(AttendanceEntry entry) async {
  // 1. Guardar en local DB
  await into(attendances).insert(
    AttendancesCompanion.insert(
      localId: Uuid().v4(),  // ID local temporal
      classScheduleId: entry.scheduleId,
      studentId: entry.studentId,
      date: entry.date,
      status: entry.status,
      observation: Value(entry.observation),
      isPendingSync: Value(true),
      syncedAt: DateTime.now(),
    ),
  );
  
  // 2. Crear operación en cola
  await syncQueue.createOperation(
    entity: 'attendance_day',
    action: 'replace_day',
    payload: entry.toJson(),
  );
}
```

---

## 8. Estrategia de Freshness

### 8.1 Políticas de Freshness

| Tipo de dato | Freshness | Acción cuando stale |
|-------------|-----------|-------------------|
| Configuración | 24 horas | Re-descargar con ETag |
| Horarios | 1 semana | Re-descargar en próximo sync |
| Estudiantes | 1 día | Re-descargar en próximo sync |
| Calificaciones | 5 minutos | Pull incremental |
| Asistencia | Tiempo real | Pull cada sync cycle |

### 8.2 Freshness Indicator

```dart
enum Freshness {
  fresh,    // Sincronizado recientemente (< 5 min)
  stale,    // Necesita sync (< 1 hour)
  outdated, // Datos muy viejos (> 1 hour)
  pending,  // Tiene cambios locales sin sincronizar
  error     // Error en última sincronización
}
```

---

## 9. Dispositivo ID

Cada instancia de la app genera un `device_id` único:

```dart
class DeviceId {
  static Future<String> generate() async {
    // Intentar leer de SharedPreferences
    final prefs = await SharedPreferences.getInstance();
    var id = prefs.getString('device_id');
    
    if (id == null) {
      // Generar nuevo UUID
      id = Uuid().v4();
      await prefs.setString('device_id', id);
    }
    
    return id;
  }
}
```

El `device_id` se envía en cada push para trazabilidad.
