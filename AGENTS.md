# AGENTS.md - Sistema de Gestión de Trámites y Documentos de RRHH

## Contexto
Proyecto interno del Hospital de Illapel para gestionar trámites administrativos de RRHH. Reemplazos es el primer proceso funcional; Horas Extraordinarias no es un módulo funcional actual. NEXO Platform es la visión institucional aprobada, no una declaración de capacidades ya implementadas.

La [arquitectura NEXO Platform v0.1](docs/NEXO_PLATFORM_ARQUITECTURA_V0.1.md) es la fuente canónica de la arquitectura objetivo y sus ADR aprobadas. [README.md](README.md) describe el comportamiento implementado, la instalación y la operación vigentes. Para continuidad y reglas de RRHH, consultar [continuidad](docs/CONTINUIDAD_GESTION_RRHH.md), [mapa funcional V3](docs/MAPA_FUNCIONAL_V3.md) y [decisiones funcionales](docs/DECISIONES_FUNCIONALES_RRHH.md) según el alcance. Contrastar siempre la visión con el estado real del código y Git.

## Antes de modificar código
1. Lee `README.md` como documento maestro y consulta las fuentes institucionales de `docs/` solo cuando el alcance lo requiera.
2. Ejecuta `git status`, `git branch --show-current`, `git log -1 --oneline` y `git remote -v`.
3. Confirma que estás trabajando desde Ubuntu Linux nativo o WSL2 con Ubuntu, nunca dentro de la distribución `docker-desktop`.
4. No sobrescribas cambios existentes que no hayas creado.
5. Trabaja solo en el alcance solicitado de la entrega actual.

## Entorno
- Todo el proyecto se ejecuta en Docker Compose.
- No instalar PHP, Composer, Node, MySQL ni Nginx directamente en Windows.
- Los comandos de PHP/Composer/Artisan se ejecutan dentro del contenedor de aplicación.
- Los comandos npm se ejecutan dentro del contenedor Node definido por el proyecto.
- Timezone de aplicación: `America/Santiago`.

## Arquitectura
- Monolito modular Laravel.
- Como objetivo, Core posee identidad, personas, organización, responsabilidades y accesos; Workflow posee trámites, transiciones, historial y expediente; RRHH posee dotación, contratos laborales y Reemplazos; Connect corresponde a interoperabilidad futura. Respetar sus límites y evitar dependencias inversas de Core o Workflow hacia implementaciones RRHH.
- Preservar identificadores y datos históricos. Reemplazos V3 mantiene prioridad funcional; ninguna evolución de plataforma debe detenerlo ni alterar reglas funcionales sin autorización.
- No implementar Core, Workflow o Connect como módulos separados por la sola aprobación arquitectónica. No introducir refactorizaciones, movimientos masivos ni abstracciones innecesarias.
- `tramites` es la raíz de procesos.
- Datos específicos en tablas/modelos por tipo de trámite.
- Controladores pequeños.
- Validación en Form Requests.
- Autorización en Policies/Gates.
- Reglas/casos de uso en `app/Actions` o `app/Services`.
- No introducir Repository Pattern, CQRS, DDD pesado ni microservicios sin requerimiento explícito.

## Base de datos
- MySQL 8, utf8mb4.
- FKs e índices explícitos.
- No usar MySQL ENUM para estados de trámites.
- Catálogos se desactivan en vez de eliminarse cuando hayan sido usados.
- RUT único y normalizado.
- Horas extraordinarias se almacenan en minutos enteros.
- No guardar archivos como BLOB.

## Estados e historial
- Ningún controlador debe asignar `estado_tramite_id` directamente.
- Todas las transiciones pasan por un servicio/Action central que:
  1. valida transición,
  2. valida permiso,
  3. valida condición/observación,
  4. cambia estado dentro de transacción,
  5. registra `tramite_historial`.
- El historial es inmutable desde la aplicación.

## Archivos
- Storage privado, nunca `public/storage` para documentos de RRHH.
- Nombre físico aleatorio/ULID/UUID.
- Guardar nombre original, MIME, tamaño, SHA-256, usuario, fecha y versión.
- Descarga solo mediante controlador autorizado.
- Una corrección crea nueva versión; no borrar la anterior.
- Planilla SIRH: PDF. No OCR ni extracción automática en el MVP.

## Seguridad
- Autorización en backend para cada lectura/escritura sensible.
- Comprobar permiso, módulo, unidad y solicitud; proteger el aislamiento de expedientes y minimizar los datos tratados según la operación autorizada.
- No implementar conexiones, ingestiones ni otras integraciones externas sin autorización específica.
- No confiar en campos `user_id`, `unidad_id`, rol o estado enviados por el cliente sin validar.
- CSRF activo.
- No registrar contenido sensible en logs.
- Datos de fixtures/tests siempre ficticios.

## Código y estilo
- PSR-12 / Laravel Pint.
- Nombres de clases y métodos descriptivos en inglés o español consistente; preferencia: dominio en español si coincide con la BD/documentación (`Tramite`, `Unidad`, `Persona`).
- Códigos técnicos de estado/acción en MAYÚSCULAS_CON_GUION_BAJO para estados y `namespace.accion` para permisos.
- Evitar lógica de negocio en Blade.
- Evitar consultas N+1; usar eager loading en bandejas/detalles.
- No optimizar prematuramente ni crear abstracciones para procesos aún no definidos.

## Pruebas mínimas por cambio
- Permisos/Policies afectados.
- Transiciones válidas e inválidas.
- Reglas críticas de la fase.
- Archivos privados/versionado cuando aplique.
- `php artisan test` para suite relevante.
- `./vendor/bin/pint --test` antes de cerrar fase.

## Pendientes que NO debes inventar
- Grados E.U.S. oficiales.
- Documentos obligatorios por tipo de reemplazo.
- Plantilla definitiva de Reemplazo.
- Correcciones ortográficas de catálogos entregados.
- Integraciones automáticas con SIRH o DocDigital.
- Firma electrónica interna.

## Entrega al terminar una entrega
Reporta:
- qué implementaste,
- archivos principales cambiados,
- migraciones/seeders creados,
- pruebas/comandos ejecutados y resultado,
- decisiones tomadas,
- pendientes o bloqueos,
- `git status` final.
No avances a un alcance nuevo sin una nueva instrucción.

## Base metodológica NEXO y adaptación local
**Norma vigente: Metodología de Desarrollo Optimizada NEXO Workstation v2.0**, aprobada por el responsable humano el 16-12-2026. Esta sección prevalece sobre instrucciones metodológicas anteriores de este archivo y de los perfiles cuando sean incompatibles. Las reglas de arquitectura, seguridad, integridad y permisos de datos siguen vigentes.

Cada fase conserva cuatro etapas: (1) diseño consolidado del Arquitecto y una aprobación funcional humana; (2) desarrollo, pruebas focalizadas y autocorrección del Desarrollador dentro del alcance aprobado; (3) validación técnica independiente del Tester, proporcional al riesgo, con QA aislado; (4) revisión humana breve, cierre documental y commit autorizado. No fusionar fases. Una fase termina solo con alcance, reglas, pruebas, seguridad, integridad y revisión humana conformes, sin bloqueantes, deuda documentada y commit autorizado. Tras el cierre puede iniciarse la fase siguiente solo con su propia aprobación funcional.

**Autonomía autorizada.** La aprobación de una fase habilita implementación y correcciones dentro de su alcance, pruebas pertinentes y preparación ordinaria de QA sin solicitudes repetitivas. El Desarrollador completa implementación, prueba y corrección antes de transferir. El Tester resuelve impedimentos operativos QA, no repite evidencia especializada válida sin causa técnica y entrega un dictamen consolidado. No trasladar al responsable humano pruebas técnicas automatizables. Los cambios de alcance o diseño, el uso de datos DEV no acreditados, las migraciones DEV, las modificaciones DEMO, producción, commit y push conservan sus autorizaciones específicas. El sandbox puede exigir aprobación operativa adicional.

**Ambientes.** DEV es el ambiente habitual de desarrollo y revisión funcional tras acreditar datos ficticios o un procedimiento seguro; sus migraciones son incrementales, con respaldo previo cuando afecten datos existentes. Prohibidos `migrate:fresh`, `db:wipe`, borrado de volúmenes y seeders destructivos en DEV. QA permite iniciar y detener servicios, actualizar su copia, dependencias y frontend, crear esquemas sintéticos vacíos, migrar y sembrar allí, aislar storage y ajustar permisos mínimos QA para verificaciones de fases autorizadas. Se permite inspeccionar identidad de DEV y DEMO solo en lectura para comprobar aislamiento. DEMO es opcional y estable; no actualizarlo por defecto ni eliminar sus datos. Producción requiere autorización separada.

**Riesgo y cierre.** Riesgo bajo: pruebas focalizadas; medio: reglas, permisos y regresiones relevantes; alto: seguridad, integridad, transacciones y MySQL QA cuando la garantía dependa del motor. Bloquean seguridad, acceso indebido, pérdida o corrupción, duplicidad, reglas incorrectas, funcionalidad esencial incompleta y regresiones importantes. Los detalles visuales menores, optimización no crítica y cobertura complementaria se registran como deuda. La revisión humana usa de tres a cinco escenarios representativos. Documentación y deuda se consolidan al cierre, sin intervención documental independiente ordinaria. El registro central de deuda está en [continuidad](docs/CONTINUIDAD_GESTION_RRHH.md).

La hoja de ruta permanece: 1 Ausencias; 2 Banco de Respaldos; 3 Solicitudes y asignaciones; 4 Contratos y reservas; 5 Documentación y firmas; 6 Incorporación y rectificaciones. Experiencia global y preparación productiva se planifican después.

### Procedencia y controles permanentes
La base NEXO v0.3 procede de `~/desarrollo/laboratorio-ia/AGENTS.md`; NEXO Workstation v2.0 adapta su operación a RRHH sin declarar una especificación NEXO v0.4. README sigue describiendo el sistema implementado y la arquitectura v0.1 conserva las ADR técnicas. Los perfiles de Arquitecto, Desarrollador y Tester precisan responsabilidades sin crear agentes ni delegaciones automáticas.

Responder y documentar en español. Contrastar solicitud, autorizaciones, código, Git y evidencia previa antes de actuar; preservar cambios preexistentes. Distinguir hechos, supuestos y decisiones pendientes. Registrar criterios observables, método y resultado, sin declarar éxito por revisión documental. Una fase documental se verifica por contenido, enlaces y diff; no acredita funcionamiento de la aplicación.

El responsable humano conserva aprobación funcional, aceptación, autorización de migraciones DEV, cambios DEMO, producción, commit y push. No enviar datos institucionales a servicios externos, exponer credenciales, ejecutar comandos destructivos ni modificar configuraciones críticas sin autorización específica. Ante duda de alcance, detener únicamente la acción dependiente y continuar el trabajo autorizado. Registrar permisos y límites en la conversación; no crear fichas de [seguimiento](docs/seguimiento/README.md) sin autorización del archivo.

Las transferencias se consolidan por fase: alcance y permiso, rama y HEAD, cambios preexistentes y nuevos, criterios y evidencia, riesgos, deuda, bloqueo real y siguiente responsable. El Tester recomienda; solo el responsable humano acepta. La evidencia histórica se conserva en [continuidad](docs/CONTINUIDAD_GESTION_RRHH.md). Si cambia el material revisado, reevaluar solo las conclusiones afectadas.
