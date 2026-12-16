# NEXO Platform — arquitectura objetivo v0.1

**Identificador:** NEXO-PLATFORM-ARQ-2026-001. **Versión:** 0.1. **Aprobación arquitectónica:** responsable humano, mensaje «NEXO Platform — Cierre de arquitectura v0.1 y preparación de línea base», 07-12-2026. **Consolidación documental autorizada:** mensaje «NEXO Platform — Consolidación documental de arquitectura v0.1», 07-12-2026. Esta aprobación no autoriza implementación, migraciones, pruebas con efectos, commit ni push.

## Propósito, alcance y estado real

NEXO Platform es la visión para una plataforma institucional modular de solicitudes, expedientes y trazabilidad. Esta es la **arquitectura objetivo**, no una descripción de capacidades ya operativas. El [README](../README.md) sigue siendo la fuente maestra del comportamiento, instalación y operación vigentes; el [mapa funcional V3](MAPA_FUNCIONAL_V3.md) y las [decisiones funcionales RRHH](DECISIONES_FUNCIONALES_RRHH.md) conservan las reglas de ese módulo.

El repositorio actual es `gestion-rrhh`, una aplicación Laravel con MySQL y Docker Compose. Reemplazos es el primer proceso funcional; V2 histórico dispone de documento y formalización, mientras que PDF y formalización V3 siguen pendientes. No existen módulos funcionales de soporte informático ni integraciones activas con SIRH o DocDigital. La auditoría NEXO-RRHH-AUD-2026-001 y la revisión posterior identificaron acoplamientos RRHH en `Tramite`, `Persona`, `ConsultarTramites` y `TramitePolicy`. Esta definición no acredita pruebas del incremento UX-A/UX-B.

**Continuidad funcional al 16-12-2026:** Fase 1 está aceptada; Fase 2 — Banco de Respaldos está implementada y validada técnicamente en QA, pendiente de revisión y aceptación humana. [Continuidad RRHH](CONTINUIDAD_GESTION_RRHH.md) conserva evidencia, límites y estado Git. La [metodología vigente](../AGENTS.md) regula el trabajo; esta actualización de estado no cambia las ADR ni convierte las fases futuras en capacidades implementadas. README describe el comportamiento disponible por ambiente.

### Propuesta diferida de arquitectura de interfaz

La revisión visual de FIX02 mostró que simplificar Ausencias dentro del Dashboard no resuelve la jerarquía global: el panel de Reemplazos puede ocupar la primera pantalla aun sin tareas pendientes. Se conserva para evaluación posterior la propuesta de un Dashboard integrado que priorice tareas efectivas entre procesos, indicadores compactos y no duplicados, accesos autorizados, navegación lateral adaptable, componentes visuales compartidos, terminología explícita y estados vacíos compactos. Laravel, Blade, Tailwind, Alpine y la identidad visual actual siguen siendo la base propuesta. La presentación no otorga permisos ni modifica DF-032–DF-037, el esquema o el motor de autorizaciones. La propuesta no afirma que existan otros módulos funcionales; cualquier intervención requerirá fase, alcance, archivos y verificaciones aprobados por separado. DF-038–DF-041 continúan como propuestas diferidas sin aprobación funcional individual.

## Identidad del ecosistema

| Nombre | Responsabilidad | Estado en este repositorio |
|---|---|---|
| **NEXO Workstation** | Entorno de desarrollo, agentes de IA, Codex, Git, Docker y metodología de trabajo. | Contexto de trabajo; no es un módulo de la aplicación. |
| **NEXO Platform** | Visión de plataforma institucional modular. | Objetivo aprobado; no equivale a una plataforma con varios módulos operativos. |
| **NEXO Core** | Identidad, personas, organización, responsabilidades y accesos. | Capacidades existentes dentro del monolito; límite modular objetivo pendiente de consolidación. |
| **NEXO Workflow** | Solicitudes, estados, transiciones, expedientes e historial. | Núcleo de trámites existente; conserva referencias específicas a RRHH que deberán evaluarse gradualmente. |
| **NEXO Connect** | Futura interoperabilidad mediante adaptadores y conciliación. | No implementado; no hay conexión SIRH. |
| **NEXO RRHH** | Primer módulo funcional, incluida dotación y Reemplazos. | Reemplazos V2/V3 según el alcance descrito en README. |
| **NEXO Infrastructure** | Infraestructura, despliegue, seguridad operativa, respaldos y monitoreo. | Docker y configuración existen; la denominación no afirma que todas las capacidades operativas estén implementadas. |

## Arquitectura lógica y límites

La arquitectura objetivo es un **monolito modular** en el repositorio actual. Los módulos funcionales consumen Core y Workflow. Core no depende de RRHH ni de Workflow; Workflow no depende de implementaciones RRHH. Connect, cuando se autorice, se comunica con casos de uso de dominio y no escribe directamente en tablas de otros dominios. NEXO Infrastructure sostiene despliegue y operación, sin decidir reglas de negocio.

| Dominio | Entidades y operaciones bajo su responsabilidad | Responsabilidades excluidas |
|---|---|---|
| **Core** | `Persona`, `User`, unidades organizacionales, responsables y accesos; resolver identidad, estructura, vigencias y alcance institucional. | Estados, expedientes, contratos laborales y reglas de Reemplazos. |
| **Workflow** | `Tramite`, tipos, estados, transiciones, historial, adjuntos y documentos comunes; creación, transición autorizada, registro de historial y custodia del expediente. | Elegibilidad laboral, decisión administrativa RRHH y permisos funcionales de un módulo específico. |
| **RRHH** | Dotación y contratos laborales, solicitud de contrato, Reemplazos, respaldos, reservas, revisión, formalización y reglas propias. | Administración general de cuentas y organización; cambiar estado sin el mecanismo central de Workflow. |
| **Connect** | Futuros adaptadores, mapeos externos, procedencia, recepción y conciliación autorizadas. | Declarar una fuente oficial universal, resolver por sí solo conflictos institucionales o alterar tablas ajenas directamente. |
| **Transversal técnico e Infrastructure** | Autenticación HTTP, RBAC, almacenamiento privado, transacciones, configuración, Docker, respaldos y monitoreo según implementación autorizada. | Convertir reglas particulares de RRHH en reglas comunes implícitas. |

La dotación y los contratos laborales permanecen en RRHH. La relación física de un registro RRHH con persona, unidad o trámite no transfiere la propiedad de su regla de negocio. No se propone dividir la base ni mover masivamente archivos para representar estos límites.

## Dependencias, extensión y consistencia

- **Permitido:** RRHH y futuros módulos consumen operaciones de Core y Workflow; el módulo que define un trámite implementa sus validaciones y alcance; una referencia estable a persona, unidad, usuario o trámite conserva su identificador histórico.
- **Prohibido como estado objetivo:** imports de RRHH desde Core; implementaciones RRHH dentro de Workflow; consultas comunes unidas directamente a tablas de Reemplazos; permisos administrativos técnicos que por sí solos concedan acceso funcional a expedientes de otro módulo; SQL de Connect que modifique tablas de Core, Workflow o RRHH.
- **Extensión mínima:** reutilizar el contrato y registro de guards de transición existentes. Añadir una interfaz de visibilidad o consulta por tipo solo cuando un consumidor real lo requiera y después de comparar permisos y resultados V2/V3. Evitar interfaces, repositorios y servicios distribuidos preventivos.
- **Transacciones:** el caso de uso que coordina una operación completa mantiene la transacción; Workflow centraliza transición e historial. Formalización RRHH debe conservar atomicidad entre sus datos y transición. Los archivos privados requieren compensación cuando falla la operación, pues el storage no participa en la transacción SQL.
- **Ciclos:** el contrato de extensión reside en la capacidad común y su implementación en el módulo; la composición se registra en la aplicación. Antes de retirar una relación Eloquent existente, identificar y adaptar sus consumidores y verificar regresiones.

Estas reglas son objetivos. Hoy `app/Models/Tramite.php`, `app/Models/Persona.php`, `app/Actions/Tramites/ConsultarTramites.php` y `app/Policies/TramitePolicy.php` contienen referencias RRHH. Su corrección requiere una fase específica y pruebas, sin alterar el comportamiento de Reemplazos V3.

## Principios aprobados

Evolución incremental; separación de responsabilidades; dependencias controladas entre dominios; reutilización basada en necesidades reales; seguridad desde el diseño; trazabilidad y auditoría; preservación histórica; continuidad operacional; interoperabilidad mediante adaptadores; simplicidad tecnológica y operacional; control humano sobre las intervenciones de agentes.

## Decisiones estratégicas

**Estado de ADR-S01 a ADR-S09: APROBADA ESTRATÉGICAMENTE.** Contexto común: evolucionar el sistema RRHH vigente hacia una plataforma sin interrumpir Reemplazos. Evidencia común: raíz `tramites`, Core parcial y un solo proceso funcional en README y auditoría NEXO-RRHH-AUD-2026-001. La aprobación estratégica no autoriza implementar cada decisión.

| ADR y título | Alternativas consideradas | Decisión y justificación | Consecuencia y riesgo |
|---|---|---|---|
| **ADR-S01 — Visión institucional** | Permanecer como sistema departamental. | Adoptar NEXO Platform para orientar límites compartidos. | Requiere distinguir visión de capacidades actuales; riesgo de anunciar módulos inexistentes. |
| **ADR-S02 — Repositorio** | Crear un repositorio nuevo. | Mantener `gestion-rrhh` para preservar continuidad e historia. | El nombre seguirá siendo específico de RRHH. |
| **ADR-S03 — Monolito modular** | Monolito sin límites o servicios separados. | Adoptarlo como objetivo por compatibilidad con transacciones y operación actual. | Exige disciplina de dependencias. |
| **ADR-S04 — Stack** | Cambiar plataforma técnica. | Conservar Laravel, MySQL y Docker. | Reduce migración tecnológica; requiere mantener el entorno existente. |
| **ADR-S05 — Primer módulo** | Priorizar otro dominio. | Mantener RRHH primero para continuar Reemplazos V3. | Evitar convertir reglas RRHH en reglas universales. |
| **ADR-S06 — SIRH futuro** | Integrar de inmediato o ignorar interoperabilidad. | Preparar su posibilidad sin conexión actual. | Requiere contrato y autoridad de datos antes de importar. |
| **ADR-S07 — Historia** | Renumerar o reconstruir datos. | Preservar identificadores y datos históricos. | Las evoluciones de esquema deberán ser compatibles. |
| **ADR-S08 — Distribución** | Microservicios o Kubernetes ahora. | Postergarlos hasta que necesidades reales los justifiquen. | Mantener límites internos verificables. |
| **ADR-S09 — Segundo módulo** | Generalizar solo desde RRHH. | Validar reutilización con un módulo pequeño. | El piloto debe permanecer acotado. |

## Decisiones técnicas

**Estado de ADR-T01 a ADR-T06: APROBADA ARQUITECTÓNICAMENTE.** Contexto común: la auditoría comprobó capacidades compartidas y acoplamientos RRHH, sin probar un segundo consumidor. La aprobación define dirección; cualquier modificación requiere autorización propia de fase, archivos, acciones y pruebas.

| ADR y título | Evidencia y alternativas | Decisión y justificación | Consecuencia y riesgo |
|---|---|---|---|
| **ADR-T01 — Propiedad de dominios** | `Tramite` y `Persona` exponen relaciones RRHH; dejar todo igual o mover todo de una vez mantendría acoplamiento o elevaría regresión. | Separar responsabilidades Core, Workflow y RRHH gradualmente; dotación y contratos laborales quedan en RRHH. | Adaptar consumidores antes de retirar relaciones; riesgo de romper V2/V3. |
| **ADR-T02 — Extensión concreta** | Existe un guard registrado para Reemplazos; alternativas: condicionales por tipo o interfaces anticipadas. | Reutilizar guards y crear otras interfaces solo ante una necesidad real. | Menos abstracción; vigilar imports inversos y duplicación. |
| **ADR-T03 — Autorización segregada** | `TramitePolicy` mezcla reglas comunes y Reemplazos; alternativa: una sola política con permisos globales implícitos. | Separar permiso por módulo, unidad y solicitud. La administración técnica no otorga automáticamente expedientes ajenos. | Requiere matriz de acceso y pruebas contra exposición cruzada. |
| **ADR-T04 — Consistencia** | La formalización combina expediente, dotación y transición; extraer servicios independientes complicaría consistencia. | Preservar transacciones locales y compensación de archivos. | Conserva garantías; limita extracción remota inmediata. |
| **ADR-T05 — Procedencia externa** | Hay RUT único y origen de dotación, sin contrato general de conciliación; alternativa: usar solo RUT como puente. | Preparar identificadores externos, procedencia y conciliación sin migraciones autorizadas. | Evita sobrescritura implícita; requiere gobierno de conflictos. |
| **ADR-T06 — Piloto** | Solo Reemplazos ejercita el núcleo; alternativa: generalizar sin otro proceso. | Adoptar solicitudes de soporte informático de alcance mínimo como segundo módulo piloto futuro. | Validará límites; evitar expansión a mesa de ayuda completa. |

## Condiciones aprobadas

- **COND-01:** Reemplazos V3 conserva prioridad funcional; la construcción de plataforma no detiene su desarrollo.
- **COND-02:** preservar y verificar repositorio y línea base antes de refactorizaciones.
- **COND-03:** minimizar datos futuros de SIRH a información necesaria y autorizada.

## Seguridad e interoperabilidad

La autorización efectiva debe comprobar cuenta activa, permiso de la operación, módulo, unidad y solicitud en backend. Una facultad técnica de administración no se transforma automáticamente en visibilidad funcional. El acceso al expediente requiere autorización propia; documentos permanecen privados, versionados y con trazabilidad. Toda transición conserva permiso, condición, transacción e historial. La segregación exacta de funciones y el alcance de permisos globales requieren matriz institucional aprobada antes de incorporar otro módulo.

Para SIRH se propone estudiar un contrato de datos mínimo, identificadores externos por sistema, procedencia por dato, vigencias, duplicados, idempotencia, conciliación y resolución humana de discrepancias. **No se asume que SIRH sea fuente oficial de todo dato.** Investigar puede avanzar en paralelo a RRHH sin conexión, migración ni ingestión implícita. Connect futuro llamará casos de uso autorizados y no escribirá directamente tablas ajenas.

## Decisiones institucionales pendientes

Definir autoridad por dato y periodo; tratamiento de identificaciones sin RUT confiable y duplicados; semántica histórica del alcance cuando cambia el árbol organizacional; matriz de permisos globales y segregación; clasificación, retención, acceso y protección de documentos; contrato, frecuencia, campos mínimos y conciliación SIRH. En RRHH siguen abiertas la autoridad y el contenido del memorándum V3, confirmación administrativa del candidato, versiones y rectificaciones, y efectos posteriores al documento. Estas cuestiones no quedan resueltas por aprobar la arquitectura.

## Hoja de ruta y restricciones de implementación

1. Arquitectura v0.1 aprobada.
2. Consolidación documental.
3. Verificación funcional y visual UX-A/UX-B mediante LB-V3-01.
4. Continuidad de Reemplazos V3.
5. Definición detallada de contratos internos y matriz de permisos.
6. Desacoplamiento modular progresivo.
7. Piloto mínimo de soporte informático.
8. Consolidación del portal institucional.
9. Integraciones institucionales autorizadas.
10. Evaluación de escalabilidad según necesidades reales.

La investigación SIRH puede avanzar en paralelo sin bloquear RRHH, bajo COND-03. Cada etapa requiere alcance, archivos, acciones, verificaciones y entorno autorizados de manera específica. Este documento no concede permisos para implementar, migrar, probar con efectos, instalar, conectar sistemas, crear commits ni hacer push. Los resultados funcionales y el estado Git real deben verificarse de nuevo al iniciar cada fase.
