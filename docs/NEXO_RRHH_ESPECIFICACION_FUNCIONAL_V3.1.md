# NEXO RRHH V3.1 — especificación funcional

**Decisión vigente de cierre contractual.** El responsable humano resolvió DF-060 y aprobó la confirmación por jefatura de la unidad receptora según DF-061 a DF-066. Las menciones anteriores a un bloqueo corresponden a los incrementos históricos. El Tester recomendó aprobar con observaciones. Fase 6 aceptada funcionalmente en DEV con FIX01 y FIX02 (19/19). Véase el [registro de validación](CONTINUIDAD_GESTION_RRHH.md#cierre-f6).

**Trabajo de origen:** V3.1-0. **Estado histórico al redactar V3.1-0:** consolidación documental pendiente de revisión humana, sin implementación de esta visión integral. **Origen de las decisiones DF-001 a DF-029:** instrucción humana «NEXO RRHH — V3.1-0, Consolidación de especificación funcional», 08-12-2026. Esta especificación es la fuente canónica del **objetivo funcional V3.1**. El [README](../README.md) sigue describiendo el comportamiento implementado; la [arquitectura NEXO Platform v0.1](NEXO_PLATFORM_ARQUITECTURA_V0.1.md) conserva la dirección institucional; [decisiones funcionales anteriores](DECISIONES_FUNCIONALES_RRHH.md) y [continuidad](CONTINUIDAD_GESTION_RRHH.md) mantienen su procedencia e historia. La aprobación de decisiones funcionales no autoriza implementarlas. V3.1-1C, FIX01 y FIX02 se aceptaron en su alcance específico el 10-12-2026; V3.1-1D y la Fase 1 se cerraron funcionalmente el 15-12-2026 con deuda visual diferida. **Fase 2 Banco de Respaldos fue cerrada con observaciones visuales**, sin alterar DF-001–DF-047; commit `a3ba952`. **Fase 3 y FIX01 fueron aceptadas técnica y funcionalmente el 17-12-2026**, con RH01–RH04 conformes y 10/10 comprobaciones humanas. La observación inicial de RH03 fue anterior a la asignación; tras asignar se confirmó la privacidad del receptor. No se requiere FIX02 de Fase 3.

**Actualización al 23-12-2026:** la revisión integral V3.1 y RI-FIX01 fueron aceptados con 9/9 criterios humanos conformes. La evidencia y límites se registran en [continuidad](CONTINUIDAD_GESTION_RRHH.md). La necesidad de mejorar comprensión y continuidad dio origen a UX-04, aceptada con FIX01 y ajuste visual final (8/8 criterios funcionales y 3/3 visuales). UX-DOC-01 queda cerrada y DF-067 registra el acceso documental aprobado. En esa fecha DF-060 seguía pendiente. La decisión vigente se registra más adelante.

## Propósito y organización

**Estado de V3.1-4 al 17-12-2026:** Carlos aceptó RH01–RH04 con FIX01–FIX03. La validación final registró 538 pruebas SQLite aprobadas y 3.763 aserciones, Pint conforme en 337 archivos y `git diff --check` sin errores. Las correcciones finales no alteraron las reglas de reserva, liberación o bloqueo, por lo que no se repitió concurrencia MySQL. La fase termina en `APROBADA_PARA_DOCUMENTO`; `TR-2026-000015` se conserva en DEV con asignación y reservas activas para la planificación de Fase 5. La deuda previa permanece en [continuidad](CONTINUIDAD_GESTION_RRHH.md).

**Estado del incremento documental V3.1-5 al 22-12-2026:** Carlos aceptó RH01–RH04, FIX01 y la corrección de habilitación DEV. Quedaron conformes PDF y previsualización, devolución y nueva aprobación para versionar, seguimiento manual DocDigital y registro de firma declarada con evidencia ficticia. La validación independiente de FIX01 registró SQLite 546/3.853, MySQL 1/23 y Pint 346; FIX02 amplió la prueba HTTP y fue verificada después. La transición `DEVOLVER_DOCUMENTO` faltante se sembró en DEV. Se preserva `TR-2026-000015` como escenario reutilizable. Al cierre de ese incremento quedaron pendientes DT-F5-01 y DF-060; esta aceptación no cierra Fase 5 integralmente ni habilita formalización, consumo o dotación. Véase [continuidad](CONTINUIDAD_GESTION_RRHH.md).

La ausencia de un funcionario es el origen principal. Puede requerir autorización o registrar un acuerdo previo; puede generar un respaldo administrativo y, eventualmente, una contratación en otra unidad. Registrar una ausencia no exige candidato ni contratación. Las siete áreas funcionales objetivo son gestión de ausencias; banco de respaldos; peticiones y asignaciones; solicitudes de contratación; formalización administrativa y documental; confirmación de incorporación y dotación; y rectificaciones y excepciones. El Solicitante dispone de tres acciones diferenciadas: **informar o solicitar una ausencia**, **solicitar respaldos** y **solicitar una contratación con respaldo autorizado**.

La estrategia técnica **recomendada**, aún no autorizada para ejecución, es híbrida e incremental: conservar Core, el motor de trámites y expedientes de Workflow y los históricos RRHH V2/V3; agregar los conceptos funcionales faltantes dentro de RRHH y reutilizar respaldo versionado, períodos, controles de concurrencia y documentos donde sus contratos sean compatibles. No se plantea reconstrucción, movimiento masivo de archivos, microservicios ni implementación de Connect o SIRH.

## Decisiones funcionales consensuadas

| ID | Decisión | Alcance o límite |
|---|---|---|
| DF-001 | El respaldo queda disponible después de la aprobación de Gestión de Personas. | La disponibilidad exige una decisión aprobatoria registrada. |
| DF-002 | El respaldo completo se consume al validar y registrar el memorándum firmado conforme a DF-060. | Reserva y consumo son actos distintos. |
| DF-003 | Los documentos generados y todavía no firmados pueden corregirse mediante nuevas versiones. | Conservar cada versión y su evidencia. |
| DF-004 | La incorporación efectiva a dotación requiere la confirmación de la jefatura de destino tras la formalización. | DF-025 precisa la operación ordinaria posterior. |
| DF-005 | Una ausencia puede solicitar autorización o registrar una ausencia previamente acordada. | DF-022 precisa la ruta del segundo caso. |
| DF-006 | Una ausencia con candidato genera y reserva automáticamente su respaldo para la contratación asociada, sujeto a aprobación. | Secuencia transaccional exacta pendiente; coordinar con DF-001 y DF-018. |
| DF-007 | Una ausencia sin reemplazante requiere generación documental, pero no firma. | Acto y evidencia de cierre pendientes. |
| DF-008 | Ante cancelación de una contratación, Gestión de Personas decide el destino del respaldo. | La cancelación por sí sola no fija la disponibilidad posterior. |
| DF-009 | La jefatura de destino confirma la incorporación. | Respetar responsabilidad y vigencia. |
| DF-010 | Una ausencia que requiere autorización pasa por jefatura y luego Gestión de Personas. | Registrar decisiones diferenciadas. |
| DF-011 | Las fechas de una ausencia pueden modificarse mediante rectificación autorizada. | Efectos en asignaciones y reservas pendientes. |
| DF-012 | Si el reemplazante no se presenta después de la firma, el respaldo puede recuperarse mediante rectificación formal autorizada. | Conservar la contratación y firma originales; DF-029 precisa autoridad y evidencia. |
| DF-013 | La incorporación efectiva se confirma el primer día efectivo de trabajo. | DF-026 admite registro tardío sin alterar las fechas reales. |
| DF-014 | Una unidad receptora de respaldo ajeno solo consulta identificador, período autorizado y disponibilidad. | No recibe datos del funcionario ausente ni expediente origen. |
| DF-015 | El respaldo permanece disponible administrativamente hasta decisión autorizada, sin cierre automático por término de período. | Disponibilidad administrativa no habilita cobertura fuera de fechas. |
| DF-016 | Si el Solicitante es también la jefatura competente, su envío constituye la autorización de jefatura. | La competencia se comprueba en servidor. |
| DF-017 | Destino de contratación distinto del origen requiere autorización de Gestión de Personas. | Registrar ambas unidades y la autorización. |
| DF-018 | Un respaldo asignado queda reservado exclusivamente al crear el borrador de contratación. | Liberación de borradores abandonados según DF-023. |
| DF-019 | Gestión de Personas puede autorizar una contratación retroactiva. | Nunca fuera del período autorizado. |
| DF-020 | Una petición múltiple puede atenderse parcialmente y conservar saldo pendiente. | Cada respaldo sigue siendo indivisible. |
| DF-021 | Se admite excepcionalmente un respaldo externo con autorización especial. | DF-027 precisa autoridad y evidencia. |
| DF-022 | Una ausencia previamente autorizada registra su antecedente y pasa directamente a Gestión de Personas. | No se inventa una aprobación de jefatura dentro del sistema. |
| DF-023 | Gestión de Personas libera manualmente borradores abandonados, con justificación y aviso a la unidad. | No se presupone plazo ni liberación automática. |
| DF-024 | Una contratación sin candidato solo puede guardarse como borrador; no puede enviarse. | No limita la ausencia sin candidato de DF-007. |
| DF-025 | Registrada la contratación firmada y confirmada la incorporación por la jefatura de destino, el sistema actualiza automáticamente la dotación. | No requiere aprobación adicional ordinaria de Gestión de Personas; aplicar idempotencia. |
| DF-026 | Puede confirmarse tardíamente una incorporación, registrando fecha efectiva y retraso sin falsear fecha de registro. | Conservar ambas fechas. |
| DF-027 | Un respaldo externo excepcional exige autorización de la jefatura de Gestión de Personas y evidencia documental. | No implica conexión a un sistema externo. |
| DF-028 | Sin integración documental automática, Gestión de Personas registra referencia, fecha y archivo firmado de la contratación. | Registro manual de evidencia, sin afirmar verificación criptográfica. |
| DF-029 | Recuperar excepcionalmente un respaldo consumido exige autorización de la jefatura de Gestión de Personas y evidencia formal de rectificación. | No deja sin efecto la contratación original automáticamente. |
| DF-033 | La jefatura competente de una ausencia se resuelve desde la unidad de dotación, con titularidad o subrogancia efectiva. | Escalar al superior competente si no existe responsable habilitado o la ausencia corresponde a la propia jefatura; bloquear el envío interno sin autoridad. DF-016 permite que el envío del Solicitante competente autorice la etapa de jefatura para otro funcionario. |
| DF-034 | Persistir la resolución inicial de autoridad al enviar y resolver nuevamente la autoridad vigente al decidir. | Registrar cambio de autoridad y actor efectivo en historial; quien perdió habilitación no puede decidir. |
| DF-035 | Gestión de Personas valida obligatoriamente la ausencia con rol y permiso funcional específicos. | Motivo y período obligatorios al enviar; la modalidad previamente autorizada exige referencia y admite documento opcional. La validación no crea una autorización interna ficticia. |

**Precisiones DF-035-A y DF-033-A:** el rol Gestión de Personas junto con el permiso específico habilita la decisión institucional solo en la etapa correspondiente de Ausencias; no exige acceso operativo individual a la unidad de dotación ni concede edición de borradores o acceso a otros módulos. La modalidad previamente autorizada pasa directamente a Gestión de Personas con referencia obligatoria aunque hoy no exista jefatura competente. Gestión de Personas confirma el antecedente o devuelve la solicitud si resulta insuficiente. No se registra como autorizador a una jefatura que no intervino.

**Estado implementado y aceptado de DF-033–DF-035:** V3.1-1C resuelve dinámicamente la jefatura desde la dotación, prioriza subrogante vigente sobre titular habilitado, escala al superior competente cuando corresponde y bloquea el envío sin autoridad o la decisión sobre la propia ausencia. Persiste la autoridad inicial al enviar, vuelve a resolverla al decidir y registra el cambio y actor efectivo en el historial. La ruta ordinaria pasa por jefatura y Gestión de Personas; la previamente autorizada exige referencia y llega directamente a Gestión de Personas. Una devolución conserva la observación y habilita correcciones; el reenvío valida y persiste los cambios junto con la transición en una operación transaccional. Gestión de Personas decide con rol y permiso funcionales sin exigir acceso operativo individual a la unidad de dotación. La lectura del resumen, revisión y expediente conserva controles separados. La aceptación y sus límites se detallan en [continuidad](CONTINUIDAD_GESTION_RRHH.md); la aprobación de Ausencias no implementa el banco ni las etapas posteriores.

**DF-036 — Historial de Gestión de Personas:** la consulta de ausencias resueltas exige cuenta activa, rol Gestión de Personas y `ausencias.ver_historial`. Su alcance es institucional, sin acceso operativo individual por dotación, y excluye la ausencia propia por esta vía. Es de solo lectura y no concede expediente ni documentos.

**DF-037 — Historial de jefaturas:** la consulta exige `ausencias.ver_historial` y competencia vigente sobre la unidad de dotación, incluida titularidad, subrogancia efectiva o superior competente conforme a DF-033. Una intervención histórica no conserva el acceso tras perder competencia. Otros accesos legítimos de la cuenta se evalúan por su propia función.

V3.1-1D, aceptada funcionalmente, organiza bandejas y Dashboard sobre los trámites y estados existentes. Resumen operacional, decisión e historial tienen autorización separada; los conteos se derivan del mismo universo autorizado que los listados. No se extiende el acceso a expedientes ni se modifica el motor de transiciones de 1C. FIX02 simplifica el panel de Ausencias, pero UX-1D-01 sigue abierta como deuda visual del Dashboard completo. DF-038–DF-041 permanecen como propuestas diferidas, sin aprobación funcional individual ni autorización de implementación; no forman parte del cierre de Fase 1.

## Reglas de operación y trazabilidad

- Una ausencia sin candidato es válida; una **contratación** sin candidato permanece solo en borrador. El candidato de una contratación puede ser Persona existente o nueva, según controles de identidad vigentes.
- Gestión de Personas administra el banco. **Toda utilización** de respaldo, propio o ajeno, requiere autorización. Puede asignar sin petición previa. Una petición múltiple conserva cantidad solicitada, asignaciones y saldo pendiente verificable.
- Cada contratación utiliza exactamente un respaldo indivisible y genera su documento propio. La cobertura puede ser parcial, pero debe estar contenida en el período autorizado; la cobertura parcial consume **todo** el respaldo con la validación y registro de DF-060. La autorización retroactiva tampoco amplía el período.
- La creación y envío ordinarios de contratación corresponden al Solicitante. Una reserva exclusiva de **respaldo** impide asignación concurrente o duplicada; una reserva de **persona** impide superposición indebida de cobertura. Son conceptos y controles distintos.
- La cadena ausencia → respaldo y versión → petición, si existe → asignación → contratación → documento y versión → evidencia de firma → confirmación → vínculo de dotación debe ser reconstruible. Rectificaciones agregan hechos y referencias; no eliminan ni sobrescriben documentos firmados, versiones o contratación original.
- Una recuperación excepcional de respaldo consumido no invalida automáticamente la contratación original. La incorporación confirmada crea un vínculo único con el trámite de origen según DF-066. «Dotación definitiva» expresa confirmación del hecho laboral, sin implicar modalidad contractual permanente.

## Contexto organizacional y autorización

Las cuatro unidades se registran y verifican por separado: **solicitante**, **dotación del funcionario ausente**, **receptora del respaldo** y **destino de contratación**. Ninguna se infiere igual a otra. El usuario solo consulta funcionarios de unidades dentro de su alcance autorizado. La unidad solicitante se determina automáticamente si existe un único contexto autorizado; ante varios, se elige entre ellos. Toda elección vuelve a validarse en servidor.

Se reutilizan la jerarquía, `SOLO_UNIDAD`, `UNIDAD_Y_DESCENDIENTES` y las vigencias de accesos, titularidades y subrogancias. Una jefatura de subdirección con alcance de descendientes puede operar dentro de su árbol y de los permisos de la acción. **Acceso operativo no equivale a autoridad para aprobar**: esta requiere responsabilidad competente vigente. Recibir un respaldo ajeno no otorga lectura del funcionario ausente o del expediente de ausencia. `tramites.ver_todos` no concede por sí solo autorización funcional; cada operación y lectura comprueba cuenta, permiso, módulo, unidad y solicitud. La matriz del Banco de Fase 2 se concreta mediante DF-042–DF-047; los permisos de fases posteriores continúan pendientes.

## Modelo conceptual y situaciones

### Decisiones aprobadas para V3.1-2 · Banco de Respaldos (DF-042–DF-047)

- **DF-042:** un respaldo por ausencia aprobada, registrado manualmente por Gestión de Personas. No hay generación automática al aprobar, alta retrospectiva masiva ni automatización contractual por candidato. La ausencia de origen conserva vínculo único e inmutable.
- **DF-043:** el titular o subrogante competente de la unidad institucional de Gestión de Personas autoriza o rechaza el origen externo con responsabilidad vigente y permiso específico. Quien propone no se autoautoriza. El rol GP ordinario y el Administrador técnico no reciben esa autoridad automáticamente.
- **DF-044:** antecedentes diferenciados por origen y versiones conservadas. El origen externo exige referencia, emisor, fecha del acto, fundamento y documento privado; funcionario y unidad de origen cuando correspondan. Se reutilizan datos existentes sin copiarlos innecesariamente.
- **DF-045:** bloquear duplicidades y solapamientos administrativos con el Banco y V3 histórico, incluso bajo concurrencia. Los registros V3 no se migran ni modifican implícitamente; no hay bypass silencioso.
- **DF-046:** identidad permanente, versiones e historial de correcciones con actor, fecha y motivo. El período interno debe sustentarse en la ausencia aprobada; el externo requiere autorización de jefatura GP. El rechazo de una propuesta externa exige motivo. No se eliminan respaldos; se difieren anulación de disponibles y recuperación de consumidos.
- **DF-047:** en esta fase todo respaldo externo identifica obligatoriamente al funcionario de origen. Se difieren modalidades excepcionales sin funcionario identificado.

El Banco distingue disponibilidad administrativa y período apto para una futura cobertura. El vencimiento no cambia automáticamente la primera. Las peticiones, asignaciones, reservas, contratación y consumo siguen fuera de V3.1-2.

### Decisiones aprobadas para V3.1-3 · Solicitudes y asignaciones (DF-048–DF-050)

- **DF-048 — Envío directo:** una persona con permiso específico y alcance operativo vigente sobre la unidad registra y envía solicitudes directamente a Gestión de Personas, sin aprobación intermedia de jefatura. La asignación decidida por GP constituye la autorización institucional de esta fase.
- **DF-049 — Necesidad homogénea:** cada solicitud identifica unidad solicitante, unidad receptora autorizada, fechas inclusivas, cantidad, justificación breve y vínculo opcional con una ausencia aprobada visible para el solicitante. Una solicitud cubre una unidad y un período; admite varios respaldos indivisibles. El vínculo con Ausencias no genera asignaciones automáticas.
- **DF-050 — Liberación:** solo GP, con permiso específico, libera una asignación todavía no reservada contractualmente y registra motivo obligatorio. La asignación permanece en el historial; la solicitud asociada recupera saldo y, si estaba atendida, vuelve a atención pendiente.

La cobertura parcial es cantidad solicitada menos asignaciones activas, sin contador persistido ni estado independiente. Cada respaldo asignado a una solicitud debe cubrir íntegramente el período requerido para una unidad de cantidad. La asignación no es reserva contractual ni consumo. Un respaldo conserva una sola asignación activa; se permiten asignaciones históricas liberadas. La unidad receptora ve únicamente identificador, período autorizado, período asignado y situación de la asignación, sin datos de origen. La corrección que promovería una nueva versión vigente queda bloqueada mientras exista asignación activa; una propuesta externa puede permanecer pendiente.

**Orden transaccional de Fase 3:** bloquear primero la fila de persona de origen mediante el mecanismo compartido Banco/V3, luego el respaldo administrativo, después la solicitud cuando exista y, al liberar, la asignación antes de la solicitud. El motor central bloquea el trámite al transitar. Tras adquirir los bloqueos se revalidan versión, estado, período, permiso, asignación activa y saldo. La tabla `respaldo_asignaciones_activas` tiene clave primaria por respaldo, pues MySQL 8.4 no ofrece índices parciales; las asignaciones liberadas permanecen en `respaldo_asignaciones`. El saldo se calcula con asignaciones no liberadas. La transacción revierte conjuntamente asignación, índice activo, estado e historial ante error. La futura reserva contractual deberá bloquear la liberación conforme a DF-050.

### Decisiones aprobadas para V3.1-4 · Contratos y reservas (DF-051–DF-055)

- **DF-051 — Origen:** la contratación nace de una asignación activa. El servicio receptor puede crear el borrador desde sus asignaciones elegibles. Si GP asigna un respaldo a la unidad de origen de la ausencia y existe candidato propuesto, se crea automáticamente el borrador con esa propuesta sin confirmar ni reservar a la persona. Una asignación a otra unidad exige selección expresa; no transfiere candidatos.
- **DF-052 — Condiciones contractuales:** el contrato registra período de cobertura dentro de la asignación, cargo, estamento, calidad contractual, profesión cuando corresponda y jornada. Gestión de Personas determina el grado E.U.S. cuando corresponde; no se inventa un catálogo oficial de grados.
- **DF-053 — Reservas:** el borrador reserva exclusivamente el respaldo completo, aunque su período contractual sea parcial. La reserva de candidato nace solo al confirmar su selección, después de comprobar conflictos inclusivos con reservas contractuales y Reemplazos V3.
- **DF-054 — Corrección y cancelación:** la devolución conserva ambas reservas. Gestión de Personas cancela con motivo y decide expresamente si libera solo la reserva contractual o también la asignación. Los hechos liberados conservan historial y la solicitud recupera saldo cuando corresponda.
- **DF-055 — Límite:** la fase concluye en `APROBADA_PARA_DOCUMENTO`. Firma, consumo definitivo del respaldo, incorporación a dotación y rectificación formal corresponden a fases posteriores.

Los estados de esta fase son `BORRADOR`, `ENVIADA_GP`, `DEVUELTA_PARA_CORRECCION`, `APROBADA_PARA_DOCUMENTO` y `CANCELADA`. Crear o corregir candidato y período vuelve a comprobar conflictos con filas de Persona bloqueadas, usando el orden compartido con Banco y Reemplazos V3. La reserva activa de respaldo tiene clave primaria por respaldo; la asignación no puede liberarse mientras dicha reserva continúe activa. La cancelación y la eventual liberación de asignación ocurren en una sola transacción. El contrato mantiene trámite e historial propios y queda excluido de bandejas, filtros, contadores, Dashboard y adjuntos genéricos.

### Decisiones confirmadas para V3.1-5 documental (DF-056–DF-059)

- **DF-056 — Documento:** el documento de la contratación es un **Memorándum**, generado desde antecedentes contractuales aprobados mediante plantilla propia configurable y versionada. Hasta recibir una plantilla institucional confirmada solo se admite una plantilla ficticia marcada **NO OFICIAL**, utilizable en QA `testing` o en DEV `local` con habilitación explícita; no se presume contenido administrativo definitivo.
- **DF-057 — Tramitación:** Gestión de Personas registra manualmente la referencia DocDigital y un archivo PDF de seguimiento. No existe conexión ni seguimiento automático con DocDigital; la referencia interna del trámite no es un folio oficial externo.
- **DF-058 — Firma declarada:** se registra PDF firmado, autoridad firmante variable y fecha de firma declarada, con actor y fecha real de registro, en storage privado. La mera declaración de firma conserva su carácter documental. Se exige la validación administrativa explícita de DF-060.
- **DF-059 — Corrección:** las devoluciones y observaciones quedan en historial; los PDF previos a firma se conservan como versiones. Si cambian antecedentes contractuales después de la aprobación, se devuelve el contrato para corrección y debe volver a la revisión y aprobación de Gestión de Personas antes de generar una versión nueva. Las reservas continúan activas mientras no medie cancelación autorizada.

### Formatos de prueba aceptados el 24-12-2026

La revisión humana del incremento documental, FIX01 y FIX02 aprobó la presentación de Ausencia v3 y Contrataciones v4 con 4/4 criterios conformes. Ambas plantillas siguen siendo **NO OFICIAL** hasta su validación institucional. La esquina superior derecha queda reservada para comprobar la numeración real en DocDigital. Gestión de Personas debe confirmar los antecedentes administrativos pendientes según DF-052. La [continuidad](CONTINUIDAD_GESTION_RRHH.md#cierre-documental-v31-fix01-y-fix02) registra las muestras y las pruebas.

En Ausencias, Gestión de Personas con permisos de validación, historial y descarga puede documentar una ausencia aprobada de otra persona, incluso sin candidato, y registrar su seguimiento manual. El acceso al PDF vigente exige autorización sobre el trámite y correspondencia con la persona del expediente. La evidencia interna de seguimiento conserva acceso restringido. En Contrataciones, la previsualización requiere aprobación para documento, reservas vigentes y ausencia de firma registrada. La consulta de una versión emitida recupera el archivo conservado. La generación de una nueva versión respeta DF-059 y la consulta del solicitante mantiene los límites de DF-067.

**DF-060 resuelta por el responsable humano para NEXO V3.1.** El memorándum firmado mediante DocDigital acredita la formalización para el flujo interno. Gestión de Personas contrasta la versión vigente y su seguimiento con el archivo, la autoridad, la fecha y la referencia administrativa. Registra expresamente su validación. NEXO conserva la evidencia y su integridad, sin verificar criptográficamente la firma ni conectarse a DocDigital. Las declaraciones anteriores son inmutables. Su regularización exige una validación explícita autorizada sobre la versión vigente que vincula la evidencia original sin alterarla. Las plantillas siguen siendo **NO OFICIAL** hasta la validación institucional.

El borrador reserva el respaldo completo. La selección confirmada reserva a la persona por el período contractual. Validar el memorándum formaliza y consume una sola vez todo el respaldo, cierra su reserva por consumo y genera la tarea de la jefatura receptora en una misma transacción. La reserva de la persona sigue vigente. Se excluyen la cancelación ordinaria y la reutilización del respaldo consumido. La formalización por sí sola no genera un vínculo en Dotación.

### Decisiones aprobadas para V3.1-6 · Ingreso efectivo y trayectoria institucional

**Estado del incremento al 22-12-2026:** Carlos aceptó RH01–RH03 con 6/6 comprobaciones conformes. Ese incremento histórico habilitó la consulta autorizada de trayectoria en DEV. Evidencia aceptada: SQLite 548/3.882, verificaciones focalizadas posteriores 12/131 y 4/27, Pint 348 y diff conforme. UX-F6-01 conserva la revisión visual de la ficha y DT-F6-01 la optimización de IDs autorizados acumulados en memoria. A esa fecha, DF-060 y la plantilla institucional seguían pendientes. El nuevo incremento se rige por la decisión vigente de DF-060. No se declara cierre integral de Fase 6.

- **DF-061:** la jefatura competente de la unidad receptora confirma la incorporación, una vez acreditada la formalización conforme a DF-060.
- **DF-062:** inicio contractual, fecha de ingreso efectivo y fecha real de confirmación son hechos distintos y se conservan por separado.
- **DF-063:** la no presentación genera registro y tarea para Gestión de Personas; no crea dotación ni libera reservas automáticamente. Su tratamiento posterior requiere procedimiento institucional.
- **DF-064:** la vigencia del vínculo generado termina en la fecha contractual autorizada. No se amplía por un ingreso tardío.
- **DF-065:** la hoja de vida y trayectoria administrativa consultan Persona, Dotación y trámites existentes según permisos efectivos, sin otro registro maestro ni acceso indirecto a expedientes.
- **DF-066 — Confirmación de ingreso:** la jefatura competente de la unidad receptora registra el ingreso efectivo dentro del período autorizado, incluso si lo confirma más tarde. La confirmación crea una sola vez el vínculo con las condiciones aprobadas, origen y fecha final contractual, y cierra simultáneamente la reserva de la persona. El retraso conserva el motivo y la fecha estimada opcional en el historial, sin cerrar la tarea. La no presentación registra fecha, motivo y responsable, deriva a Gestión de Personas y conserva el consumo y la reserva de la persona. La rectificación, anulación o recuperación excepcional requieren el procedimiento de DF-029.

**Etapas observables y límites.** Tras la aprobación para documento, Gestión de Personas registra y valida la versión vigente o regulariza su firma histórica. El hecho de formalización y la tarea pendiente de jefatura se presentan a partir del mismo estado `FORMALIZADA`. El último evento de retraso modifica la próxima acción, sin introducir un segundo estado de contrato. La confirmación lleva a `INCORPORADA`. La no presentación deja el estado `NO_PRESENTACION` en revisión de Gestión de Personas. El motivo, actor y momento quedan trazados. Se excluyen la rectificación, la recuperación de respaldo y la liberación excepcional de reservas. Se mantienen los expedientes históricos V2/V3 y las firmas declaradas sin consumo automático.

### Decisión aprobada UX-04-FIX01

- **DF-067 — Consulta documental del solicitante:** una cuenta activa con rol Solicitante, permiso específico `contratos_respaldo.consultar_documentos`, permiso de consulta contractual y acceso operativo vigente a la unidad receptora puede consultar y descargar exclusivamente el memorándum vigente de una contratación autorizada y la evidencia de firma declarada asociada a esa versión. La autorización verifica el vínculo del documento con el trámite y la identidad contractual, tanto en la ficha funcionaria como en el detalle y las rutas directas. Las versiones reemplazadas o anuladas y las evidencias internas DocDigital continúan reservadas a Gestión de Personas. La evidencia de firma histórica permanece asociada a su versión original. El Administrador técnico no adquiere capacidad documental por su rol. No se amplían facultades de generación, devolución, seguimiento, registro de firma, formalización, consumo o incorporación. DF-060 conserva este alcance de lectura sobre el PDF vigente y su firma después de formalizar, incluido el seguimiento de incorporación. Aprobada por Carlos para UX-04-FIX01 y aceptada funcionalmente (8/8) junto al cierre visual de UX-04 (3/3). El expediente documental UX-DOC-01 queda cerrado. La evidencia técnica y la deuda permanecen en [continuidad](CONTINUIDAD_GESTION_RRHH.md).


| Concepto | Responsabilidad funcional y relación |
|---|---|
| Ausencia | Hecho o solicitud del funcionario y unidad de dotación; en Fase 2 puede originar un respaldo administrativo según DF-042. Posee trámite e historial propios. |
| Respaldo y versiones | Identidad estable, período autorizado, procedencia y cambios versionados; puede derivar de ausencia o ingreso externo excepcional. |
| Petición | Demanda de uno o varios respaldos; admite satisfacción parcial y saldo. |
| Asignación | Decisión de Gestión de Personas que habilita a la unidad receptora a utilizar un respaldo concreto. |
| Reserva exclusiva de respaldo | Bloquea el respaldo asignado para un borrador de contratación, antes del consumo. |
| Reserva de persona | Control separado sobre candidato y período efectivo. |
| Contratación y consumo | Trámite que vincula un único respaldo, candidato, destino y cobertura; el consumo íntegro se produce al validar y registrar el memorándum firmado de la versión vigente (DF-060). |
| Documento, versiones y firma | Cada contratación genera documento propio; las versiones previas a firma permanecen; referencia, fecha y archivo firmado se registran manualmente mientras no haya integración. |
| Confirmación y dotación | Jefatura de destino informa fecha efectiva y fecha de registro; el sistema crea un único vínculo de dotación asociado al trámite, con fecha efectiva y término autorizado. |
| Rectificación | Acto autorizado que añade evidencia y enlaza el hecho rectificado; no reescribe el pasado. |

**Situaciones funcionales del respaldo:** pendiente de aprobación, disponible, asignado, reservado, en tramitación y utilizado. Estas etiquetas describen su vista de negocio, **no** obligan a persistir seis estados independientes: parte puede derivarse de aprobación, asignación, reserva, contratación y firma. Un cierre administrativo y una situación «en rectificación» son **propuestas excepcionales**, pendientes de reglas de entrada, salida y autoridad. Se debe definir una sola fuente de verdad por hecho y derivar la disponibilidad visible de hechos consistentes; no duplicarla en columnas contradictorias.

## Compatibilidad y decisiones anteriores

Los trámites V2 sin `solicitudes_contrato` y los V3 ya creados conservan IDs, datos, permisos y flujo vigente. No se inventan ausencias históricas, no se reconstruyen respaldos antiguos y no se modifican registros existentes por aprobar esta especificación. Toda eventual convivencia o migración aditiva necesitará plan y pruebas propios.

Las decisiones anteriores P0/P1 sobre separación de unidades, continuidad por Solicitante autorizado, trazabilidad, candidato opcional **en ausencia o borrador**, prohibición de edición normal tras aprobación y búsqueda contextual siguen compatibles. **DF-024 precisa** que una contratación nueva sin candidato no se envía, mientras el V3 actual permite enviar/aprobar una solicitud transitoria sin candidato: el flujo histórico se conserva y el punto de entrada V3.1 debe delimitarse antes de construirlo. **DF-004/025 sustituyen para el flujo nuevo** el alta inmediata de dotación tras formalización V2; V2 histórico no cambia. **DF-002/018 separan para el flujo nuevo** reserva temprana y consumo por validación de evidencia conforme a DF-060 respecto del compromiso histórico V3. La selección administrativa posterior de candidato de P0-07 exige evaluación frente a DF-024 y los nuevos estados. El contenido de documento V3 y las rectificaciones integrales continúan pendientes.

**LB-V3-01:** 442 pruebas aprobadas y 2.918 aserciones en SQLite aislado; Pint conforme en 269 archivos. Las tres pruebas especiales de concurrencia MySQL no se ejecutaron. La validación visual humana de UX-A/UX-B sigue pendiente: debe revisarse el formulario actual con el nuevo alcance y decidir si se conserva, adapta o sustituye por flujos separados. No se declara cerrado UX-A/UX-B ni se consideran esas pruebas aceptación de V3.1.

## Hoja de ruta preliminar y criterios de salida

| Fase | Dependencia y condición observable propuesta | Verificación futura y riesgo principal |
|---|---|---|
| V3.1-0 · Consolidación | Esta especificación coherente y revisada por el responsable. | Enlaces, decisiones, alcance y diff; no acredita funcionamiento. |
| V3.1-1 · Ausencias | Tras resolver actos de aprobación y documento: ausencia con/sin candidato y ruta de autorización diferenciada. | Policies, transiciones, historial y acceso al expediente; riesgo de exposición de datos. |
| V3.1-1D · Integración y bandejas | Fase 1 cerrada funcionalmente el 15-12-2026; consulta histórica y bandejas con acceso mínimo por perfil. | Evidencia y observaciones en continuidad; UX-1D-01 queda diferida. |
| V3.1-2 · Banco de Respaldos | Cerrada con observaciones visuales; depende de ausencia aprobada y reglas de procedencia. Disponibilidad y alta externa excepcional auditadas. | Validación técnica MYSQL-QA-03 favorable; UX-F2-01 diferida. |
| V3.1-3 · Peticiones/asignaciones | Cerrada con FIX01: petición parcial, asignación directa individual y liberación con motivo, sin doble asignación. | QA SQLite 526/3.674, MySQL 8.4 Fase 3 3/77 y revisión humana RH01–RH04 10/10 conformes; privacidad genérica corregida. |
| V3.1-4 · Contrataciones/reservas | Cerrada con FIX01–FIX03 y RH01–RH04 aceptados: el borrador reserva respaldo, el envío exige candidato y GP decide hasta aprobación para documento o cancelación. | Validación final SQLite 538/3.763, Pint 337 y diff conforme; no se repitió concurrencia MySQL al no cambiar sus reglas. Historial, permisos y separación de reserva y asignación verificados. |
| V3.1-5 · Documentos/formalización | DF-060 resuelta y aceptada en DEV. Gestión de Personas valida la evidencia vigente y consume el respaldo completo. | Reserva personal hasta el ingreso. Seguimiento manual y DT-F5-01 vigente. |
| V3.1-6 · Incorporaciones/rectificaciones | Fase 6 aceptada en DEV. A la trayectoria ya aceptada se suman confirmación por jefatura, alta efectiva, retraso y no presentación. Cada aviso conserva su estimación histórica opcional tras confirmar. | RH01–RH04 19/19. DF-029 y DT-F6-01 pendientes. |

Cada fase exige aprobación humana independiente de alcance, archivos, migraciones, verificaciones y entorno. No se incluyen SIRH, Connect, microservicios ni Kubernetes.

## Decisiones aún pendientes

1. Secuencia transaccional de DF-006 frente a DF-001 y DF-018: momento de creación, asignación y reserva de respaldo con candidato, y tratamiento de rechazo.
2. Acto, actor y evidencia de cierre de ausencia sin candidato (DF-007); no asumir firma.
3. Efectos y autoridad de rectificación de ausencia sobre respaldos ya asignados, reservados, en trámite o consumidos.
4. Eventual migración o integración funcional futura de respaldos históricos V3: Fase 2 los conserva separados y bloquea conflictos según DF-045.
5. Contenido, autoridad y plantillas definitivas de documentos; valor probatorio de referencia y archivo de firma registrados manualmente.
6. Procedimiento de cierre administrativo de respaldo y de recuperación excepcional, incluida decisión sobre contratación original y aviso a afectados.
7. Validación de concurrencia e integridad en MySQL 8.4 aislado; Fase 2 usa exclusión compartida por funcionario y restricciones de identidad.
8. Matriz detallada de permisos para fases posteriores; Fase 2 establece permisos específicos y autoridad de jefatura GP conforme a DF-043.
9. Requisitos normativos e institucionales aplicables, a validar con responsables competentes antes de convertirlos en restricciones del sistema.
