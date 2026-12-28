# Sistema de Gestión de Trámites RRHH

Aplicación interna del Hospital de Illapel para administrar procesos y documentos de Recursos Humanos sobre un núcleo transversal de trámites. Este README es el documento maestro del estado vigente del proyecto: describe lo que existe en el código actual, cómo ejecutarlo y qué capacidades siguen fuera de alcance.

## Índice

1. [Descripción general](#1-descripción-general)
2. [Stack tecnológico](#2-stack-tecnológico)
3. [Arquitectura general](#3-arquitectura-general)
4. [Estructura organizacional](#4-estructura-organizacional)
5. [Usuarios, roles y permisos](#5-usuarios-roles-y-permisos)
6. [Accesos operativos](#6-accesos-operativos)
7. [Personas y dotación](#7-personas-y-dotación)
8. [Núcleo de trámites](#8-núcleo-de-trámites)
9. [Expediente y archivos](#9-expediente-y-archivos)
10. [Módulo de Reemplazos](#10-módulo-de-reemplazos)
11. [Pantallas principales](#11-pantallas-principales)
12. [Estado actual del proyecto](#12-estado-actual-del-proyecto)
13. [Instalación desde cero](#13-instalación-desde-cero)
14. [Operación diaria](#14-operación-diaria)
15. [Base de datos](#15-base-de-datos)
16. [Pruebas y calidad](#16-pruebas-y-calidad)
17. [Storage y documentos](#17-storage-y-documentos)
18. [Solución de problemas frecuentes](#18-solución-de-problemas-frecuentes)
19. [Estructura relevante del repositorio](#19-estructura-relevante-del-repositorio)
20. [Convenciones para continuar desarrollando](#20-convenciones-para-continuar-desarrollando)
21. [Metodología NEXO y seguimiento](#21-metodología-nexo-y-seguimiento)

## 1. Descripción general

El sistema centraliza la tramitación administrativa de RRHH, mantiene trazabilidad de cada cambio y reutiliza capacidades comunes —autorización, estados, historial, expediente y generación documental— entre distintos procesos.

La arquitectura es un monolito modular Laravel. La tabla `tramites` es la raíz transversal y cada proceso agrega su propio detalle. **Solicitud de Reemplazo es el único proceso histórico desarrollado de extremo a extremo**: permite preparar un borrador, enviarlo a Gestión de Personas, revisarlo, generar su PDF, formalizarlo y crear la incorporación temporal del reemplazante en la dotación. Gestión de Ausencias permite crear y corregir solicitudes, enviarlas, obtener decisión de jefatura y validación de Gestión de Personas. Tras la aprobación, Gestión de Personas puede previsualizar y emitir el documento de ausencia, conservar sus versiones y registrar el seguimiento manual en DocDigital.

Permisos administrativos, feriados, licencias médicas, Horas Extraordinarias, SIRH y DocDigital no son módulos funcionales actuales. Sus menciones en documentos institucionales representan contexto o necesidades futuras, no comportamiento disponible en la aplicación.

### Visión NEXO Platform

**Transición de Reemplazos V2/V3:** el circuito V3.1 de Ausencias, Banco de Respaldos, Solicitudes, Asignaciones, Contrataciones, Documentación e Incorporación es su sustituto funcional aprobado. La retirada operativa del circuito anterior queda condicionada a completar y aceptar V3.1, incluida la resolución de DF060 y las operaciones dependientes. Durante la transición siguen disponibles sus solicitudes, rutas, permisos, documentos e historial. UI-03 mejora los módulos V3.1, Personas, Dotación y Administración mediante componentes visuales compartidos. La creación y los trámites V2/V3 permanecen disponibles; su interfaz específica conserva el tratamiento actual.

El responsable humano aprobó NEXO Platform como visión institucional y el monolito modular como arquitectura objetivo. NEXO RRHH continúa como primer módulo funcional y Reemplazos V3 conserva prioridad. La [arquitectura objetivo v0.1](docs/NEXO_PLATFORM_ARQUITECTURA_V0.1.md) registra dominios, decisiones y hoja de ruta; su aprobación no implementa Core, Workflow o Connect como módulos desacoplados, ni habilita SIRH o solicitudes de soporte informático. Este README sigue describiendo el comportamiento real, la instalación y la operación del repositorio.

La [especificación funcional NEXO RRHH V3.1](docs/NEXO_RRHH_ESPECIFICACION_FUNCIONAL_V3.1.md) consolida el objetivo futuro basado en ausencias, respaldos y contrataciones diferenciadas. Es la fuente canónica funcional de V3.1; sus fases futuras no modifican los flujos históricos V2/V3. Los cierres aceptados de V3.1-1B y V3.1-1C, con sus límites, constan en [continuidad](docs/CONTINUIDAD_GESTION_RRHH.md).

## 2. Stack tecnológico

Las versiones se obtienen de las imágenes Docker y los archivos de bloqueo vigentes:

| Componente | Versión o implementación actual |
|---|---|
| PHP | 8.3 FPM sobre Debian Bookworm |
| Laravel | 12.67.0 |
| MySQL | 8.4, `utf8mb4_unicode_ci` |
| Nginx | 1.28 Alpine |
| Composer | 2, incluido en la imagen de aplicación |
| Node.js | 22 Alpine |
| Blade | Motor de vistas del servidor |
| Tailwind CSS | 3.4.19 |
| Alpine.js | 3.16.3 |
| Vite | 7.3.6 |
| Laravel Vite Plugin | 2.1.0 |
| Spatie Laravel Permission | 8.3.0 |
| Dompdf para Laravel | 3.1.2 |
| PhpSpreadsheet | 2.4.7; instalada, sin flujo funcional activo en el código actual |
| PHPUnit | 11.5.56 |
| Laravel Pint | 1.24.1 |

Todo el entorno del proyecto se ejecuta con Docker Compose. PHP, Composer, Node, npm, MySQL y Nginx no deben instalarse directamente en Windows para trabajar con este repositorio. La aplicación y PHP usan la zona horaria `America/Santiago`.

## 3. Arquitectura general

Los dominios principales son:

- **Usuarios y seguridad:** autenticación por correo o RUT, cuentas activas, roles y permisos con Spatie.
- **Organización institucional:** árbol configurable de unidades y tipos de unidad.
- **Responsabilidades:** titularidades y subrogancias institucionales con vigencia.
- **Accesos operativos:** unidades sobre las que una cuenta puede operar, directamente o incluyendo descendientes.
- **Personas:** identidad institucional única por RUT.
- **Dotación:** vínculos laborales históricos entre personas y unidades.
- **Trámites:** raíz común, numeración, estado actual, transiciones e historial.
- **Expediente:** adjuntos privados, versiones, hash y descarga autorizada.
- **Reemplazos:** detalle funcional del proceso actualmente implementado.
- **Documentos generados:** plantilla lógica, PDF, snapshot y relación con el expediente.

Estas dimensiones son independientes:

```text
RBAC (rol/permisos)
        +
alcance funcional u operativo sobre unidades
        =
capacidad efectiva para una acción

dotación                      responsabilidad institucional
(dónde trabaja una persona)   (titular o subrogante de una unidad)
        ≠                                  ≠
acceso operativo              rol/permisos de la cuenta
```

Asignar un rol no concede por sí solo alcance sobre una unidad. Tener dotación tampoco crea automáticamente una cuenta, un rol ni un acceso operativo. Ser titular o subrogante puede aportar alcance funcional a Solicitudes de Reemplazo cuando la responsabilidad está vigente y permite aprobar, pero continúa siendo un concepto separado.

La lógica de negocio relevante vive en `app/Actions` y `app/Services`; la validación HTTP en Form Requests; la autorización en Policies y Gates; y los controladores coordinan esos componentes.

## 4. Estructura organizacional

`unidades_organizacionales` representa la institución mediante una lista de adyacencia:

- `parent_id` apunta a la unidad superior y es `null` para una raíz.
- Cada unidad tiene código estable, nombre, sigla opcional, tipo, orden y estado activo.
- `participa_en_aprobacion` identifica nodos utilizables por la resolución de responsables superiores; el flujo de aprobaciones jerárquicas todavía no está implementado.
- Los tipos configurables están en `tipos_unidad_organizacional`. El seeder incluye Dirección, Subdirección, Departamento, Área, Unidad, Servicio, Oficina y Otro.
- El servicio de estructura obtiene ancestros, descendientes, nivel y ruta legible.
- Un movimiento no puede convertir a la propia unidad o a uno de sus descendientes en su padre.
- La navegación por alcance descendiente considera solamente unidades activas.
- Las unidades usadas se desactivan en vez de eliminarse. El modelo impide eliminar una unidad que todavía tenga hijos.

`EstructuraOrganizacionalOficialSeeder` carga idempotentemente el árbol institucional conocido. `parent_id` determina la jerarquía; el tipo de unidad es descriptivo y no impone combinaciones rígidas padre-hijo.

### Responsabilidades institucionales

`unidad_responsables` registra una Persona como `TITULAR` o `SUBROGANTE` de una unidad durante un periodo inclusivo:

- admite fecha de término abierta;
- conserva creador, último editor y observación;
- rechaza solapamientos del mismo tipo en una unidad;
- una persona no puede mantener dos titularidades institucionales superpuestas;
- la titularidad exige dotación en la misma unidad durante todo su periodo;
- una responsabilidad iniciada conserva persona, unidad, tipo y fecha inicial;
- no se elimina físicamente: se cierra su vigencia;
- el responsable operativo vigente prioriza al subrogante sobre el titular;
- para actuar se requiere una cuenta asociada activa y, cuando corresponda, `puede_aprobar`.

El código puede resolver el primer responsable habilitado en unidades superiores y excluir a una persona para evitar autoasignaciones futuras. Esa infraestructura existe, pero todavía no hay un proceso de aprobación jerárquica que la consuma.

## 5. Usuarios, roles y permisos

Una `Persona` representa identidad; un `User` representa una cuenta de acceso. La asociación es opcional y uno a uno. Un administrador puede crear una cuenta para una persona, administrar su correo, restablecer su contraseña, activar o desactivar la cuenta y asignarle varios roles. No existe autorregistro público.

El login acepta correo o RUT y contraseña. El RUT se normaliza antes de autenticar, las cuentas inactivas no pueden ingresar y existe limitación de cinco intentos por clave de identificador/IP. Los usuarios pueden actualizar su perfil y contraseña.

### Roles sembrados

| Rol | Capacidades sembradas |
|---|---|
| `Administrador` | Recibe todos los permisos declarados, incluida administración, visibilidad global de trámites y dotación global. Su dashboard muestra resúmenes administrativos. |
| `Gestión de Personas` | Ve personas, dotación y responsabilidades; revisa Reemplazos, genera documentos, formaliza, administra adjuntos y posee `tramites.ver_todos` y `dotacion.ver_todas`. |
| `Solicitante` | Puede crear Reemplazos y adjuntos, ver trámites de sus unidades autorizadas, personas, estructura, responsabilidades y dotación dentro de su alcance. |
| `Jefatura` | Puede crear Reemplazos, cargar y descargar adjuntos, consultar estructura y dotación, y ver trámites de sus unidades autorizadas. El rol no la convierte por sí solo en responsable institucional. |
| `Funcionario` | No recibe permisos funcionales iniciales. Es una base para futuras capacidades personales. |

Los roles son administrables y un usuario puede tener más de uno. La autorización productiva debe depender de permisos, estado de cuenta y alcance; no del nombre del rol, salvo la selección visual del dashboard administrativo actual.

### Permisos relevantes

| Grupo | Permisos actuales |
|---|---|
| Administración | `admin.usuarios`, `admin.roles_permisos` |
| Trámites | `tramites.ver_unidades`, `tramites.ver_todos`, `tramites.crear` |
| Adjuntos | `tramites.adjuntos.cargar`, `tramites.adjuntos.descargar`, `tramites.adjuntos.anular` |
| Reemplazos | `reemplazos.crear`, `reemplazos.revisar`, `reemplazos.generar_documento`, `reemplazos.formalizar`, `reemplazos.anular`, `reemplazos.anular_enviadas` |
| Estructura | `estructura_organizacional.ver`, `estructura_organizacional.gestionar`, `tipos_unidad_organizacional.gestionar` |
| Responsabilidades | `responsabilidades.ver`, `responsabilidades.gestionar` |
| Accesos operativos | `accesos_operativos.ver`, `accesos_operativos.gestionar` |
| Dotación | `dotacion.ver`, `dotacion.ver_todas`, `dotacion.gestionar` |
| Calidades contractuales | `calidades_contractuales.ver`, `calidades_contractuales.gestionar` |
| Personas | `personas.ver`, `personas.gestionar` |

`tramites.ver_todos` omite el filtro por unidad para ver trámites y, combinado con el permiso funcional correspondiente, también permite revisar, generar o formalizar Reemplazos sin un acceso operativo específico. Actualmente lo reciben Administrador y Gestión de Personas. `dotacion.ver_todas` cumple el propósito global equivalente para dotación.

## 6. Accesos operativos

`user_unidad_accesos` concede alcance operativo a una cuenta activa asociada a una Persona. Cada registro conserva unidad, periodo inclusivo, alcance, observación y auditoría.

Los alcances admitidos son:

- `SOLO_UNIDAD`: incluye únicamente la unidad asignada.
- `UNIDAD_Y_DESCENDIENTES`: incluye la unidad y todos sus descendientes activos según el árbol actual.

Los accesos equivalentes no pueden superponerse. Una asignación ya iniciada conserva usuario, unidad, alcance y fecha inicial; se finaliza estableciendo `vigente_hasta` y no se reabre desde la edición general.

El alcance descendiente se resuelve dinámicamente: mover una unidad dentro del árbol cambia qué descendientes cubre un acceso, sin reescribir su registro histórico.

Un acceso operativo no concede permisos. Para actuar normalmente deben coincidir:

1. cuenta activa;
2. permiso Spatie para la operación;
3. unidad incluida en el alcance vigente.

Para crear y editar Solicitudes de Reemplazo, el alcance funcional es la unión de los accesos operativos y las responsabilidades titular/subrogante vigentes con `puede_aprobar`. Este alcance no equivale a dotación ni crea una jefatura.

## 7. Personas y dotación

### Personas

`personas` mantiene una identidad única por RUT normalizado, nombres, apellidos y estado activo. Las búsquedas admiten RUT o componentes del nombre. Una Persona puede existir sin cuenta y puede aparecer en dotación, responsabilidades o Reemplazos.

La cuenta asociada, si existe, conserva además correo único, contraseña, roles, estado activo y último acceso. El RUT también se normaliza al guardarlo en `users`.

### Dotación histórica

`persona_unidad_vinculos` registra hechos laborales con:

- persona y unidad;
- estamento;
- profesión opcional y compatible con el estamento;
- calidad contractual;
- cargo o función y su valor normalizado;
- grado E.U.S. numérico opcional;
- vigencia inclusiva desde/hasta;
- origen `MANUAL`, `IMPORTACION` o `DOCUMENTO_FIRMADO`;
- trámite de origen cuando corresponde;
- actor creador y último editor.

El estado `FUTURO`, `VIGENTE` o `FINALIZADO` se calcula desde las fechas; no es un campo mutable. Los vínculos no se eliminan físicamente.

Se admiten vínculos simultáneos cuando representan hechos laborales diferentes. Se rechaza la superposición de un vínculo equivalente, definido por persona, unidad, calidad contractual y cargo normalizado. Una vez iniciado, sus datos laborales se preservan: para cambiar identidad laboral debe cerrarse y crearse uno nuevo. Tampoco se puede acortar un vínculo si deja una titularidad institucional fuera de la cobertura laboral.

### Formas de alta

- **Manual:** la Policy actual reserva la gestión a una cuenta activa con rol `Administrador` y permiso `dotacion.gestionar`. La misma operación puede crear coordinadamente una responsabilidad titular o subrogante.
- **Desde Reemplazo formalizado:** el flujo interno crea un vínculo con origen `DOCUMENTO_FIRMADO`, usando el reemplazante, la unidad, los antecedentes laborales formalizados y el periodo efectivo de cobertura. Este origen está reservado al proceso y no puede seleccionarse manualmente.

Los vínculos nacidos de una formalización no se editan desde la pantalla general de Dotación. El campo `origen_tramite_id` es único y hace idempotente el alta por trámite.

## 8. Núcleo de trámites

`tramites` es la raíz física de los procesos. Cada registro contiene:

- `public_id`: ULID usado también como clave pública de ruta;
- `codigo`: correlativo anual con formato generado por `tramite_secuencias`;
- tipo de trámite;
- estado actual;
- unidad organizacional;
- usuario creador;
- fechas de envío y finalización.

Los tipos están en `tipos_tramite`; los estados en `estados_tramite`; y las acciones permitidas en `transiciones_estado`. Una transición configura origen, destino, código de acción, permiso requerido, obligatoriedad de observación y estado activo.

`TransicionarTramite` es la única vía productiva para cambiar el estado de un trámite existente. La operación:

1. abre una transacción y bloquea el trámite;
2. encuentra una transición activa válida para su tipo y estado;
3. valida el permiso configurado;
4. exige observación cuando corresponde;
5. ejecuta los guards de dominio registrados;
6. cambia el estado y las marcas temporales aplicables;
7. agrega un evento a `tramite_historial`.

El historial almacena actor, acción, estados de origen/destino, observación, metadata y fecha. El modelo prohíbe actualizar o eliminar eventos desde la aplicación.

La visibilidad combina cuenta activa, permisos y alcance. `tramites.ver_todos` da visibilidad global. Sin ese permiso, los Reemplazos se filtran por las unidades que el usuario puede operar según acceso o responsabilidad vigente y por los permisos funcionales que posea.

## 9. Expediente y archivos

Los adjuntos viven en `storage/app/private`, nunca en `public/storage`. Se entregan exclusivamente a través de controladores que comprueban permiso, visibilidad del trámite y pertenencia del archivo.

Cada `tramite_adjuntos` registra:

- nombre original saneado;
- nombre físico ULID;
- ruta privada única;
- MIME real;
- tamaño en bytes;
- SHA-256;
- usuario y fecha de carga;
- tipo documental y persona opcionales;
- versión y adjunto reemplazado;
- estado `ACTIVO`, `REEMPLAZADO` o `ANULADO`.

Una corrección crea una nueva versión y marca la anterior como reemplazada. La anulación es lógica; el modelo impide eliminar físicamente el registro desde la aplicación. Carga, versionado y anulación generan eventos en el historial del trámite.

Los adjuntos generales aceptan PDF, DOC, DOCX, XLS, XLSX, CSV, JPG y PNG hasta 10 MiB, con comprobación adicional del MIME real. Los PDF pueden visualizarse en línea; los demás formatos se descargan. El contenido nunca se ejecuta ni interpreta. Actualmente no existe análisis antivirus.

## 10. Módulo de Reemplazos

### Contexto común de solicitud de contrato (Fase 2 V3)

Las solicitudes nuevas del formulario V3 crean `solicitudes_contrato` con modalidad `TRANSITORIA`, unidad solicitante, unidad origen y unidad destino elegidas por separado. `PERMANENTE` está representada en el enum y la tabla, sin ruta ni workflow. `tramites.created_by` sigue siendo el registrador real. La autoridad de la solicitud se obtiene de responsabilidades vigentes de la unidad solicitante, no del registrador ni de campos enviados por el formulario. P1b exige acceso operativo vigente a la **unidad solicitante** y el permiso `reemplazos.crear`; origen y destino deben estar activos, pero no requieren acceso operativo del Solicitante. Elegirlos no concede acceso administrativo sobre ellos. `tramites.ver_todos` solo da visibilidad; las acciones de revisión, generación y formalización en V2/V3 requieren alcance operativo o el permiso funcional `reemplazos.alcance_global`.

Para el acto de registro se admiten `TITULAR` y `SUBROGANTE`. Si las responsabilidades vigentes identifican a una sola Persona, esa Persona se guarda como autoridad, aunque no tenga cuenta. Cuando hay una única responsabilidad, se conserva su ID; si la misma Persona figura en ambas, el ID de responsabilidad queda nulo y el historial conserva ambos IDs sin escoger prioridad. Si no hay autoridad vigente o las responsabilidades apuntan a personas distintas, se informa un error controlado. La precedencia institucional entre titular y subrogante para este acto continúa por confirmar.

La validación reutilizada de V2 para `funcionario_id` exige una Persona activa con vínculo de dotación vigente **en la unidad origen, en la fecha inicial del periodo origen**. Esto comprueba el vínculo que V2 conoce; no afirma que unidad solicitante y destino sean iguales al origen ni establece una semántica institucional adicional de dotación. El PDF V2 identifica al creador como remitente y usa una sola unidad. Por esa razón, la generación de ese PDF se bloquea para solicitudes con contexto V3 hasta definir la autoridad documental aplicable; las solicitudes V2 anteriores siguen usando su flujo documental vigente.

Solo los trámites V2 históricos, identificados por la ausencia de fila `solicitudes_contrato`, conservan la edición y el envío con `unidad_organizacional_id`. Toda creación nueva exige las tres unidades V3; los parámetros legacy no pueden crear un trámite nuevo ni convertir una solicitud V3 en V2. No se deducen retrospectivamente solicitante, autoridad, origen ni destino ni se ejecuta un backfill. La generación documental y formalización V3, las operaciones posteriores sobre respaldos y la contratación permanente quedan para fases posteriores.

La Fase 3A V3 agrega únicamente las tablas y modelos de respaldos transitorios versionados, afectaciones y reservas históricas. No activa aún compromiso, reserva o liberación automática en los flujos de Reemplazos. El diseño y sus límites se describen en [`docs/FASE_3A_RESPALDOS_TRANSITORIOS.md`](docs/FASE_3A_RESPALDOS_TRANSITORIOS.md).

La Fase 3B V3 incorpora servicios internos de validación de períodos inclusivos y escrituras estructurales protegidas con transacciones y bloqueos por persona. Todavía no los conecta a los flujos administrativos. Su contrato de concurrencia y pruebas se documentan en [`docs/FASE_3B_PERIODOS_CONCURRENCIA.md`](docs/FASE_3B_PERIODOS_CONCURRENCIA.md).

La Fase 3C.1B V3 integra el alta de respaldo en borrador, envío e inicio de revisión con o sin candidato, y aprobación pública mediante el caso de uso transaccional. Solo al aprobar se compromete el respaldo y, si hay candidato, se crea su reserva; el estado final es `LISTA_GENERAR_DOCUMENTO`. La generación documental V3 está bloqueada en interfaz, policy, servicio y transición; V2 conserva su flujo. Véase [`docs/FASE_3C1_APROBACION_TRANSITORIA.md`](docs/FASE_3C1_APROBACION_TRANSITORIA.md).

Cada Solicitud de Reemplazo tiene un único detalle `tramite_reemplazos` y, como máximo, un reemplazante. La unidad del trámite raíz conserva el contexto principal V2 y representa la unidad solicitante cuando existe `solicitudes_contrato`.

Los tipos sembrados actualmente son `LICENCIA_MEDICA`, `PERMISO`, `LICENCIA_MATERNAL` y `CARGO_VACANTE`. Son motivos del Reemplazo; no constituyen un módulo independiente de ausencias o licencias.

### Creación y borrador

Crear V3 requiere rol `Solicitante`, permiso `reemplazos.crear`, cuenta activa y acceso operativo vigente a la unidad solicitante. La edición y el envío de trámites V2 históricos conservan el alcance funcional sobre su unidad. El borrador se crea transaccionalmente con ULID, código correlativo, estado `BORRADOR`, detalle 1:1 e historial inicial.

El borrador es progresivo. Puede dejar pendientes funcionario, tipo, reemplazante, antecedentes laborales propuestos, periodos y justificación, siempre que los datos parciales informados sean internamente consistentes. Una vez persistido admite adjuntos.

El funcionario se elige entre Personas activas con dotación vigente en la unidad V2 o en la unidad origen V3 en la fecha inicial. El reemplazante puede ser una Persona existente o registrarse por RUT y nombre desde el formulario; esto no le crea cuenta, acceso ni vínculo de dotación.

El borrador puede editarse en `BORRADOR` y `DEVUELTA_PARA_CORRECCION`. Otro Solicitante con permiso y alcance sobre la misma unidad solicitante puede continuarlo, corregirlo y reenviarlo; el creador no determina el acceso. La unidad solicitante puede cambiar durante `BORRADOR`, con nueva validación de alcance y autoridad, y queda fija desde el primer envío, incluso tras una devolución. Origen y destino se vuelven a validar como unidades activas; cambiar origen vuelve a validar la dotación del funcionario.

El formulario V3 agrupa antecedentes de la solicitud, datos del reemplazante y documentos adjuntos. La unidad origen se elige como unidad de dotación del funcionario y se mantiene explícita; la unidad destino funcional se indica con los datos del reemplazante. No se igualan automáticamente con la unidad solicitante. La búsqueda de funcionarios filtra por unidad origen, fecha y texto, y limita a 30 los resultados iniciales y los de cada consulta. La persona reemplazante registrada se elige mediante un autocompletado por RUT, nombres o apellidos que muestra la unidad vigente, sin restringirla a la dotación solicitante. El alta de una persona nueva rechaza un RUT duplicado y no crea cuenta ni dotación. Los adjuntos reutilizan almacenamiento privado, descarga autorizada, versionado y anulación lógica.

### Periodos y cobertura

La solicitud distingue cuatro fechas:

- **Periodo total del funcionario ausente:** `fecha_funcionario_desde` a `fecha_funcionario_hasta`.
- **Periodo efectivo del reemplazante:** `fecha_reemplazante_desde` a `fecha_reemplazante_hasta`.

Ambos periodos son inclusivos. El periodo efectivo debe quedar completamente contenido en el periodo total. Puede cubrir todos los días o solo una parte; el modelo calcula días totales, cubiertos y sin cobertura. Los días restantes no se asignan automáticamente a otra persona.

### Validaciones reales

Al guardar un borrador se comprueba, según los campos presentes:

- unidad solicitante activa y autorizada; origen y destino V3 activos;
- funcionario activo y con dotación en la unidad al inicio;
- tipo de reemplazo activo;
- pares de fechas completos y ordenados;
- periodo del reemplazante contenido en el del funcionario;
- funcionario y reemplazante distintos;
- profesión compatible con el estamento;
- ausencia de otro Reemplazo activo superpuesto para el mismo funcionario.

Para enviar o reenviar V2 también son obligatorios:

- unidad y funcionario;
- tipo de reemplazo;
- reemplazante;
- estamento y calidad contractual propuestos del reemplazante;
- cargo o función del reemplazante;
- los dos periodos completos;
- justificación.

En V3 transitoria, el funcionario, el tipo, el período origen, la justificación, el contexto de tres unidades y un respaldo transitorio apto son obligatorios. El candidato puede faltar; si se informa, se exigen sus antecedentes laborales y período efectivo. El respaldo se registra desde el borrador antes de enviar y no se compromete hasta aprobar.

La profesión del reemplazante sigue siendo opcional. Los estados que bloquean superposición son `BORRADOR`, `ENVIADA_GESTION_PERSONAS`, `EN_REVISION`, `DEVUELTA_PARA_CORRECCION` y `LISTA_GENERAR_DOCUMENTO`.

El guard contiene compatibilidad futura con una tabla `requisitos_documentales`, pero ninguna migración actual crea esa tabla. Por tanto, hoy no hay una matriz efectiva de documentos obligatorios por tipo de Reemplazo.

### Flujo vigente

```text
BORRADOR
   │ ENVIAR_A_GESTION_PERSONAS
   ▼
ENVIADA_GESTION_PERSONAS
   │ INICIAR_REVISION
   ▼
EN_REVISION
   ├── DEVOLVER_PARA_CORRECCION ──► DEVUELTA_PARA_CORRECCION
   │                                      │
   │                         REENVIAR_A_GESTION_PERSONAS
   │                                      │
   │                                      └──► ENVIADA_GESTION_PERSONAS
   │
   └── APROBAR_ANTECEDENTES ─────► LISTA_GENERAR_DOCUMENTO
                                             │ GENERAR_DOCUMENTO
                                             ▼
                                     DOCUMENTO_GENERADO
                                             │ FORMALIZAR_REEMPLAZO
                                             ▼
                                         FORMALIZADA
```

| Acción | Permiso requerido | Regla principal |
|---|---|---|
| Enviar o reenviar | `reemplazos.crear` | Datos completos, alcance sobre la unidad y validaciones de envío. |
| Iniciar revisión | `reemplazos.revisar` | Solicitud enviada y alcance operativo, salvo visibilidad global. |
| Devolver | `reemplazos.revisar` | Requiere una observación. Conserva datos y adjuntos. |
| Aprobar antecedentes | `reemplazos.revisar` | Exige revisión administrativa completa. |
| Generar documento | `reemplazos.generar_documento` | Solo desde `LISTA_GENERAR_DOCUMENTO`. |
| Formalizar | `reemplazos.formalizar` | Solo desde `DOCUMENTO_GENERADO`, con documento generado vigente. |

`reemplazos.alcance_global` reemplaza el requisito de acceso específico para revisión, generación y formalización. De lo contrario se necesita acceso operativo vigente a la unidad solicitante V3 o a la unidad del trámite V2. `tramites.ver_todos` solo concede visibilidad.

### Gestión de Personas

La bandeja presenta trámites activos y finalizados, con búsqueda por código o personas y filtros de estado/unidad. Un usuario con `reemplazos.revisar` puede:

- iniciar la revisión;
- guardar progresivamente grado E.U.S. numérico entre 1 y 99;
- seleccionar una clasificación de área activa;
- registrar si cumple normativa;
- agregar una observación administrativa;
- devolver con observación obligatoria;
- aprobar los antecedentes.

La aprobación exige grado, clasificación y una selección explícita de cumplimiento normativo. Se conserva quién revisó y cuándo.

En solicitudes transitorias V3 con candidato, Gestión de Personas puede corregir estamento, profesión, calidad contractual y cargo o función durante `EN_REVISION`, sin devolver la solicitud. Cada cambio exige motivo y genera un evento inmutable con valores anteriores y nuevos, actor y fecha; el historial sigue visible después de la aprobación. La corrección no modifica la Persona ni la Dotación y está bloqueada fuera de revisión. El flujo V2 conserva su comportamiento anterior.

### Documento generado

Desde `LISTA_GENERAR_DOCUMENTO`, Dompdf renderiza la plantilla Blade activa `REEMPLAZO_SOLICITUD_PDF` en tamaño A4. La primera y única generación actualmente soportada:

- crea un PDF privado con nombre físico ULID;
- calcula SHA-256 y tamaño;
- crea un `TramiteAdjunto` activo;
- crea `DocumentoGenerado` versión 1 y estado `VIGENTE`;
- transiciona a `DOCUMENTO_GENERADO` mediante el motor central.

El documento conserva en `metadata` un snapshot con versión/hash de plantilla, trámite, unidad, creador, funcionario y su vínculo laboral, reemplazante y antecedentes propuestos, ambos periodos, tipo, justificación, cálculo de cobertura y revisión administrativa. Cambios posteriores en personas o catálogos no alteran ese contexto emitido.

Si falla la operación, la transacción revierte los registros y el archivo escrito se elimina. No existe regeneración ni una versión posterior del documento generado.

### Formalización

La formalización actual es un **registro administrativo manual**, no una firma electrónica ni una integración con DocDigital. Registra una única `reemplazo_formalizaciones` por trámite con:

- documento generado vigente;
- antecedentes laborales del reemplazante;
- grado E.U.S. de la revisión;
- identificador externo opcional;
- observación opcional;
- actor y fecha de formalización;
- respaldo final opcional en PDF, DOC, DOCX, JPG o PNG, hasta 10 MiB.

Para solicitudes nuevas se usan los antecedentes laborales propuestos en el borrador. El formulario admite ingreso manual de esos datos solamente para registros legados que no los tengan.

La operación bloquea el trámite y ejecuta en una misma transacción la formalización, el adjunto opcional, el alta de dotación y la transición a `FORMALIZADA`. Ante un fallo se revierten los registros y se elimina el archivo recién escrito.

### Alta automática en dotación

La formalización incorpora al **reemplazante**, no al funcionario ausente, en la unidad del trámite y exactamente durante su periodo efectivo. Usa el estamento, profesión opcional, calidad contractual, cargo y grado formalizados.

El vínculo se crea con origen técnico `DOCUMENTO_FIRMADO` y referencia al trámite. Este nombre de origen expresa que el flujo recibió una evidencia administrativa; el sistema no verifica criptográficamente una firma.

La creación es idempotente: si ya existe un vínculo con `origen_tramite_id` para ese trámite se devuelve el mismo, y las restricciones únicas impiden duplicar tanto la formalización como el alta. Si existe una formalización pero falta su vínculo, se informa una inconsistencia en vez de crear silenciosamente otra realidad.

### Anulaciones TRANSITORIAS V3 (Fase 3C.2A)

Antes del documento se puede anular una solicitud V3 mediante ANULAR_SOLICITUD
hacia ANULADA terminal. Libera afectación y reserva en una transacción y conserva
historial, motivo, actor y fecha. Antes del primer envío actúa el operador con
permiso y alcance; después, Gestión de Personas con reemplazos.anular_enviadas.
El envío se determina por historial persistente. Las peticiones no cambian estado
ni liberan compromisos y se muestran en el expediente y la bandeja de revisión.
Un respaldo liberado puede seleccionarse en otra solicitud compatible y genera
una afectación nueva. V2 conserva su flujo y no admite esta operación.
La generación documental V3 y la anulación formal posterior al documento siguen
pendientes. Catálogo, permisos, instalación y pruebas se describen en
[FASE_3C2A_ANULACIONES_LIBERACIONES.md](docs/FASE_3C2A_ANULACIONES_LIBERACIONES.md).

## 11. Pantallas principales

UI-03 fue aceptada funcionalmente con 10/10 criterios conformes. El sistema visual compartido se aplica a los módulos V3.1, Personas, Dotación y Administración. UX-DOC-01 quedó cerrada dentro de UX-04 mediante un expediente documental basado en las relaciones y autorizaciones existentes.

La revisión integral V3.1 fue aceptada con 9/9 criterios conformes tras completar el recorrido desde Ausencias hasta Documentación contractual. RI-FIX01 conecta la consulta de respaldos recibidos con la contratación existente o su inicio, y lleva esa continuidad a las tareas autorizadas y al Dashboard sin crear trámites o reservas duplicados ni ampliar permisos. El incremento fue validado con 558 pruebas SQLite y 4.092 aserciones, Pint conforme en 354 archivos, compilación Vite y `git diff --check` conformes. La contratación no se ejecutó como parte de la preparación de DEV; el escenario quedó disponible para que continúe el usuario. En ese cierre seguía pendiente DF-060, resuelta para el incremento contractual descrito más adelante.

UX-04 — Experiencia y continuidad operativa, FIX01 y ajuste visual final quedaron aceptados por Carlos con **8/8 criterios funcionales y 3/3 visuales conformes**, sin observaciones pendientes de aceptación. Muestra etapas, responsables, acciones y relaciones autorizadas. UX-DOC-01 organiza el expediente documental por trámite y diferencia versiones vigentes, históricas, seguimiento y firma declarada. DF-067, aprobada por Carlos, habilita la consulta y descarga del memorándum vigente y de su evidencia de firma declarada para solicitantes con permiso específico y alcance operativo sobre la unidad receptora. Las versiones anteriores y evidencias internas permanecen reservadas a Gestión de Personas. Los componentes Blade compartidos de etapa, acceso contextual y acción documental distinguen navegación, visualización y descarga. La evidencia consolidada incluye 561 pruebas SQLite, 4.190 aserciones y una regresión focalizada visual posterior de 98 pruebas y 1.068 aserciones, Pint en 356 archivos, Vite y diff conformes. En ese cierre todavía no se había aprobado la regla de formalización. Véase DF-060 para la decisión vigente.

UI-01, aceptada funcionalmente el 22-12-2026, incorpora en DEV una barra lateral única, colapsable en escritorio y adaptable a móvil, con identidad institucional, sección activa y destinos filtrados por permisos efectivos. La verificación posterior alineó el destino de Dotación con su Policy de alcance por unidad y comprobó por HTTP los enlaces de perfiles simples y de roles múltiples. UI-02, aceptada funcionalmente con 9/9 criterios conformes, incorpora un Dashboard integrado con dos indicadores, hasta cinco registros por sección y bandejas de tareas y seguimiento filtrables y paginadas. La evaluación de rendimiento con volúmenes mayores de Ausencias permanece pendiente. Reemplazos V2/V3 conserva sus rutas durante la transición. DF060 continúa pendiente.

- **Login y perfil:** acceso por correo/RUT, recuperación y actualización de credenciales.
- **Dashboard y centro de trabajo:** resumen integrado de tareas autorizadas y seguimiento, accesos rápidos, bandejas filtrables y paginadas según permisos y alcance funcional por proceso.
- **Mis trámites:** trámites abiertos de las unidades autorizadas y solicitudes que requieren atención.
- **Reemplazos:** creación, edición, detalle, adjuntos y reenvío de solicitudes devueltas.
- **Ausencias:** borradores, correcciones, envío, revisión de jefatura y Gestión de Personas, historial y resumen jerárquico limitado por permisos.
- **Gestión de Personas:** bandeja de revisión, revisión administrativa, documento y formalización.
- **Dotación:** listado por alcance, filtros, clasificación institucional, resumen de Reemplazos, altas, continuidad, edición, cierre y ficha por persona.
- **Personas y cuentas:** listado, ficha consolidada, identidad, dotación, responsabilidades, cuenta, roles y accesos.
- **Estructura:** listado jerárquico, organigrama, unidades y tipos organizacionales.
- **Administración:** usuarios, roles/permisos, responsabilidades, accesos operativos y calidades contractuales.

La disponibilidad final de cada pantalla y acción depende de permisos y alcance; la presencia de una ruta no reemplaza la autorización del backend.

## 12. Estado actual del proyecto

### Implementado

- Autenticación por correo o RUT, cuentas activas y administración de credenciales.
- Roles y permisos administrables mediante Spatie.
- Personas únicas por RUT y asociación opcional con una cuenta.
- Árbol organizacional, organigrama, tipos y estructura institucional sembrada.
- Responsabilidades titular/subrogante con vigencia.
- Accesos operativos por unidad o unidad con descendientes.
- Dotación histórica, altas manuales y consulta por alcance.
- Núcleo transversal de trámites, correlativo anual, estados, transiciones e historial.
- Expediente privado con hash, versiones, descarga, visualización PDF y anulación lógica.
- Solicitud de Reemplazo completa desde borrador hasta formalización.
- Revisión administrativa y bandeja de Gestión de Personas.
- Generación de PDF con plantilla y snapshot.
- Alta idempotente del reemplazante en dotación al formalizar.
- Dashboards diferenciados y administración de catálogos actuales.
- Gestión de Ausencias V3.1-1B: borradores con consulta y edición autorizadas, resumen operativo jerárquico y selector de dotación vigente con búsqueda y paginación. V3.1-1C, FIX01 y FIX02 aceptados: envío ordinario a jefatura competente o envío directo a Gestión de Personas con referencia previa; resolución dinámica de titular, subrogante o superior; decisiones y observaciones en historial, devolución, correcciones y reenvío transaccional. La revisión muestra antecedentes autorizados y mensajes de confirmación sin ampliar el acceso al expediente. V3.1-1D incorpora bandejas, Dashboard, filtros y consulta histórica de Ausencias conforme a DF-036/DF-037. La Fase 1 quedó aceptada funcionalmente el 15-12-2026 con observaciones visuales diferidas. La última validación técnica aceptada de FIX02 registró **501 pruebas, 3.496 aserciones, cero fallos** en SQLite `:memory:` y **292 archivos conformes con Pint**. FIX01 redujo de 6.079 a 85 consultas SQL para 1.000 solicitudes ficticias de jefatura en SQLite. FIX02 está instalado en DEMO permanente; el rediseño global del Dashboard y UX-1D-01 siguen pendientes como deuda de experiencia de usuario.
- Banco de Respaldos V3.1 Fase 2: registro desde ausencia aprobada o propuesta externa, autorización competente, correcciones versionadas, evidencia privada, historial y filtros. La validación técnica MYSQL-QA-03 fue favorable y Carlos lo aceptó funcionalmente con la observación visual UX-F2-01. Está habilitado en DEV; DEMO no se actualizó. Las solicitudes y asignaciones se incorporaron en Fase 3, y la reserva contractual y contratación en Fase 4; el consumo se incorporó posteriormente con DF-060.
- Solicitudes y asignaciones V3.1 Fase 3 y FIX01: aceptadas técnica y funcionalmente el 17-12-2026. Permiten crear y enviar solicitudes por unidad autorizada, cubrir parcialmente o por completo con respaldos indivisibles, asignar directamente desde Gestión de Personas, liberar con motivo y consultar lo recibido con datos mínimos. FIX01 excluye `SOLICITUD_RESPALDO` de bandejas, filtros, contadores, dashboard, detalle y adjuntos genéricos; `tramites.ver_todos` no concede acceso funcional. RH01–RH04 tuvieron 10/10 comprobaciones humanas conformes. La validación independiente registró 526 pruebas SQLite con 3.674 aserciones, 3 pruebas MySQL Fase 3 con 77 aserciones, 323 archivos conformes con Pint y `git diff --check` sin errores. DEV quedó habilitado tras respaldo restaurado en QA, migración incremental y seeders necesarios; DEMO no se actualizó. El consumo quedó fuera de ese incremento.
- Contratos y reservas V3.1 Fase 4: aceptados por Carlos tras RH01–RH04 y FIX01–FIX03. El borrador reserva el respaldo completo; el servicio receptor registra condiciones y confirma un candidato registrado o nuevo, creando su reserva de período. Gestión de Personas devuelve, revisa, aprueba para documento o cancela decidiendo si mantiene o libera la asignación. `/contratos-respaldo` es la ruta funcional propia. FIX03 amplía antecedentes e historial de revisión, aclara las opciones de cancelación y corrige el selector de profesiones al cambiar estamento. La validación final registró 538 pruebas SQLite aprobadas con 3.763 aserciones, 337 archivos conformes con Pint y `git diff --check` sin errores. DEV conserva `TR-2026-000015` aprobado con asignación y reservas activas; DEMO no se actualizó.

### No implementado o pendiente

- Rectificaciones, recuperación excepcional del respaldo y procedimiento administrativo posterior a la no presentación (DF-029).
- Solicitudes de permisos administrativos y feriados por funcionarios.
- Registro y validación funcional de licencias médicas.
- Flujo jerárquico transversal para otros procesos; Ausencias ya resuelve su jefatura competente y bloquea la decisión sobre la propia ausencia.
- Constancia o integración con SIRH.
- Proceso de Horas Extraordinarias.
- Integración con DocDigital.
- Firma o visación electrónica.
- OCR o extracción automática de documentos.
- Antivirus de adjuntos.
- Configuración efectiva de documentos obligatorios para Reemplazos.
- Regeneración/versionado posterior del PDF generado.
- Desformalización o corrección transaccional posterior a una formalización.
- Notificaciones internas y hardening operativo de producción.
- Validación productiva integral en MySQL 8.4, pruebas históricas de concurrencia MySQL ajenas a MYSQL-QA-03 cuando corresponda, rendimiento integral del Dashboard, pantalla 403 institucional, accesibilidad avanzada y observaciones históricas de pruebas y UX V3. La publicación remota sigue pendiente por autenticación GitHub. La aceptación funcional de Fase 1 y su actualización en DEMO no certifican preparación para producción. DF-038–DF-041 son propuestas diferidas, sin aprobación funcional individual ni autorización de implementación.

Las fuentes institucionales conservadas en `docs/` contienen antecedentes externos y plantillas de referencia. No deben interpretarse como evidencia de que sus procesos estén implementados.

## 13. Instalación desde cero

### Requisitos

- Windows con WSL2 y una distribución Ubuntu, o Linux equivalente.
- Git dentro de la distribución de trabajo.
- Docker Desktop con integración WSL habilitada para Ubuntu, o Docker Engine con Compose en Linux.
- Docker Compose v2 (`docker compose`).
- Puertos locales 8080, 3306 y 5173 disponibles, o valores alternativos en `.env`.

No trabaje dentro de la distribución `docker-desktop`; abra el repositorio desde Ubuntu.

### Clonar

```bash
git clone https://github.com/1CarlosFerreira/gestion-rrhh.git
cd gestion-rrhh
```

Seleccione la rama requerida si no es la rama predeterminada:

```bash
git switch feature/v2-base-limpia
```

### Variables de entorno

```bash
cp .env.example .env
```

Los valores de `.env.example` son únicamente de desarrollo. Revise al menos:

- `APP_URL` y `APP_PORT`;
- `APP_TIMEZONE=America/Santiago`;
- `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`;
- `DB_PORT_FORWARD` si el puerto 3306 está ocupado;
- `VITE_PORT` y, si el navegador usa otro host, `VITE_DEV_SERVER_URL`.

No agregue secretos reales al repositorio.

### Construir y levantar

```bash
docker compose config
docker compose up -d --build
docker compose ps
```

El servicio `app`, mediante `docker/php/entrypoint.sh`, realiza automáticamente en el primer arranque:

- creación de los directorios de `storage` y `bootstrap/cache`;
- copia de `.env.example` si `.env` no existe;
- `composer install` si falta `vendor/autoload.php`;
- generación de `APP_KEY` si está vacío.

El servicio `node` ejecuta `npm install && npm run dev`. El servicio `app` espera a que MySQL esté saludable antes de iniciar.

### Preparar Laravel y la base

Una vez que los contenedores estén activos:

```bash
docker compose exec app php artisan migrate --seed
```

Si se prefieren pasos separados:

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
```

No es necesario ejecutar manualmente `composer install` ni `key:generate` después de un primer arranque exitoso. Si necesita repetirlos deliberadamente:

```bash
docker compose exec app composer install
docker compose exec app php artisan key:generate
```

### Frontend

El modo de desarrollo queda activo con `docker compose up -d` porque el servicio `node` ejecuta Vite. Para instalar o actualizar dependencias explícitamente y compilar assets:

```bash
docker compose run --rm node npm install
docker compose run --rm node npm run build
```

### Acceso local

Con `.env.example`:

- Aplicación: <http://localhost:8080>
- Vite: <http://localhost:5173>
- Nginx es el único punto de entrada HTTP de la aplicación.

### Credencial inicial de desarrollo

`AdminUserSeeder` crea exclusivamente para desarrollo:

```text
Usuario: admin@example.test
RUT: 11111111-1
Contraseña: password
```

La cuenta y la Persona son ficticias. No use estas credenciales ni estos valores en producción. El seeder actual no crea una cuenta de jefatura o solicitante.

### Permisos de archivos en WSL2

El entrypoint prepara `storage` y `bootstrap/cache` con propietario `www-data`, directorios `775` y archivos `664`; no use `chmod 777`. Si un volumen antiguo conserva permisos incorrectos:

```bash
docker compose exec app chown -R www-data:www-data storage bootstrap/cache
docker compose exec app find storage bootstrap/cache -type d -exec chmod 775 {} \;
docker compose exec app find storage bootstrap/cache -type f -exec chmod 664 {} \;
```

Después reinicie la aplicación:

```bash
docker compose restart app nginx
```

## 14. Operación diaria

```bash
# Levantar servicios
docker compose up -d

# Reconstruir imágenes cuando cambie Dockerfile o dependencias del sistema
docker compose up -d --build

# Detener servicios sin eliminar datos
docker compose down

# Estado y logs
docker compose ps
docker compose logs -f
docker compose logs -f app nginx db node

# Artisan y Composer
docker compose exec app php artisan about
docker compose exec app php artisan migrate:status
docker compose exec app composer install

# Shells de diagnóstico
docker compose exec app sh
docker compose exec node sh
```

Para ejecutar otro comando Artisan use siempre:

```bash
docker compose exec app php artisan <comando>
```

Para npm, use el contenedor Node:

```bash
docker compose run --rm node npm <comando>
```

## 15. Base de datos

La base usa MySQL 8.4 en el servicio `db`, con `utf8mb4` y `utf8mb4_unicode_ci`. Laravel se conecta dentro de Compose mediante `DB_HOST=db`; el puerto publicado en el host se controla con `DB_PORT_FORWARD`.

El nombre, usuario y contraseña provienen de `.env`. Los valores predeterminados son locales y no son credenciales de producción.

Las migraciones están en `database/migrations` y los seeders idempotentes en `database/seeders`. `DatabaseSeeder` carga permisos/roles, catálogos, estructura institucional, flujo de Reemplazos, tipos documentales, plantilla PDF y administrador de desarrollo.

El conjunto ficticio para probar dotación y solicitudes transitorias V3 se carga por separado con `DotacionDemoV3Seeder`. Su contenido, condiciones de seguridad y comando de ejecución en cada computador están en [`docs/DOTACION_DEMO_V3.md`](docs/DOTACION_DEMO_V3.md).

Para reconstruir completamente una base **solo de desarrollo**:

```bash
docker compose exec app php artisan migrate:fresh --seed
```

> **Advertencia:** `migrate:fresh` elimina todas las tablas y destruye todos los datos de la base seleccionada. Nunca lo ejecute contra un ambiente con información que deba conservarse.

`docker compose down -v` también elimina los volúmenes de desarrollo, incluida la base de datos. Úselo únicamente cuando esa pérdida sea intencional.

## 16. Pruebas y calidad

La suite usa PHPUnit. Durante pruebas, `phpunit.xml` configura SQLite en memoria, cache/sesiones en memoria y cola síncrona.

```bash
# Suite completa
docker compose exec app php artisan test

# Archivo específico
docker compose exec app php artisan test tests/Feature/DotacionHistoricaTest.php

# Filtro por nombre de prueba
docker compose exec app php artisan test --filter=nombre_de_la_prueba

# Estilo PHP
docker compose exec app ./vendor/bin/pint --test

# Compilación frontend
docker compose run --rm node npm run build

# Errores de espacios o marcadores de conflicto en el diff
git diff --check
```

Las pruebas cubren autenticación, RUT, estructura, responsabilidades, accesos, dotación, roles, dashboards, autorización por unidad, expediente y el flujo completo de Reemplazos.

## 17. Storage y documentos

El disco `private` apunta a `storage/app/private`, tiene `serve=false` y lanza excepciones de escritura. Los adjuntos y documentos generados se organizan bajo `tramites/{public_id}/`.

No ejecute `php artisan storage:link` para exponer documentos de RRHH. Esa orden enlaza el disco público, pero los documentos del sistema pertenecen al disco privado y deben seguir pasando por los controladores autorizados.

Antes de desplegar se debe definir una política institucional de respaldo, retención, cifrado y antivirus para el volumen privado. El repositorio no incluye esas capacidades de infraestructura.

## 18. Solución de problemas frecuentes

### Docker daemon no disponible

Si `docker compose ps` devuelve un error de permisos o conexión:

- confirme que Docker Desktop o Docker Engine esté iniciado;
- en Windows, habilite la integración WSL para la distribución Ubuntu usada;
- ejecute `uname -a` y `cat /etc/os-release` para confirmar que está en Ubuntu y no en `docker-desktop`.

### Puertos ocupados

Cambie en `.env` `APP_PORT`, `DB_PORT_FORWARD` o `VITE_PORT`. `APP_URL` debe usar el mismo puerto que `APP_PORT`. Reinicie Compose después del cambio.

### El contenedor de aplicación no inicia

```bash
docker compose ps
docker compose logs app db
docker compose exec app php-fpm -t
```

Revise primero la salud de MySQL, porque `app` depende de ella.

### Assets o Vite no cargan

```bash
docker compose logs node
docker compose restart node
docker compose run --rm node npm install
```

Compruebe `APP_URL`, `VITE_PORT` y `VITE_DEV_SERVER_URL` si el navegador no accede mediante `localhost`.

### Cachés de Laravel desactualizadas

```bash
docker compose exec app php artisan optimize:clear
```

### Errores de escritura

Use las instrucciones de permisos de la sección de instalación y confirme que el volumen del proyecto está montado en `/var/www/html`. No solucione permisos con `777`.

### Código ilegible tras una actualización

El código PHP y los directorios que lo contienen deben ser legibles y transitables por el usuario del proceso PHP (`www-data` en Compose). Como referencia, archivos de código `644` y directorios `755` funcionan cuando no se requiere escritura; `600` en archivos de código de otro propietario impide que PHP los cargue. Mantenga `.env`, claves y configuración sensible con permisos restringidos y fuera de cualquier corrección masiva de permisos del código. Antes de publicar una actualización, compruebe como `www-data` la lectura de las clases modificadas y la travesía de sus directorios. Después, compruebe rutas autenticadas del flujo actualizado con cuentas de prueba y verifique que los rechazos de acceso esperados sigan siendo `403`.

## 19. Estructura relevante del repositorio

```text
app/
├── Actions/             Casos de uso transaccionales
├── Contracts/           Contratos del motor de trámites
├── Enums/               Valores de dominio persistidos como strings
├── Http/Controllers/    Coordinación HTTP
├── Http/Requests/       Validación y autorización de entrada
├── Models/              Modelos y relaciones Eloquent
├── Policies/            Autorización de recursos
├── Services/            Reglas de dominio y resolución de alcance
└── Support/             Utilidades, incluida normalización de RUT

database/
├── migrations/          Esquema vigente
└── seeders/             Roles, catálogos, estructura y datos de desarrollo

resources/
├── assets/              Recursos de la plantilla institucional
├── css/ y js/           Entrada de Vite, Tailwind y Alpine
└── views/               Blade de pantallas y PDF

routes/                  Rutas web, autenticación y consola
tests/                   Pruebas Feature y Unit
docs/                    Fuentes institucionales externas conservadas
docker/                  PHP, entrypoint y configuración de Nginx
```

Los archivos `.docx` de `docs/` son fuentes o plantillas institucionales. El comportamiento vigente y las instrucciones operativas están documentados en este README y deben confirmarse siempre contra el código.

## 20. Convenciones para continuar desarrollando

- Mantener `tramites` como raíz transversal; los procesos agregan tablas de detalle.
- No usar ENUM de MySQL para estados de trámite. Los estados y transiciones son configurables en tablas.
- No asignar directamente el estado de un trámite existente. Usar `TransicionarTramite` para validar, bloquear, cambiar y registrar historial.
- Mantener `tramite_historial` inmutable y agregar eventos para operaciones relevantes.
- Aplicar autorización en backend. La capacidad efectiva combina permisos y alcance organizacional, salvo permisos globales explícitos.
- Mantener separados RBAC, acceso operativo, dotación y responsabilidad institucional.
- Centralizar la resolución de alcance; no duplicarla en controladores o vistas.
- Preservar historia: cerrar o desactivar registros usados en vez de eliminarlos o reescribir su identidad.
- Mantener archivos de RRHH en storage privado, con nombre aleatorio, MIME, tamaño, SHA-256, actor y versión.
- No confiar en IDs de usuario, unidad, rol o estado enviados por el cliente sin validarlos.
- No incorporar al reemplazante a dotación durante el borrador, envío, revisión o generación. El alta ocurre al formalizar.
- Mantener formalización, adjunto final, alta de dotación y transición dentro del flujo transaccional existente.
- No describir el respaldo final como firma electrónica; actualmente es evidencia administrativa manual.
- Guardar horas como minutos enteros si se implementa Horas Extraordinarias y no extraer automáticamente datos de PDF sin una decisión institucional nueva.
- Mantener controladores pequeños, validación en Form Requests, autorización en Policies/Gates y negocio en Actions/Services.
- Ejecutar pruebas relevantes, suite completa cuando corresponda, Pint y compilación frontend antes de cerrar una entrega.
- No inventar catálogos, requisitos documentales, reglas SIRH, firma electrónica ni integraciones externas sin una fuente institucional confirmada.

## 21. Metodología NEXO y seguimiento

### Banco de Respaldos V3.1 Fase 2

El incremento incorpora `/respaldos` para Gestión de Personas: alta manual desde ausencia aprobada o propuesta externa con documento privado, consulta, historial y correcciones versionadas. El origen externo requiere autorización del titular o subrogante competente de Gestión de Personas con permiso `respaldos.autorizar_externo`; el proponente no puede autoautorizarse. El Administrador técnico no recibe acceso funcional. La disponibilidad administrativa no vence automáticamente al terminar el período, que limita cualquier cobertura futura.

Las migraciones nuevas y `RespaldoAdministrativoSeeder` forman parte del incremento; se aplicaron en DEV tras respaldo protegido y restauración comprobada en QA. Los respaldos transitorios V3 históricos permanecen separados. Las solicitudes y asignaciones se incorporaron después en Fase 3, y reservas y contratación en Fase 4; el consumo se incorporó posteriormente con DF-060. La validación técnica independiente en QA y la aceptación humana de Fase 2 fueron favorables, con observación visual UX-F2-01 pendiente. Su commit consolidado es `a3ba952`.

### Solicitudes y asignaciones V3.1 Fase 3

El incremento incorpora `/solicitudes-respaldo` para crear y enviar solicitudes, revisar su cobertura, asignar respaldos, registrar asignaciones directas y liberarlas con motivo. La consulta de asignaciones recibidas muestra datos mínimos a la unidad receptora. Los permisos funcionales son específicos; la consulta genérica de trámites no incluye `SOLICITUD_RESPALDO`. Fase 3 y FIX01 fueron aceptadas con RH01–RH04 conformes (10/10); la reserva contractual y el consumo corresponden a fases posteriores. La evidencia técnica y la deuda conservada están en [continuidad](docs/CONTINUIDAD_GESTION_RRHH.md).

### Contratos y reservas V3.1 Fase 4 (aceptada)

`/contratos-respaldo` muestra las asignaciones elegibles de la unidad receptora y permite iniciar el borrador contractual. La asignación del Banco crea automáticamente el borrador cuando vuelve a la unidad de origen de una ausencia con candidato propuesto; esa propuesta requiere confirmación expresa antes de reservar a la persona. El borrador reserva el respaldo entero. El servicio guarda período parcial dentro de la asignación, cargo, estamento, calidad, profesión cuando corresponde, jornada y candidato registrado o nuevo. Gestión de Personas puede devolver, aprobar para documento y cancelar con liberación controlada de la asignación. La revisión presenta períodos y condiciones, situación de reservas e historial real con actor, fecha, acción, estado y observación registrada. Las transiciones usan el motor central, y los trámites contractuales no aparecen en consultas genéricas. La migración `2026_12_17_100000_create_contratos_respaldo.php` y `ContratoRespaldoSeeder` están aplicados en DEV. Documento, firma, consumo e incorporación a dotación no forman parte del incremento.

### Fase 5 documental (incremento aceptado)

Carlos aceptó RH01–RH04 del incremento documental: previsualización y PDF versionado del **Memorándum** contractual aprobado; devolución, corrección, reenvío y nueva aprobación de Gestión de Personas antes de generar otra versión; seguimiento manual con referencia y archivo DocDigital; registro de PDF, autoridad y fecha de firma declaradas con evidencia ficticia. Se conservan versiones previas, observaciones, historial y reservas. FIX01 de compensación documental recibió dictamen independiente favorable. La validación independiente registró 546 pruebas SQLite y 3.853 aserciones, una prueba MySQL con 23 aserciones y 346 archivos conformes con Pint. La ampliación HTTP de FIX02 comprobó edición y versionado después de la devolución; su verificación posterior está en [continuidad](docs/CONTINUIDAD_GESTION_RRHH.md). En DEV se corrigió la transición faltante `DEVOLVER_DOCUMENTO` mediante `ContratoRespaldoSeeder`; `TR-2026-000015` y sus versiones se conservan como escenario reutilizable. DT-F5-01 permanece pendiente.

### Formatos documentales V3.1 · FIX01 y FIX02 aceptados

La revisión humana de las respuestas HTTP de DEV aprobó **Ausencia v3 y Contrataciones v4 con 4/4 criterios conformes**, sin observaciones visuales. Las plantillas llevan la leyenda **NO OFICIAL** y solo se habilitan en `testing` o en DEV `local` con `RRHH_DOCUMENTOS_FICTICIOS=true`. En esos entornos, los seeders `DocumentoPlantillaAusenciaPruebaSeeder` y `DocumentoPlantillaContratoPruebaSeeder` registran versiones por código y número sin sustituir las existentes.

En el historial de una ausencia aprobada o en una contratación aprobada para documento sin firma registrada, **Previsualizar** usa la plantilla vigente sin emitir una versión. **Ver PDF** y **Descargar** recuperan el archivo privado de la versión elegida. Emitir otra versión conserva el documento anterior, sus datos de emisión y su hash. Gestión de Personas puede documentar una ausencia ajena aprobada con los permisos requeridos, incluso sin candidato. El seguimiento DocDigital es manual y su evidencia tiene acceso restringido. La trayectoria aplica la autorización de cada expediente.

La validación institucional de los formatos y la prueba real de numeración en DocDigital siguen pendientes. Se conservan las [evidencias del cierre documental](docs/CONTINUIDAD_GESTION_RRHH.md#cierre-documental-v31-fix01-y-fix02).

### Formalización e ingreso efectivo V3.1 · aceptados en DEV (19/19)

La decisión [DF-060](docs/NEXO_RRHH_ESPECIFICACION_FUNCIONAL_V3.1.md) distingue el memorándum firmado en DocDigital, su validación administrativa y el ingreso efectivo. En **Contrataciones → Documentación contractual**, Gestión de Personas coteja el PDF firmado de la versión vigente, autoridad, fecha y referencia del seguimiento manual. La validación explícita consume todo el respaldo y deja pendiente el ingreso. Las evidencias anteriores requieren regularización individual sin sustituir el archivo original. Las plantillas siguen marcadas **NO OFICIAL** y la validación es administrativa, sin conexión automática ni verificación criptográfica de DocDigital.

**Tareas pendientes** deriva la contratación formalizada a la jefatura vigente de la unidad receptora. La jefatura confirma la fecha efectiva dentro del período aprobado, aunque registre el hecho con posterioridad. La confirmación crea el vínculo en Dotación hasta el término autorizado y cierra la reserva personal. La fecha de confirmación se conserva además del inicio contractual y del ingreso efectivo. Un retraso admite motivo y fecha estimada opcional. Una no presentación deriva la revisión a Gestión de Personas. Ninguna de las dos incidencias devuelve el respaldo, crea dotación ni libera automáticamente a la persona. La recuperación excepcional queda sujeta a DF-029.

En una instalación existente la migración incremental de formalizaciones e incorporaciones amplía cargo y agrega jornada al vínculo. Antes de activarla se requiere respaldo y autorización del ambiente. El catálogo específico usa los permisos `contratos_respaldo.formalizar` para Gestión de Personas y `contratos_respaldo.incorporar` para Jefatura, junto a las transiciones de `ContratoRespaldoSeeder`. En ambientes con cuentas existentes otorgue únicamente estos permisos a sus roles y cargue las transiciones contractuales. Evite volver a sincronizar la matriz completa de roles.

### Fase 6 · Consulta de trayectoria previamente aceptada

La ruta de solo lectura `/admin/personas/{persona}/trayectoria` reúne identificación, vínculos de dotación visibles, ausencias, contrataciones pendientes y Reemplazos V2/V3 autorizados. Cada sección y la línea temporal tienen paginación propia. La ficha distingue las contrataciones, la fecha efectiva de ingreso y los vínculos de dotación y no abre documentos ni expedientes por sí misma. Exige `personas.ver` y `dotacion.ver`; cada fuente conserva su autorización funcional y ámbito de unidad. La consulta mantiene acceso de solo lectura. La confirmación se registra desde la contratación por la jefatura competente. El procedimiento de rectificación ante no presentación sigue pendiente.

Carlos aceptó funcionalmente RH01–RH03 con 6/6 comprobaciones conformes. La evidencia técnica aceptada comprende la suite SQLite de 548 pruebas y 3.882 aserciones, verificaciones focalizadas posteriores de 12 pruebas/131 aserciones y 4 pruebas/27 aserciones, Pint conforme en 348 archivos y `git diff --check` sin errores. La presentación visual de la hoja de vida queda como **UX-F6-01**; también queda pendiente optimizar la acumulación en memoria de IDs autorizados para trayectorias grandes. La aceptación corresponde a la consulta de trayectoria, no al cierre integral de Fase 6 ni a la incorporación efectiva.

La [Metodología de Desarrollo Optimizada NEXO Workstation v2.0](AGENTS.md) es la norma de trabajo vigente; NEXO v0.3 es su procedencia histórica local y no se declara NEXO v0.4. Este README sigue siendo el documento maestro del comportamiento implementado. Los perfiles de [Arquitecto](agentes/arquitecto.md), [Desarrollador](agentes/desarrollador.md) y [Tester](agentes/tester.md) aplican una propuesta consolidada, desarrollo con autocorrección, QA aislado y validación independiente proporcional al riesgo.

DEV (`http://localhost:8080`) es el ambiente habitual de revisión funcional solo después de acreditar datos ficticios o un procedimiento seguro y de autorizar efectos sobre sus datos. QA en `~/desarrollo/nexo-qa/gestion-rrhh` permite esquemas sintéticos y storage exclusivo para pruebas de fases aprobadas; usar SQLite en memoria para la suite general y MySQL 8.4 para garantías dependientes del motor. En el contenedor QA, retirar para la suite SQLite las variables `RRHH_MYSQL_3C1_TEST_DATABASE`, `RRHH_MYSQL_3C2_TEST_DATABASE` y `RRHH_MYSQL_TEST_DATABASE`, y establecer `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` y `DB_URL=` solo en ese proceso. La prueba MySQL específica utiliza un esquema nuevo y vacío con prefijo `gestion_rrhh_f2_test_` y storage independiente. DEMO (`http://localhost:8081`) es opcional y estable; no se actualiza por cada fase. Producción requiere autorización aparte. Nunca usar `migrate:fresh`, `db:wipe`, borrado de volúmenes ni seeders destructivos en DEV.

La hoja de ruta conserva Ausencias, Banco de Respaldos, Solicitudes y asignaciones, Contratos y reservas, Documentación y firmas, e Incorporación y rectificaciones. La experiencia global y preparación productiva se planifican posteriormente. [Continuidad](docs/CONTINUIDAD_GESTION_RRHH.md) centraliza evidencia y deuda técnica. MYSQL-QA-03 terminó con 519 pruebas SQLite y 3.604 aserciones sin fallos, 1 prueba MySQL con 248 aserciones sin fallos y 308 archivos conformes con Pint; no repetir sin causa técnica.

El [procedimiento de seguimiento](docs/seguimiento/README.md) y su
[plantilla](docs/seguimiento/plantilla.md) permiten mantener una ficha canónica por
trabajo `NEXO-RRHH-AAAA-NNN`, solo con autorización para crearla o actualizarla.
Al retomar, contrastar ficha, autorización vigente y Git real. Registrar hechos, evidencia, limitaciones y una transferencia consolidada por fase; el Tester recomienda y el responsable humano acepta. La aprobación de fase cubre desarrollo, pruebas y autocorrección en su alcance y uso ordinario de QA. Migraciones DEV, cambios DEMO, producción, commit y push conservan autorización específica. Una fase documental se verifica por contenido, enlaces y diff, sin acreditar funcionamiento de la aplicación.
