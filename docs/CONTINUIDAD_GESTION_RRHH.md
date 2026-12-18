# Continuidad de Gestión RRHH

## Estado vigente y deuda técnica — 17-12-2026

**Cierre consolidado V3.1 Fase 4 — 17-12-2026:** Carlos confirmó la aceptación humana de RH01–RH04 y FIX01–FIX03: creación, edición y envío, selección de candidato y profesión, devolución, corrección, reenvío, aprobación GP, antecedentes e historial, rechazo de reservas incompatibles y cancelación liberando la reserva contractual mientras permanece la asignación. La revisión técnica final del diff no identificó cambios de FIX01–FIX03 en las reglas de reserva, liberación o bloqueo ya verificadas; no se repitió concurrencia MySQL. La suite general SQLite aislada terminó con **538 pruebas aprobadas, 3.763 aserciones y 11 pruebas MySQL opcionales omitidas**; Pint `--test` conformó **337 archivos** y `git diff --check` terminó sin errores. Dictamen técnico **favorable** para el alcance de Fase 4. En DEV, `TR-2026-000015` conserva `APROBADA_PARA_DOCUMENTO`, su asignación activa y ambas reservas activas como punto de partida de Fase 5. Permanecen DT-F2-01–03, UX-F2-01–02 y UX-1D-01. Fase 5 requiere diseño y aprobación funcional propios; no se modificó DEMO.

**FIX03 de revisión humana — 17-12-2026:** se amplió la vista contractual para Gestión de Personas con solicitante, solicitud vinculada o asignación directa, respaldo, períodos, candidato, condiciones y situación de reservas. El historial muestra únicamente eventos persistidos con actor, fecha, acción, estado y observación disponible. Se precisaron las dos opciones de cancelación de DF-054. Se corrigió el selector de profesiones: el servidor entrega las opciones activas de todos los estamentos y el navegador filtra al cambiar selección; la validación del servidor conserva la compatibilidad. No cambiaron las reglas de reserva, liberación o bloqueo. La prueba HTTP focalizada registró 12 pruebas y 88 aserciones. DEV ya tenía la migración Fase 4 aplicada al revisar su estado; las 12 cuentas usan `example.test`. La solicitud HTTP interna de lectura como Gestión de Personas devolvió 200 y mostró `TR-2026-000015`, períodos e historial. Ese contrato continúa `APROBADA_PARA_DOCUMENTO`, con asignación y ambas reservas activas. La aceptación humana se registró en el cierre consolidado anterior; DEMO no se modificó.

La **Metodología de Desarrollo Optimizada NEXO Workstation v2.0** de [AGENTS.md](../AGENTS.md) rige las fases siguientes. Fases 1 y 2 están aceptadas; el commit consolidado de Fase 2 es `a3ba952`. **Carlos aceptó técnica y funcionalmente la Fase 3 y FIX01 el 17-12-2026**, con RH01–RH04 y 10/10 comprobaciones humanas conformes. Fase 4 quedó aceptada con FIX01–FIX03; fases 5 y 6 requieren diseño y aprobación propios. DEMO no se actualizó.

**Desarrollo V3.1 Fase 4 autorizado — 17-12-2026:** el responsable aprobó DF-051–DF-055 y la implementación de contratos y reservas desde asignaciones activas sobre `feature/v2-base-limpia`, HEAD inicial `4b766d8`. El incremento en trabajo crea trámite contractual, reserva exclusiva de respaldo, reserva separada de candidato, flujo de corrección y aprobación GP hasta `APROBADA_PARA_DOCUMENTO`, cancelación con liberación controlada y rutas funcionales propias. Se conserva el aislamiento de consultas genéricas y del Administrador técnico. Las pruebas y el dictamen del Desarrollador se informan en la transferencia; esta entrada no acredita validación independiente ni aceptación humana. DEV y DEMO permanecen sin cambios en esta intervención. La deuda previa DT-F2-01–03, UX-F2-01–02 y UX-1D-01 se conserva.

MYSQL-QA-03 acreditó aislamiento DEV/QA mediante UUID distintos, redes y volúmenes separados, correspondencia de 402 archivos de fuente y QA, esquema y storage QA nuevos, permisos `performance_schema`, dependencias y recursos disponibles, y ausencia de configuración cacheada. La corrida final SQLite Feature y Unit pasó **519 pruebas, 3.604 aserciones, cero fallos** (4 omisiones MySQL opcionales); MySQL 8.4 pasó **1 prueba, 248 aserciones, cero fallos**; Pint conformó **308 archivos**. Se acreditaron ambos órdenes concurrentes Banco/V3, espera real por bloqueo, integridad y compensación documental. No repetir sin cambio relevante o causa técnica. La primera preparación de SQLite tomó variables MySQL del contenedor QA; se aisló el proceso y la corrida final fue conforme. Un caso de autorización falló en una corrida intermedia y pasó aislado, en su archivo completo y en la corrida final; su causa sigue sin confirmar.

**DEV habilitado para revisión humana:** la procedencia de los 13 registros de personas iniciales se acreditó con el marcador del seeder ficticio V3 y la identidad ficticia administrativa; las 6 cuentas iniciales usan `example.test`. Se generó un respaldo local protegido previo a la migración y se restauró en un esquema QA exclusivo: 43 tablas y conteos principales recuperados, con checksums iguales para las 42 tablas estables; `sessions` cambió durante la operación normal de DEV. Se aplicaron incrementalmente las tres migraciones de Ausencias y la del Banco, y solo los seeders necesarios de roles/permisos, fundamentos, motivos y Banco. El frontend compiló. Se crearon tres cuentas y escenarios ficticios; las 13 personas y los 4 trámites iniciales permanecieron. Acceso autenticado y rutas de revisión respondieron correctamente, el PDF privado se descargó al autorizado y se rechazó al solicitante con 403. Las credenciales se mantienen fuera del repositorio en `/home/carlos-ferreira/desarrollo/credenciales/gestion-rrhh-dev.txt` (directorio 700, archivo 600). No se modificó DEMO ni producción.

**Registro central de deuda técnica y funcional:**

| ID | Observación e impacto | Resolución recomendada |
|---|---|---|
| DT-F2-01 | Deadlock real diferido; el reintento simulado y la exclusión concurrente están acreditados, pero el escenario real no queda cerrado. | Evaluar cuando Fase 3 o una operación concurrente nueva altere el riesgo. |
| DT-F2-02 | Fallo intermitente de autorización en una corrida SQLite, no reproducido en archivo ni corrida final. | Investigar si reaparece; conservar evidencia de la corrida. |
| DT-F2-03 | Avisos de dependencias pendientes de clasificación; impacto funcional no acreditado. | Clasificar antes de actualizar dependencias o preparar producción. |
| UX-F2-01 | Presentación visual y experiencia general del Banco mejorables según revisión humana; no bloquea el uso funcional acreditado. | Diseñar y validar mejora visual en una intervención posterior autorizada. |
| UX-F2-02 | Selector de funcionarios pendiente de evaluación funcional específica. | Evaluar cuando se revise la búsqueda y selección en el siguiente incremento pertinente. |
| UX-1D-01 | Rediseño global del Dashboard diferido desde Fase 1. | Planificar en la etapa posterior de experiencia global. |

**Cierre V3.1 Fase 3 y FIX01 — 17-12-2026.** El responsable aceptó RH01 (crear y enviar), RH02 (cobertura parcial y total con dos respaldos), RH03 (asignación directa y privacidad del receptor) y RH04 (liberación con motivo, saldo e historial): **10/10 comprobaciones conformes**. La observación inicial de RH03 ocurrió antes de realizar la asignación; después de asignar, la unidad receptora visualizó el respaldo sin antecedentes reservados. No hay defecto pendiente ni se requiere FIX02. FIX01 cerró la exposición de `SOLICITUD_RESPALDO` en consultas, filtros, contadores, dashboard, detalle y adjuntos genéricos; el permiso `tramites.ver_todos` y el Administrador técnico no conceden acceso funcional.

**Evidencia técnica consolidada:** validación independiente en QA: suite SQLite **526 pruebas aprobadas, 3.674 aserciones**, con 7 pruebas MySQL opcionales omitidas en esa corrida; MySQL 8.4 Fase 3 en esquema exclusivo nuevo **3 pruebas aprobadas, 77 aserciones**, incluidos ambos órdenes entre asignación y corrección con espera real, doble asignación y último cupo; Pint `--test` **323 archivos conformes** y `git diff --check` sin errores. No se repitieron las pruebas históricas especializadas no afectadas. Antes de habilitar DEV se generó un respaldo protegido, se restauró en QA y coincidieron 48 tablas y los conteos comprobados. En DEV se aplicaron solo la migración incremental y los seeders necesarios de Fase 3; los registros previos se preservaron. Se prepararon cuentas y datos ficticios, se verificaron login, rutas y permisos por HTTP; credenciales fuera del repositorio. No se modificó DEMO ni producción.

**Transferencia al Arquitecto:** planificar Fase 4, Contratos y reservas, a partir de DF-048–DF-050 y del comportamiento aceptado de asignación y liberación. Conservar DT-F2-01–DT-F2-03, UX-F2-01, UX-F2-02 y UX-1D-01; el cierre de Fase 3 no resuelve esas deudas. Definir alcance, criterios observables, integridad de la reserva y aprobación funcional propia antes de desarrollar.

**Revisión humana de Fase 2:** (1) registro desde ausencia aprobada, conforme; (2) propuesta externa y autorización competente, conforme; (3) corrección, evidencia e historial, conforme; (4) experiencia general del Banco, mejorable. La observación visual queda en UX-F2-01. La aceptación comunicada corresponde a Fase 2; no autoriza implementar Fase 3 sin su aprobación funcional propia.

## Implementación en verificación — V3.1 Fase 2 · Banco de Respaldos, 15-12-2026

**Autorización humana:** mensaje «NEXO RRHH — Implementación V3.1 Fase 2: Banco de Respaldos», 15-12-2026, conforme al contrato técnico y DF-042–DF-047 aprobadas. Base: `feature/v2-base-limpia`, HEAD `3f9b9d342c7c9980379749b286fe992e202713c6`, árbol inicial limpio. Se autorizan código, migraciones nuevas, pruebas focalizadas en SQLite `:memory:` y documentación; no se autorizan migraciones o seeders en bases persistentes, MySQL QA, DEMO, suite general, commit ni push.

El incremento añade identidad, versiones, procedencia interna y externa, autoridad GP específica, evidencia privada, filtros y trazabilidad. El Banco se mantiene separado de `respaldos_transitorios`; los caminos de escritura de V3 y del Banco contrastan solapamientos con una exclusión por persona compatible. Las correcciones externas pendientes conservan la versión vigente hasta la decisión. Los resultados finales y limitaciones se entregan en conversación al Tester; esta entrada no implica aceptación funcional, validación de concurrencia MySQL ni aptitud productiva.

## Cierre funcional de V3.1-1D y Fase 1 — 15-12-2026

**Decisión humana:** mensaje «NEXO RRHH — Cierre formal de V3.1-1D y Fase 1», 15-12-2026. El responsable acepta funcionalmente V3.1-1D y cierra la Fase 1 con observaciones visuales diferidas. Conserva FIX01 y FIX02; el rediseño global del Dashboard se difiere y **UX-1D-01 permanece como deuda de experiencia de usuario**, no como incidencia resuelta. Base Git contrastada: rama `feature/v2-base-limpia`, HEAD `edf718620c43143a1085e55787b5fa6ee1069c33`; los cambios de 1D, FIX01 y FIX02 siguen sin commit. Este cierre documental no concede autorización para implementar la Fase 2, migrar, probar con efectos, modificar DEMO, crear commit ni hacer push.

**Alcance y evidencia aceptada:** bandejas de Ausencias por función, filtros, paginación, indicadores, consulta histórica de solo lectura y controles DF-036/DF-037. Feature y Unit aisladas en SQLite `:memory:`: **501 pruebas aprobadas, 3.496 aserciones, cero fallos**; Pint `--test`: **292 archivos conformes**. FIX01 redujo de **6.079 a 85 consultas SQL** la medición de 1.000 solicitudes ficticias de jefatura en SQLite. La validación humana confirmó bandejas, filtros, paginación, historial, roles múltiples y seguridad. FIX02, que simplifica la sección de Ausencias del Dashboard, está instalado en DEMO permanente. Son evidencias de validaciones anteriores comunicadas y aceptadas por el responsable; esta actualización documental no repite pruebas ni acredita MySQL o producción.

**Observaciones visuales y RH06-B:** la revisión visual humana de FIX02 constató que el problema global del Dashboard persiste: Reemplazos ocupa demasiado espacio y relega tareas de Ausencias aunque no tenga pendientes. La revisión visual de los escenarios del panel tras el despliegue no consta como completada; el enlace «Mis trámites» para Gestión de Personas puede resultar ambiguo porque lleva al listado general que excluye Ausencias. RH06-B se registra como incidencia **no reproducida** tras revalidación técnica y humana de la competencia; la causa del reporte original no está confirmada y no se modifica el motor de autorizaciones. Durante el retiro temporal de `Jefatura` a la cuenta 7, la evidencia técnica mostró pérdida de la competencia sobre `TR-2026-000018`, caída de «Por decidir» de 1 a 0 y de «Historial» de 3 a 0, y recuperación de la competencia del titular. Esa comprobación visual en navegador durante el retiro quedó pendiente. Restaurado el rol, la revalidación técnica observó HTTP 200 para la cuenta 7 y HTTP 403 para el titular en la ruta de decisión con `public_id` correcto; el responsable informó revalidación humana sin doble competencia.

**Evolución y pendientes:** la propuesta de interfaz NEXO Platform conserva Dashboard integrado, tareas globales prioritarias, navegación lateral adaptable, componentes compartidos, términos explícitos y estados vacíos compactos. DF-038–DF-041 son propuestas diferidas, sin aprobación funcional individual ni permiso de implementación. Permanecen la compatibilidad efectiva con MySQL 8.4, las tres pruebas históricas de concurrencia MySQL en entorno aislado, el rendimiento integral del Dashboard, la publicación remota en GitHub y las observaciones históricas de fases anteriores. No se declara preparación para producción. **Siguiente incremento funcional: Fase 2 — Banco de Respaldos**, sujeto a planificación y autorización independientes de alcance, archivos, migraciones, acciones, verificaciones y entorno. La transferencia al Desarrollador para preparar el commit consolidado no constituye permiso de commit.

## Cierre aceptado V3.1-1C, FIX01 y FIX02 — 10-12-2026

**Decisión humana:** el responsable declara V3.1-1C aceptada funcional y técnicamente en el alcance validado, según el mensaje «NEXO RRHH — Cierre formal V3.1-1C». Base: rama `feature/v2-base-limpia`, HEAD `1b3102722a7a30660e244d14d5eedd5a628ca361`; la implementación, FIX01 y FIX02 permanecen sin commit. Este cierre documental no autoriza código funcional, pruebas nuevas, intervención en DEMO, commit ni push, y no certifica preparación para producción.

**Alcance implementado y aceptado:** DF-033–DF-035 y las precisiones DF-033-A/DF-035-A para Ausencias. La solicitud ordinaria se envía a la jefatura competente resuelta desde la dotación: subrogante vigente antes que titular habilitado y, si corresponde, superior competente; se excluye la propia ausencia y se bloquea el envío sin autoridad. La modalidad previamente autorizada exige referencia y pasa directamente a Gestión de Personas, sin registrar una autorización interna ficticia. La resolución inicial se conserva al enviar y la autoridad efectiva se recalcula al decidir; el historial registra cambios, actor, fechas, observaciones y transiciones. Gestión de Personas valida con rol y permiso específicos sin necesitar acceso operativo individual a la dotación. Las devoluciones permiten guardar correcciones sin cambiar el estado y reenviar datos validados y persistidos en la misma transacción que la transición; una falla revierte antecedentes, estado e historial. La revisión amplía antecedentes según autorización, mantiene separado el resumen jerárquico del expediente y muestra mensajes de confirmación vinculados a la cuenta que actuó.

**Aceptación y evidencia comunicadas:** suite Feature y Unit en SQLite `:memory:` con **493 pruebas, 3.406 aserciones y cero fallos**; Pint `--test` conforme en **290 archivos**; **40/40 comprobaciones humanas finales de FIX02** conformes. RH01–RH07, incluidos RH07-A y RH07-B, se informan completados por el responsable. F01–F04 quedaron resueltos. F05 no se reprodujo tras revalidación humana y no tiene causa raíz confirmada. F06 corresponde al filtro esperado de pendientes: `TR-2026-000009` fue autorizado por la cuenta del subrogante, luego validado por la cuenta de Gestión de Personas y quedó `APROBADA`; el historial técnico identifica cuentas, no a las personas que operaron las sesiones. DEMO-01 quedó resuelta al asegurar lectura del código por `www-data`, proteger configuración sensible y comprobar rutas autenticadas. DEMO permanente fue actualizado y se informó operativo. Estas cifras y comprobaciones pertenecen a la validación previa y a la aceptación humana; no se repiten en este cierre documental.

**Límites y siguiente fase:** falta comprobar compatibilidad efectiva con MySQL 8.4 y ejecutar las pruebas históricas de concurrencia MySQL en entorno aislado. La pantalla 403 institucional, consulta histórica y organización de bandejas permanecen pendientes; estas últimas pertenecen a **V3.1-1D — Integración y bandejas**, que requiere autorización independiente de alcance, archivos, acciones y verificaciones. La publicación remota sigue pendiente por autenticación GitHub. Continúan los pendientes históricos documentados, incluidos accesibilidad avanzada y observaciones de UX V3. El cierre no incorpora respaldos, contrataciones, reservas, documentos nuevos ni integraciones, ni acredita aptitud productiva.

## Transferencia de implementación V3.1-1D — 11-12-2026

Se implementan bandejas de Ausencias por función, indicadores de Dashboard, filtros y detalle histórico de solo lectura conforme a DF-036/DF-037. `ausencias.ver_historial` se concede a Gestión de Personas, Solicitante y Jefatura; cada lectura exige además el alcance específico. La autorización de 1C y los trámites V2/V3 conservan sus fuentes de verdad. Estado: pendiente de verificación independiente y aceptación humana. La evidencia de pruebas focalizadas y limitaciones se entrega en conversación; no se interviene DEMO, MySQL persistente, commit ni push.

## Entrada histórica — ajuste final V3.1-1C-FIX02 antes de aceptación, 10-12-2026

**Base y alcance:** rama `feature/v2-base-limpia`, HEAD `1b3102722a7a30660e244d14d5eedd5a628ca361`; se conservan los cambios sin commit de 1C, FIX01 y FIX02. Se precisan mensajes y encabezado del listado, y se incorpora una prueba focalizada del rollback por falta de permiso de envío durante el reenvío combinado. No se modifica la resolución de autoridad ni se amplían permisos. La aceptación corresponde al responsable humano tras la validación final del Tester.

**F05:** en la revalidación humana el subrogante de Gestión de Personas accedió a `TR-2026-000009` y `TR-2026-000010`. El HTTP 403 original no volvió a reproducirse. La inspección de solo lectura no acreditó vencimiento de la subrogancia; la causa raíz del 403 permanece sin confirmar. No se atribuye a una modificación de permisos ni a un defecto funcional demostrado.

**F06:** la base DEMO mostró que `TR-2026-000009` pasó de `ENVIADA_JEFATURA` a `ENVIADA_GESTION_PERSONAS` mediante `AUTORIZAR_JEFATURA` del subrogante (usuario 7; autoridad inicial: titular, responsabilidad 2; autoridad efectiva: subrogante, responsabilidad 4). Luego el revisor de Gestión de Personas (usuario 2) registró `VALIDAR_GP` y el trámite quedó `APROBADA`. Su exclusión posterior del listado de pendientes es el comportamiento esperado: la cuenta GP solo dispone del permiso funcional de decisión en la etapa correspondiente, conforme a DF-035-A. El historial identifica la cuenta que actuó, no a la persona que utilizó su sesión.

**Alcance pendiente:** la consulta histórica de Ausencias y la organización de bandejas pertenecen a V3.1-1D; requieren alcance y autorización propios. Este ajuste no crea lectura histórica para GP ni altera el resumen jerárquico o el acceso al expediente.

## Entrada histórica — implementación V3.1-1C antes de validación independiente, 09-12-2026

**Base:** rama `feature/v2-base-limpia`, HEAD inicial `1b3102722a7a30660e244d14d5eedd5a628ca361`. V3.1-1B permanece aceptado localmente; su push sigue pendiente por autenticación SSH. El responsable autorizó implementar 1C y resolvió DF-033-A/DF-035-A. Se añadieron estados y transiciones propios de AUSENCIA, resolución dinámica de jefatura desde dotación, envío y reenvío, decisión de jefatura, validación de Gestión de Personas, devolución observada y trazabilidad de autoridad inicial y efectiva. La modalidad previamente autorizada va directamente a Gestión de Personas sin inventar una decisión de jefatura.

**Estado de verificación:** pruebas focalizadas SQLite `:memory:`, Pint y revisión de diferencias se informan en la transferencia del Desarrollador; la suite general y aceptación corresponden al Tester. No se aplicó la migración a una base persistente, ni se modificó DEMO, ni se realizó commit o push. V3.1-1C aún no está aceptado.

**Pendientes conservados:** validación efectiva en MySQL 8.4 antes del despliegue; concurrencia histórica MySQL; accesibilidad avanzada y observaciones históricas de pruebas y UX V3. No se incluyen banco, contrataciones, reservas, documentos, firma ni SIRH.

## Entrada histórica — cierre consolidado de Gestión de Ausencias V3.1-1B, 09-12-2026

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
## V3.1 Fase 3 — desarrollo autorizado, 16-12-2026

El responsable humano aprobó DF-048–DF-050 y autorizó la implementación completa de solicitudes y asignaciones en QA, sin migrar DEV, actualizar DEMO ni realizar commit o push en esa etapa. El desarrollo incorporó solicitud homogénea por unidad y período, saldo derivado de asignaciones activas, asignación directa, liberación con motivo, consulta mínima por unidad y restricciones de exclusión. La evidencia inicial de desarrollo fue de 6 pruebas SQLite nuevas (47 aserciones), 63 pruebas focalizadas de Banco y Ausencias (598 aserciones) y una prueba MySQL 8.4 de concurrencia (32 aserciones) con espera efectiva; Pint conformó 22 archivos afectados. El cierre y la evidencia final se registran en el estado vigente anterior.
