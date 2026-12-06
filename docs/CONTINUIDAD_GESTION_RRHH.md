# Continuidad de Gestión RRHH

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
