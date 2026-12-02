# Manual de usuario del docente — Eduvex

**Versión:** 1.0  
**Dirigido a:** docentes y docentes-tutores  
**Última actualización:** 2026-12-02  
**Alcance:** portal web del docente y app offline-first (Flutter) de Eduvex

> Este manual explica, paso a paso, cómo usar las funciones del docente: horario,
> registro y libro de asistencias, libro de calificaciones, recuperaciones, incidencias,
> notificaciones y trabajo sin conexión.
>
> Las imágenes se referencian con rutas relativas dentro de `docs/manual/img/`.
> En el **Anexo A** está el mapa completo de capturas para que el equipo pueda
> reemplazar cada marcador por la imagen real.

---

## Índice

1. [Antes de empezar](#1-antes-de-empezar)
2. [Acceso al sistema](#2-acceso-al-sistema)
3. [Navegación general](#3-navegación-general)
4. [Dashboard (Inicio)](#4-dashboard-inicio)
5. [Horario del docente](#5-horario-del-docente)
6. [Registro de asistencia](#6-registro-de-asistencia)
7. [Libro de asistencias](#7-libro-de-asistencias)
8. [Libro de calificaciones](#8-libro-de-calificaciones)
9. [Recuperaciones](#9-recuperaciones)
10. [Incidencias y notificaciones](#10-incidencias-y-notificaciones)
11. [Mis estudiantes](#11-mis-estudiantes)
12. [Funciones de tutoría](#12-funciones-de-tutoría)
13. [Perfil y seguridad](#13-perfil-y-seguridad)
14. [Trabajo sin conexión y sincronización](#14-trabajo-sin-conexión-y-sincronización)
15. [Preguntas frecuentes](#15-preguntas-frecuentes)
16. [Glosario](#16-glosario)
17. [Anexo A: mapa de imágenes](#anexo-a-mapa-de-imágenes)
18. [Anexo B: cómo reportar un problema](#anexo-b-cómo-reportar-un-problema)

---

## 1. Antes de empezar

### 1.1 Quién puede usar cada sección

Eduvex muestra el menú según el rol de la cuenta:

| Rol | Acceso principal |
| --- | --- |
| Docente | Horario, Libro de Calificaciones, Libro de Asistencias, Registro de Asistencia, Recuperaciones, Mis Estudiantes, Incidencias, Notificaciones |
| Docente-tutor | Además de lo anterior: Horario del Grado, Tutorados, Representantes, Libro de Asistencias del Grado, Justificaciones, Reportes de Notas, Incidencias de Tutoría |
| Administrador | Configuración académica, usuarios, años lectivos y catálogos |

Si una opción no aparece en tu menú, tu cuenta no tiene ese permiso o no tienes
asignado el grado/horario correspondiente. Consulta con coordinación académica.

### 1.2 Requisitos

- Una cuenta activa con correo o DNI registrado.
- Conexión a internet para el portal web.
- Para la app offline: haber iniciado sesión al menos una vez y completado la
  descarga inicial de datos.
- Navegador actualizado (Chrome, Edge, Firefox o Safari reciente).

### 1.3 Recomendaciones de uso

- Usa los filtros de **año lectivo activo** antes de registrar información.
- Revisa el **estado del período** (abierto/cerrado) antes de calificar o recuperar.
- No cierres sesión ni desinstales la app si hay cambios pendientes de sincronizar.
- Guarda cada formulario antes de cambiar de pantalla.

![Pantalla de bienvenida e inicio de sesión](./img/01-acceso-login.png)

*Imagen 1: acceso al sistema.*

---

## 2. Acceso al sistema

### 2.1 Iniciar sesión

1. Abre la URL del sistema en el navegador (por ejemplo, `https://<tu-dominio>/login`).
2. En **Email or DNI / Correo o DNI**, escribe tu correo institucional o tu número de DNI.
3. En **Password / Contraseña**, escribe tu contraseña. Puedes usar el ícono de ojo para verla.
4. Opcional: marca **Remember me / Recordarme** en un equipo personal de confianza.
5. Pulsa **Log in / Iniciar sesión**.

![Formulario de inicio de sesión con los campos Correo o DNI y Contraseña](./img/02-login-campos.png)

*Imagen 2: campos del formulario de inicio de sesión.*

### 2.2 Inicio de sesión con passkey

Si tu cuenta tiene una passkey configurada, puedes autenticarte sin contraseña:

1. En la pantalla de acceso, elige la opción de passkey.
2. Confirma con la biometría o PIN de tu dispositivo.
3. El sistema te llevará al Dashboard.

### 2.3 Olvidé mi contraseña

1. Pulsa **Forgot your password? / ¿Olvidaste tu contraseña?**.
2. Escribe el correo asociado a tu cuenta.
3. Revisa el enlace de recuperación enviado a tu correo y define una nueva contraseña.
4. Si no llega el correo, revisa spam o solicita apoyo a soporte.

### 2.4 Verificación en dos pasos (2FA)

Si tu cuenta tiene 2FA activo, después de la contraseña se solicitará:

- Un **código de 6 dígitos** de tu aplicación autenticadora, o
- Un **código de recuperación** de un solo uso.

Guarda los códigos de recuperación en un lugar seguro. Cada código de recuperación
sirve una sola vez.

### 2.5 Cambio de contraseña obligatorio

Si tu cuenta fue creada con contraseña temporal, el sistema puede pedirte cambiarla
al iniciar sesión. Ingresa la contraseña actual y define una nueva; luego continúa al
Dashboard.

### 2.6 Cerrar sesión

Usa el menú de tu perfil (esquina superior) y elige **Log out / Cerrar sesión**.
En equipos compartidos, cierra siempre la sesión al terminar.

![Menú de perfil con la opción de cerrar sesión](./img/03-cerrar-sesion.png)

*Imagen 3: cierre de sesión desde el menú de perfil.*

---

## 3. Navegación general

El menú lateral agrupa las funciones por rol. Las opciones más usadas del docente son:

- **Dashboard**: resumen y accesos rápidos.
- **Horario**: planificación semanal de horas académicas.
- **Libro Calificaciones**: notas por asignatura, grado y trimestre.
- **Libro Asistencias**: consulta matricial de asistencias.
- **Registro Asistencia**: pase de lista del día actual.
- **Recuperaciones**: registro y aplicación de recuperaciones.
- **Mis Estudiantes**: estudiantes de tus grados.
- **Libro de Incidencias**: novedades disciplinarias o de convivencia.
- **Notificaciones**: avisos y comunicaciones.

La navegación es fluida (sin recargar toda la página) y el menú resalta la sección
activa.

![Menú lateral del docente con todas las secciones](./img/04-menu-lateral.png)

*Imagen 4: menú lateral del docente.*

---

## 4. Dashboard (Inicio)

El Dashboard es la primera pantalla después del inicio de sesión.

### 4.1 Tarjetas de resumen

Para un **docente** se muestran indicadores como:

- Clases activas.
- Estudiantes.
- Tareas pendientes.
- Notificaciones enviadas.

Para un **docente-tutor** se muestran indicadores como:

- Tutorados.
- Ausentes hoy.
- Notificaciones pendientes.
- Incidencias abiertas.

### 4.2 Widgets y accesos

- **Mis materias**: asignaturas y cursos asignados.
- **Actividad reciente**: últimos movimientos relevantes.
- **Accesos rápidos**: enlaces directos a Calificaciones, Asistencia, Recuperaciones
  y Horario.
- Widgets de tutoría (si aplica): estudiantes con bajo rendimiento y próximas citas.

![Dashboard del docente con tarjetas de resumen y accesos rápidos](./img/05-dashboard.png)

*Imagen 5: Dashboard del docente.*

**Buenas prácticas**

- Revisa el Dashboard al iniciar el día para detectar pendientes.
- Usa los accesos rápidos para llegar al módulo sin pasar por el menú.

---

## 5. Horario del docente

Ruta web: `Sistema / Docente / Horario`.

El horario representa **horas académicas** semanales. Cada hora tiene tipo, día,
hora de inicio y fin, aula, asignatura, grado, jornada y estado activo/inactivo.

### 5.1 Tipos de horario

| Tipo | Uso |
| --- | --- |
| Oficial | Clases regulares del plan académico |
| Evaluación | Horas de evaluación (requieren trimestre) |
| Prueba | Horas de prueba |
| Recuperación | Horas de recuperación (requieren trimestre) |

### 5.2 Timeline semanal

1. Entra a **Horario** desde el menú.
2. Navega entre semanas con las flechas anterior/siguiente.
3. Selecciona el día (LUN, MAR, MIÉ, JUE, VIE).
4. Filtra por **tipo** y **jornada** si lo necesitas.
5. Cada tarjeta muestra asignatura, aula, grupo, tipo, trimestre y estado.

![Timeline semanal del horario con tarjetas por día](./img/06-horario-timeline.png)

*Imagen 6: timeline semanal del docente.*

### 5.3 Activar o desactivar horas

- Usa el interruptor de cada tarjeta para activar/desactivar una hora.
- Los botones **Activar todos** y **Desactivar todos** aplican el cambio al conjunto
  filtrado; el sistema pide confirmación.
- Una hora inactiva se muestra atenuada y no participa en las operaciones del día.

### 5.4 Acciones rápidas desde una tarjeta

- **Asistencia**: abre el pase de lista rápido de esa hora.
- **Notas**: abre el registro rápido de calificaciones, con selector de bloque y actividad.
- **Fecha de evaluación**: disponible para horas de evaluación/recuperación.
- **Eliminar**: borra la hora del horario; confirma la acción.

### 5.5 Crear un horario

1. Pulsa **Crear Horario**.
2. Elige el **tipo** de hora en el primer paso.
3. Completa las cascadas **Jornada → Nivel → Grado** y **Área → Asignatura**.
4. Si el tipo es Evaluación o Recuperación, selecciona el **trimestre**.
5. Indica **Día**, **Aula**, **Hora inicio** y **Hora fin**.
6. Pulsa **Guardar** para agregar la fila a **Horas Registradas**.
7. Repite si necesitas varias horas y luego confirma el alta del horario.

![Formulario de creación de horario con tipo, cascadas y horas](./img/07-horario-crear.png)

*Imagen 7: creación de una hora académica.*

**Validaciones frecuentes**

- La hora de inicio debe ser anterior a la hora de fin.
- Evaluación y recuperación exigen trimestre.
- Acompañamiento Integral (AIAC) solo se permite una vez por curso.

### 5.6 Editar un horario

1. En el timeline, abre la tarjeta y elige editar.
2. Modifica los campos permitidos (el tipo no cambia en edición).
3. Pulsa **Guardar** y confirma el mensaje de actualización.

---

## 6. Registro de asistencia

Ruta web: `Sistema / Docente / Registro de Asistencia`.

El registro de asistencia es un **snapshot del día**: se guarda el estado actual de
cada estudiante para la clase seleccionada.

### 6.1 Estados de asistencia

| Código | Significado | Categoría |
| --- | --- | --- |
| P | Presente | Presente |
| A | Atraso | Tardanza |
| I | Falta injustificada | Ausencia |
| J | Falta justificada | Ausencia justificada |
| AI | Abandono institucional | Ausencia |
| AA | Abandono de aula | Ausencia |

Nota importante: **Presente (P)** se representa como ausencia de fila en el servidor.
Los demás estados generan o mantienen el registro del día.

### 6.2 Pasos para registrar

1. Entra a **Registro de Asistencia**.
2. Selecciona **Grado** y **Asignatura** (la fecha está fijada al día actual).
3. Si hay varias horas para esa asignatura, elige el período/hora.
4. Escribe el **Tema de la clase** (obligatorio) y, si aplica, una **Observación**.
5. Para cada estudiante, selecciona el estado: P, A, I, J, AI o AA.
6. Opcional: usa **Marcar todos P** para iniciar el pase de lista.
7. Revisa el contador de cambios sin guardar.
8. Pulsa **Guardar**.

![Registro de asistencia con selectores, tema de clase y lista de estudiantes](./img/08-registro-asistencia.png)

*Imagen 8: registro de asistencia del día.*

### 6.3 Buenas prácticas

- Registra la asistencia el mismo día de la clase.
- Usa **J** solo cuando exista justificación documentada.
- Agrega una **Observación** cuando el estado requiera contexto.
- Verifica el contador de cambios antes de salir de la pantalla.

**Mensajes frecuentes**

- `Seleccione el horario y la fecha.`
- `No hay estudiantes para registrar.`
- `El tema de la clase es obligatorio.`
- `Asistencia guardada correctamente.`

---

## 7. Libro de asistencias

Ruta web: `Sistema / Docente / Libro de Asistencias`.

Es una vista de **solo lectura** en forma de matriz: estudiantes en filas y días en
columnas.

### 7.1 Filtrar

1. Selecciona **Grado** y **Asignatura**.
2. Define **Desde** y **Hasta** (por defecto, el mes actual).
3. Usa la búsqueda para ubicar un estudiante.

### 7.2 Leer la matriz

- Cada celda muestra el código del estado con un color por categoría.
- La leyenda inferior explica los códigos.
- El resumen diario muestra totales derivados.
- Si no hay registros en el rango, se muestra un estado vacío.

![Libro de asistencias con filtros, matriz y leyenda](./img/09-libro-asistencias.png)

*Imagen 9: libro de asistencias.*

Para corregir un día, usa **Registro de Asistencia** (el libro no edita).

---

## 8. Libro de calificaciones

Ruta web: `Sistema / Calificaciones / Libro de Calificaciones`.

Permite registrar y consultar calificaciones por **asignatura + grado + trimestre**.

### 8.1 Seleccionar el contexto

1. Elige la **Asignatura**.
2. Elige el **Grado** (se habilita después de la asignatura).
3. Elige el **Trimestre** en las píldoras: Trimestre 1, 2, 3 o Supletorio.

La franja contextual muestra materia, grado, jornada, número de estudiantes y el
esquema de calificación. Desde allí también puedes **Imprimir**.

![Cabecera del libro de calificaciones con selectores y franja contextual](./img/10-calificaciones-cabecera.png)

*Imagen 10: selección de contexto en el libro de calificaciones.*

### 8.2 Asignaturas numéricas: bloques y actividades

1. Selecciona una píldora de **Bloque** (o crea uno con **+ Agregar bloque**).
2. El detalle del bloque muestra sus actividades.
3. Expande una actividad para cargar sus notas.
4. Escribe la nota por estudiante (escala 0 a 10).
5. Pulsa **Guardar** en la actividad.

Los promedios de fila/columna se previsualizan mientras escribes; la información se
persiste solo al guardar.

![Vista de bloque con actividades y notas por estudiante](./img/11-calificaciones-bloque.png)

*Imagen 11: vista de bloque y registro de notas.*

### 8.3 Crear o editar bloques y actividades

- **Nuevo/Editar Bloque**: nombre, descripción, porcentaje interno (0–100) y orden.
- **Nueva/Editar Actividad**: nombre, tema y fecha (no futura y día laborable).

Al guardar, el sistema valida los campos y actualiza el libro.

![Modal para crear o editar un bloque de evaluación](./img/12-calificaciones-modal-bloque.png)

*Imagen 12: modal de bloque de evaluación.*

### 8.4 Vista Sumativa

1. Pulsa la píldora **Sumativas**.
2. Revisa la calificación formativa calculada por estudiante.
3. Registra **Examen** y **Proyecto** (0 a 10).
4. Pulsa **Guardar**.

El total del trimestre se calcula con los porcentajes del esquema de calificación.
El semáforo indica aprobado, supletorio o reprobado.

![Vista sumativa con notas de examen y proyecto y total por estudiante](./img/13-calificaciones-sumativa.png)

*Imagen 13: vista sumativa.*

### 8.5 Vista Supletorio

Disponible cuando ya finalizaron los tres trimestres. Permite registrar la nota de
supletorio (0 a 10) por estudiante y generar el **Reporte de Supletorio**.

![Vista de supletorio con nota final de año](./img/14-calificaciones-supletorio.png)

*Imagen 14: vista de supletorio.*

### 8.6 Asignaturas cualitativas

Para asignaturas como Orientación Vocacional (OVP), Acompañamiento Integral (AIAC) o
Animación a la Lectura, el libro muestra una tabla de **indicadores por estudiante**.
Cada celda se guarda al seleccionar el criterio correspondiente.

![Tabla cualitativa de indicadores por estudiante](./img/15-calificaciones-cualitativa.png)

*Imagen 15: libro cualitativo.*

### 8.7 Período cerrado

Cuando el período de calificación está cerrado:

- No se permiten escrituras.
- Se muestra el aviso de período cerrado.
- Los botones de guardado quedan deshabilitados.

Solicita la apertura del período a coordinación académica.

### 8.8 Imprimir reportes

Desde la franja contextual o la vista de supletorio puedes generar:

- Formativas.
- Sumativas.
- Informe anual por asignatura.
- Supletorio.
- Cualitativo.

Los PDF se abren en una pestaña nueva o se descargan, según el navegador.

---

## 9. Recuperaciones

Ruta web: `Sistema / Docente / Recuperaciones`.

Permite registrar intentos de recuperación de actividades o exámenes y aplicarlos al
libro de calificaciones.

### 9.1 Pestañas

- **Registrar**: alta de recuperaciones y aplicación.
- **Aplicadas**: historial de recuperaciones ya aplicadas.

### 9.2 Registrar una recuperación

1. En **Registrar**, filtra en cascada: **Trimestre → Curso → Asignatura → Bloque**.
2. Elige una píldora de actividad recuperable o el **Examen de Recuperación**.
3. Ubica al estudiante en la tabla.
4. Escribe la **nueva nota** de recuperación.
5. Elige el método:
   - **Promedio**: promedio entre nota original y recuperación.
   - **La más alta**: conserva la mayor nota.
6. Pulsa **Enviar** para registrar el intento.
7. Si corresponde, pulsa **Aplicar** para actualizar la nota del libro.

![Pantalla de recuperaciones con filtros, tabla y métodos](./img/16-recuperaciones-registrar.png)

*Imagen 16: registro de recuperaciones.*

### 9.3 Historial por estudiante

La columna **Historial** muestra los intentos con su número (`#1`, `#2`, …). Desde ahí
puedes aplicar o eliminar intentos pendientes. Los intentos aplicados quedan como
registro y no se destruyen.

### 9.4 Pestaña Aplicadas

Filtra por trimestre y consulta: estudiante, tipo, elemento, nota original,
recuperación, nota final, método y fecha de aplicación.

![Historial de recuperaciones aplicadas con filtro por trimestre](./img/17-recuperaciones-aplicadas.png)

*Imagen 17: historial de recuperaciones aplicadas.*

### 9.5 Período cerrado

Si el período está cerrado, no se puede aplicar la recuperación al libro. El sistema
muestra un banner y deshabilita la acción. El registro del intento puede conservarse
para aplicarlo cuando el período se reabra.

---

## 10. Incidencias y notificaciones

### 10.1 Libro de incidencias

Ruta web: `Sistema / Docente / Libro de Incidencias`.

- Registra y consulta incidencias del aula.
- Según el caso, permite generar documentos como notificación, carta de compromiso o
  reporte (PDF).
- Usa descripciones claras y objetivas, con fecha y estudiantes involucrados.

![Libro de incidencias con listado y acciones de PDF](./img/18-incidencias.png)

*Imagen 18: libro de incidencias.*

### 10.2 Notificaciones

Ruta web: `Sistema / Docente / Notificaciones`.

- Consulta avisos enviados y pendientes.
- Revisa el detalle antes de comunicar a representantes.
- Mantén actualizados los canales de contacto institucional.

---

## 11. Mis estudiantes

Ruta web: `Sistema / Docente / Mis Estudiantes`.

- Consulta los estudiantes de tus grados y asignaturas.
- Verifica que las matrículas estén activas.
- Si la institución lo habilita, importa estudiantes desde plantilla.
- Ante datos incorrectos, solicita corrección a secretaría o coordinación.

![Listado de estudiantes con búsqueda y acciones](./img/19-mis-estudiantes.png)

*Imagen 19: mis estudiantes.*

---

## 12. Funciones de tutoría

Si eres docente-tutor, el menú incluye:

| Sección | Para qué sirve |
| --- | --- |
| Horario Grado | Consultar la grilla semanal del grado tutorado (solo lectura) |
| Mis Estudiantes (Tutor) | Listar, importar y revisar estudiantes del grado |
| Representantes | Consultar e importar representantes |
| Libro Asistencias (Tutor) | Matriz de asistencia del grado y PDF |
| Justificaciones | Revisar justificaciones de inasistencias |
| Reportes de Notas | Generar PDFs de rendimiento por estudiante o trimestre |
| Incidencias de Tutoría | Libro de incidencias del grado |

![Panel de tutoría con accesos a estudiantes, representantes y reportes](./img/20-tutoria.png)

*Imagen 20: funciones de tutoría.*

**Recomendaciones**

- Revisa semanalmente el rendimiento y la asistencia del grado.
- Documenta las comunicaciones con representantes.
- Genera los reportes antes de reuniones de coordinación.

---

## 13. Perfil y seguridad

### 13.1 Perfil

En **Profile / Perfil** puedes revisar tus datos personales y roles. Los roles son de
solo lectura; los cambios de datos sensibles se solicitan a administración.

### 13.2 Seguridad

En **Security / Seguridad** puedes:

- Cambiar la contraseña.
- Activar o desactivar la verificación en dos pasos (2FA).
- Gestionar passkeys.
- Revisar sesiones y cerrar sesiones activas.

### 13.3 Apariencia

En **Appearance / Apariencia** puedes elegir tema claro, oscuro o el del sistema.

![Pantalla de seguridad con cambio de contraseña, 2FA y passkeys](./img/21-seguridad.png)

*Imagen 21: configuración de seguridad.*

---

## 14. Trabajo sin conexión y sincronización

La app offline-first permite trabajar sin internet y sincronizar cuando la conexión
regrese. El servidor es la fuente de verdad.

### 14.1 Primera descarga

1. Inicia sesión con internet.
2. Espera la descarga inicial de configuración, horarios, estudiantes, asistencias y
   calificaciones.
3. Cuando el indicador muestre **READY OFFLINE / Listo sin conexión**, ya puedes
   trabajar offline.

### 14.2 Estados de sincronización

| Estado | Qué significa | Qué hacer |
| --- | --- | --- |
| Listo sin conexión | Datos descargados; puedes trabajar | Continúa normalmente |
| Sincronizando | Se están enviando/recibiendo cambios | Espera; no cierres la app |
| Pendiente (n) | Hay `n` cambios locales sin enviar | Mantén la app abierta hasta que se envíen |
| Conflicto | Otro usuario cambió el mismo dato | Elige **Mantener mío** o **Usar del servidor** |
| Bloqueado offline | La acción no se permite sin conexión | Conéctate o espera según el aviso |

### 14.3 Reglas prácticas

- Puedes leer y escribir mientras estás offline; los cambios quedan en cola local.
- **No cierres sesión** ni borres datos de la app si hay pendientes.
- Al recuperar conexión, deja la app abierta hasta ver **Pendiente (0)**.
- Las descargas incrementales se reanudan automáticamente; no necesitas “resincronizar
  todo”.
- Ante un conflicto, revisa la fecha y el autor del cambio antes de decidir.

![Indicadores de sincronización en la app: listo, sincronizando, pendiente y conflicto](./img/22-sincronizacion-app.png)

*Imagen 22: estados de sincronización en la app.*

### 14.4 Si la sincronización no termina

1. Verifica tu conexión a internet.
2. Mantén la app abierta y espera unos minutos.
3. Cierra y vuelve a abrir la app sin borrar datos.
4. Si el problema continúa, reporta el caso con la fecha/hora aproximada y el nombre
   del dispositivo. **Nunca compartas tu contraseña ni tu token de acceso.**

---

## 15. Preguntas frecuentes

**No veo una asignatura o grado en el libro de calificaciones.**  
La asignatura debe estar vinculada a tu horario del año lectivo activo. Verifica con
coordinación si falta asignarla.

**El botón Guardar está deshabilitado.**  
Puede que el período de calificación esté cerrado o que falten datos obligatorios.
Revisa el banner de período y los mensajes de validación.

**Registré una asistencia pero no aparece en el libro.**  
El libro muestra la ventana de fechas seleccionada. Amplía **Desde/Hasta** o confirma
que guardaste el registro del día.

**¿Qué diferencia hay entre falta justificada (J) e injustificada (I)?**  
J requiere justificación documentada; I no la tiene. Ambas cuentan como ausencia en los
resúmenes, pero se reportan por separado.

**¿Puedo aplicar dos veces la misma recuperación?**  
No. El intento aplicado queda en el historial y no debe reaplicarse. Si necesitas otro
intento, registra uno nuevo.

**Trabajé sin conexión y no veo mis cambios en el portal web.**  
La app debe sincronizar los cambios pendientes. Revisa el indicador de sincronización y
espera a que llegue a cero.

**Se repite el aviso de sincronización.**  
Anota la hora y el dispositivo, actualiza la app y vuelve a intentar. Si persiste,
reporta el caso a soporte.

---

## 16. Glosario

| Término | Significado |
| --- | --- |
| Año lectivo | Período académico anual configurado por la institución |
| Trimestre | División del año lectivo usada para calificar |
| Bloque de evaluación | Agrupación de actividades con un porcentaje interno |
| Actividad | Tarea o evaluación con nota |
| Sumativa | Examen y proyecto del trimestre |
| Supletorio | Evaluación final de recuperación anual |
| Recuperación | Intento para mejorar una nota existente |
| Tombstone | Marca de borrado que el cliente usa para eliminar datos locales |
| Watermark | Punto de corte de sincronización (fecha/hora del último dato procesado) |
| Cursor | Valor opaco que conserva el progreso de la sincronización |
| Conflicto | Cambio simultáneo del mismo dato por dos autores |
| Offline-first | La app funciona sin conexión y sincroniza después |

---

## Anexo A: mapa de imágenes

Guarda las capturas en `docs/manual/img/` con los nombres exactos de la tabla. Las
imágenes referenciadas arriba usan esas rutas relativas.

| Imagen | Archivo | Qué capturar |
| --- | --- | --- |
| 1 | `img/01-acceso-login.png` | Pantalla de acceso completa (logo, formulario, botón) |
| 2 | `img/02-login-campos.png` | Detalle de los campos Correo/DNI, Contraseña y Recordarme |
| 3 | `img/03-cerrar-sesion.png` | Menú de perfil abierto con la opción de cerrar sesión |
| 4 | `img/04-menu-lateral.png` | Menú lateral del docente con todas las secciones |
| 5 | `img/05-dashboard.png` | Dashboard con tarjetas, accesos rápidos y widgets |
| 6 | `img/06-horario-timeline.png` | Timeline semanal con tarjetas por día |
| 7 | `img/07-horario-crear.png` | Formulario de creación de horario con tipo y horas |
| 8 | `img/08-registro-asistencia.png` | Registro de asistencia con tema y lista de estudiantes |
| 9 | `img/09-libro-asistencias.png` | Libro de asistencias con filtros, matriz y leyenda |
| 10 | `img/10-calificaciones-cabecera.png` | Cabecera del libro con selectores y franja contextual |
| 11 | `img/11-calificaciones-bloque.png` | Detalle de bloque con actividades y notas |
| 12 | `img/12-calificaciones-modal-bloque.png` | Modal de crear/editar bloque |
| 13 | `img/13-calificaciones-sumativa.png` | Vista sumativa con examen, proyecto y total |
| 14 | `img/14-calificaciones-supletorio.png` | Vista de supletorio |
| 15 | `img/15-calificaciones-cualitativa.png` | Tabla cualitativa de indicadores |
| 16 | `img/16-recuperaciones-registrar.png` | Pestaña Registrar con filtros y tabla |
| 17 | `img/17-recuperaciones-aplicadas.png` | Pestaña Aplicadas con historial |
| 18 | `img/18-incidencias.png` | Libro de incidencias y acciones |
| 19 | `img/19-mis-estudiantes.png` | Listado de estudiantes |
| 20 | `img/20-tutoria.png` | Panel/secciones de tutoría |
| 21 | `img/21-seguridad.png` | Pantalla de seguridad (contraseña, 2FA, passkeys) |
| 22 | `img/22-sincronizacion-app.png` | Indicadores de sincronización de la app offline |

### Recomendaciones para las capturas

- Usa una cuenta de demostración, nunca datos personales reales.
- Oculta correos, DNI, teléfonos y tokens.
- Resolución mínima recomendada: 1440 × 900 px (web) y 1080 × 2400 px (app).
- Formato PNG, fondo consistente y texto legible.
- Recorta solo la pantalla relevante; evita incluir el navegador si distrae.
- Mantén el mismo idioma y tema (claro/oscuro) en todas las capturas.

---

## Anexo B: cómo reportar un problema

Incluye en el reporte:

1. Nombre y rol de la cuenta.
2. Módulo y acción realizada (por ejemplo, “Registro de Asistencia → Guardar”).
3. Fecha y hora aproximada del problema.
4. Navegador o dispositivo y versión de la app.
5. Mensaje de error exacto o captura de pantalla.
6. Si es un problema de sincronización: estado del indicador y si había conexión.

**No incluyas** contraseñas, códigos 2FA, tokens de acceso ni datos personales
sensibles en capturas o mensajes de soporte.
