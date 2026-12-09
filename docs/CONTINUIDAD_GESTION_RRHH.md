# Continuidad de Gestión RRHH

## Entrada actual — cierre consolidado de Gestión de Ausencias V3.1-1B, 09-12-2026

**Decisión humana:** el responsable funcional aprueba el cierre de B06 y V3.1-1B. Base local verificada: rama `feature/v2-base-limpia`, HEAD `2a4dc7d`; los cambios de 1B permanecen sin commit. Esta entrada registra la aceptación comunicada, sin atribuir a la documentación una nueva ejecución de pruebas ni un despliegue.

**Alcance aceptado:** formulario y borrador de Ausencias, selector contextual de funcionarios con dotación vigente, búsqueda por nombre, apellido y RUT, paginación, conservación de identidad y confirmación explícita de cambios. La visibilidad jerárquica del resumen se diferencia del acceso al formulario y al expediente; se mantienen autorización, alcance organizacional y minimización de datos. La validación humana confirmó selector, contexto único, visibilidad jerárquica, privacidad, paginación, diseño adaptable y accesibilidad básica. UX01, UX02, UX04, UX05, UX06, UX07 y UX08 están cerrados; UX03 queda diferido y UX09 no fue reproducible tras revalidación.

**Evidencia aceptada:** suite Feature y Unit aislada en SQLite `:memory:` con **479 pruebas, 3.264 aserciones y cero fallos**; Pint `--test` conforme en **285 archivos**. Las tres pruebas históricas de concurrencia MySQL fueron excluidas. Estas cifras corresponden a la validación independiente anterior, no a una nueva ejecución durante este cierre documental.

**Pendientes para la siguiente fase o el despliegue:** validación efectiva en MySQL 8.4 antes del despliegue; concurrencia histórica MySQL en entorno aislado; accesibilidad avanzada; observaciones históricas de pruebas y UX V3. V3.1-1C queda preparada como siguiente fase, sujeta a alcance y autorización propios. Este cierre no acredita migraciones, cambios en DEMO permanente, commit ni push.

## Entrada histórica — cierre de fundamentos de Gestión de Ausencias V3.1-1A, 08-12-2026

**Trabajo:** V3.1-1A y FIX01. **Estado:** incremento aceptado por el responsable humano con observaciones no bloqueantes. Base de implementación: rama `feature/v2-base-limpia`, HEAD `425318b5cebc3efc9e835a2a5268bae8d1c1b306`. Se incorporaron fundamentos internos de borradores de ausencia, catálogo de motivos inicialmente vacío, autorización específica y filtros que impiden la exposición transversal de AUSENCIA. No se habilitaron rutas ni formularios públicos. Los criterios A01–A07 se declararon cumplidos en la segunda validación independiente; H-01, H-02 y O-01 quedaron resueltos mediante FIX01.

**Nueva línea base automatizada:** suite Feature y Unit aislada en SQLite `:memory:`: **456 pruebas aprobadas, 2.995 aserciones y 0 fallidas**. Pint `--test`: **279 archivos conformes**; `git diff --check`: sin errores. La ejecución focalizada de FIX01 (43 pruebas, 199 aserciones) forma parte de la suite general y no se suma a ella. Las pruebas especiales `PeriodosMysqlConcurrenciaTest.php`, `AprobarTransitorioMysqlConcurrenciaTest.php` y `AnularTransitorioMysqlConcurrenciaTest.php` no se ejecutaron; la concurrencia MySQL permanece pendiente de validación aislada antes de activar nuevos mecanismos concurrentes.

**Observación no bloqueante:** `DashboardJefaturaTest.php`, `AlcanceSolicitudReemplazoTest.php` y `ReemplazosV2CWorkflowTest.php` contienen consultas de `BORRADOR` sin delimitar el tipo de trámite. Pasaron en la suite actual, pero dependen del orden del catálogo y deben tratarse en una intervención autorizada. Esta aceptación no acredita despliegue ni ejecución de migraciones o seeders sobre bases persistentes; ninguna de esas acciones se realizó en esta intervención. V3.1-1B requiere autorización independiente.

## Entrada histórica — especificación NEXO RRHH V3.1, 08-12-2026

**Trabajo:** V3.1-0. **Perfil:** Arquitecto. **Estado:** consolidación documental preparada, pendiente de revisión y aceptación humana. **Autorización:** mensaje «NEXO RRHH — V3.1-0, Consolidación de especificación funcional», limitado a crear la [especificación funcional canónica](NEXO_RRHH_ESPECIFICACION_FUNCIONAL_V3.1.md) y actualizar referencias en README, este documento y [decisiones funcionales](DECISIONES_FUNCIONALES_RRHH.md). No autoriza implementación, pruebas funcionales, migraciones, commit ni push.

**Base al iniciar:** rama `feature/v2-base-limpia`, HEAD `f6188ce`, árbol limpio. La evaluación de impacto V3.1 recomendó evolución híbrida incremental; DF-001 a DF-029 y las reglas complementarias se consolidan en la especificación nueva, conservando los históricos V2/V3 y la [arquitectura institucional v0.1](NEXO_PLATFORM_ARQUITECTURA_V0.1.md). README mantiene la descripción del código vigente.

**Línea base LB-V3-01 comunicada:** 442 pruebas aprobadas, 2.918 aserciones y 269 archivos conformes con Pint; tres pruebas especiales de concurrencia MySQL no ejecutadas. La validación visual humana de UX-A/UX-B está pendiente y el cambio de alcance exige decidir documentalmente qué partes del formulario actual se conservan o adaptan. Esta fase documental no repite pruebas ni cierra UX-A/UX-B. Las entradas posteriores de este archivo son históricas y mantienen su fecha y alcance originales.

**Siguiente responsable y acción:** responsable humano, revisar V3.1-0 y resolver los bloqueos señalados en la especificación antes de aprobar una fase V3.1-1 con permisos propios. Mantener transferencias de esta fase en conversación; no crear ficha de seguimiento sin autorización para ella.

## Nueva entrada de continuidad — arquitectura NEXO Platform v0.1, 07-12-2026

**Trabajo:** NEXO-PLATFORM-ARQ-2026-001 v0.1. **Perfil que entrega:** Arquitecto. **Estado:** arquitectura aprobada por el responsable humano y consolidación documental autorizada; implementación y LB-V3-01 pendientes de autorización separada. La [arquitectura objetivo](NEXO_PLATFORM_ARQUITECTURA_V0.1.md) es la fuente de ADR y dominios; el [README](../README.md) conserva el estado operativo.

La aprobación cubre ADR-S01 a ADR-S09 (**APROBADA ESTRATÉGICAMENTE**), ADR-T01 a ADR-T06 (**APROBADA ARQUITECTÓNICAMENTE**) y COND-01 a COND-03: prioridad Reemplazos V3, verificación previa a refactorizaciones y minimización de datos SIRH. No autoriza migraciones, cambios de código, pruebas con efectos, conexiones externas, commit ni push.

| Elemento comprobado en esta intervención | Resultado y límite |
|---|---|
| Git local inicial | Rama `feature/v2-base-limpia`, `HEAD` `13abf2b nuevo formulario`; árbol limpio, sin archivos modificados ni no rastreados. No se consultó el remoto. |
| UX-A/UX-B | El incremento del formulario V3 y su prueba está incluido en el commit local `13abf2b`. El responsable humano informó que subió esos cambios a GitHub; esta intervención no verificó el estado remoto ni ejecutó pruebas. |
| Validación pendiente | LB-V3-01 debe verificar el incremento funcional y visual, V2 histórico, autorización, estados y expediente en un entorno de pruebas autorizado. La evidencia anterior de P1b/BUG-001 no valida automáticamente UX-A/UX-B. |
| Continuidad | Mantener prioridad de V3. Después de LB-V3-01, delimitar la siguiente fase funcional; memorándum/PDF y formalización V3, candidato definitivo, versiones y rectificaciones siguen pendientes de decisiones propias. |

**Riesgos y siguiente responsable:** no presentar la arquitectura objetivo como implementación, ni el commit local como prueba funcional o confirmación remota. El responsable humano debe revisar esta consolidación y autorizar por separado LB-V3-01 con entorno, comandos, efectos y criterios. La entrada histórica siguiente conserva su fecha, base y evidencia originales; sus frases sobre UX-01 describen el estado del 06-12-2026, no el actual.

**Fecha de referencia:** 06-12-2026, America/Santiago. **Estado:** P1b y BUG-001 aceptados funcionalmente por el responsable humano; cierre técnico sujeto a revisión final del diff, commits y push autorizados. UX-01 no se ha iniciado.

## Base y evidencia

| Elemento | Estado conservado | Límite de verificación |
|---|---|---|
| Git | Rama `feature/v2-base-limpia`; base del cierre P1b/BUG-001 `409132c`. | Se revisó el diff de los nueve archivos de aplicación y pruebas antes de documentar. Los hashes de cierre y el estado final se informan en conversación. |
| Publicación | Push de P1b y BUG-001 autorizado para la rama indicada. | El resultado efectivo se informa en conversación; esta autorización no acredita por sí sola la publicación. |
| P1a | Implementada en el commit `f28ad08`, sobre rol Solicitante y autorizaciones de Reemplazos. | Se inspeccionaron commit y archivos afectados; no se ejecutó la aplicación en esta entrega. |
| Calidad | Suite posterior a BUG-001: 441 pruebas aprobadas, 3 omitidas y 2892 aserciones; Pint: 269 archivos conformes. | Salidas observadas en testing SQLite `:memory:`. Las tres pruebas MySQL de concurrencia no se ejecutaron. |

El responsable autorizó revisar los nueve archivos P1b/BUG-001, verificar BUG-001, Pint y diff, actualizar este documento, [Decisiones funcionales](DECISIONES_FUNCIONALES_RRHH.md) y el README, y crear commits diferenciados con push. No autorizó migraciones, seeders, cambios en datos de desarrollo ni comenzar UX-01.

## Estado funcional

El [README maestro](../README.md) describe el monolito modular Laravel. Reemplazos V2 histórico dispone de borrador, revisión, PDF, formalización administrativa y alta en dotación. Las solicitudes nuevas V3 transitorias tienen contexto organizacional separado, respaldos, períodos, aprobación con compromiso y reserva opcional, y anulación previa al documento con liberación. La generación de PDF y la formalización V3 permanecen pendientes. DocDigital y SIRH son externos y no están integrados. Las matrices P0-01 a P0-07 y P1-01 a P1-03 fueron comunicadas y aprobadas expresamente por el responsable humano y se registran en [Decisiones funcionales](DECISIONES_FUNCIONALES_RRHH.md); su aprobación funcional no acredita implementación.

## Componentes reutilizables

Identidad Persona/User y RUT normalizado; roles y permisos; estructura, responsabilidades y accesos por unidad; dotación histórica; raíz `tramites`, secuencias, transiciones centralizadas e historial inmutable; expediente privado con hash y versiones; plantillas, PDF y snapshots; servicios de períodos y concurrencia de respaldos transitorios. Su reutilización en otro sistema o proceso exige comprobar permisos, alcance y semántica propios, sin copiar reglas de Reemplazos automáticamente.

## Pendientes, dependencias y riesgos

- **P1b:** implementada y validada manualmente por el responsable; criterios y evidencia se detallan abajo.
- **P1c:** pendiente.
- **P2, P3 y P4:** pendientes. La correspondencia P0/P1 ya está registrada; antes de ordenar dependencias de ejecución se requiere el alcance y plan aprobado de esas fases.
- **V3:** memorándum/documento, selección o confirmación administrativa definitiva del candidato, formalización, versiones y correcciones posteriores, además de seguimiento externo, requieren decisiones y fases propias. La aprobación sin candidato no implica contratación de una persona no identificada.
- **Riesgos:** confundir V2 con V3; tratar una regla funcional aprobada como código disponible; perder trazabilidad de datos originales, reservas o versiones; equiparar formalización manual a firma o estado de DocDigital; inferir datos SIRH o efectos contractuales desde ausencia de registros.

## Criterios P1b y evidencia de cierre

Los criterios provienen del plan NEXO-RRHH-P1b v1.0 comunicado por el responsable. La verificación automatizada se hizo en SQLite aislado; el responsable confirmó en navegador creación, envío, búsqueda, devolución, continuidad, restricciones de acceso y aprobación. La revisión técnica del diff no equivale a las pruebas de concurrencia MySQL omitidas.

| Criterio | Condición observable | Evidencia y resultado |
|---|---|---|
| P1B-01 | Un Solicitante con acceso solo a A crea y envía V3 con origen B y destino C activos; no puede indicar solicitante sin alcance. | Pruebas de alcance y flujo V3 aprobadas; creación y envío con unidades externas confirmados manualmente. **Cumplido.** |
| P1B-02 | Origen y destino deben existir y estar activos; funcionario con dotación vigente en origen en la fecha indicada. | Pruebas de unidad inactiva y dotación en origen aprobadas; la inspección confirma rechazo de ID inexistente. **Cumplido con OT-001:** falta prueba específica del identificador inexistente. |
| P1B-03 | Segundo Solicitante de A puede abrir, editar y reenviar; usuario sin alcance en A recibe rechazo. | Pruebas de permiso, alcance, devolución y reenvío aprobadas; continuidad manual confirmada. **Cumplido.** |
| P1B-04 | Solicitante cambia en borrador; tras primer envío, PUT manipulado no cambia solicitud, trámite ni historial. | Prueba de inmutabilidad y reversión aprobada; validación manual confirmada. **Cumplido.** |
| P1B-05 | Selector y búsqueda filtran funcionarios por B y limitan respuesta y carga inicial. | Pruebas de filtrado, límite de 30 y búsqueda fuera de primera página aprobadas; uso manual confirmado. **Cumplido.** |
| P1B-06 | V2 conserva alcance/edición; P1a conserva rol; V3 aprobada no admite edición normal. | Suite de regresión V2/P1a y revisión de Policy aprobadas; bloqueo manual tras aprobación confirmado. **Cumplido.** |

**OT-002:** siguen pendientes las pruebas de concurrencia en MySQL 8.4 aislado para períodos, aprobación y anulación. Las tres se omitieron al no contar con bases vacías autorizadas para migración y seeding.

**BUG-001:** el botón Devolver no enviaba su formulario porque `x-secondary-button` usa `type="button"` por defecto. La corrección declara `type="submit"` y presenta el error de observación junto al campo. Pasaron pruebas V2/V3 de HTML, autorización, estado e historial; el responsable confirmó el funcionamiento en navegador.

**BUG-002 y BUG-003:** posibles defectos equivalentes en los botones Filtrar de Dotación y Buscar de Estructura organizacional. Solo se identificaron por inspección; siguen sin corregir ni verificar en navegador.

**UX-01:** UX-A y UX-B tienen diseño aprobado conceptualmente, pendientes de autorización de implementación. UX-C, automatización del respaldo transitorio, espera decisión funcional. P1c, P2, P3 y P4 permanecen pendientes.

## Próxima acción recomendada

Tras el cierre técnico y la publicación autorizados, la siguiente fase posible es UX-A sobre la nueva base Git. Su implementación requiere autorización separada. Resolver OT-001, OT-002, BUG-002 y BUG-003 según prioridad del responsable; no se incluyen en este cierre.
