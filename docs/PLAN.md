# Malka Mail: plan (etapa 0)

Estado: aprobado con las recomendaciones de la sección 8. Fuentes consultadas el 2026-12-24. Las decisiones menores están en [DECISIONS.md](../DECISIONS.md).

## 1. Arquitectura

Un monolito Laravel y una sola imagen Docker, que se ejecuta con distintos roles:

| Proceso     | Función                                                            |
| ----------- | ------------------------------------------------------------------ |
| `web`       | Aplicación, webhooks, links de seguimiento y bajas                 |
| `worker`    | Horizon: envíos, importaciones, verificación de DNS                |
| `scheduler` | Campañas programadas, reparto de envíos, recuperación, particiones |
| `events`    | Lector de SQS. Solo si se configura una cola                       |
| PostgreSQL  | **Fuente de verdad** de cada envío                                 |
| Valkey      | Colas y limitador. Si se pierde, no se pierde ningún envío         |

**Versiones:** Laravel 13, PHP 8.5, PostgreSQL 18, Valkey. PostgreSQL 19 salió el 19/11/2026 y sigue en 19.0; conviene esperar.

**Base:** kit oficial de Laravel para Vue (Inertia 3, TypeScript, Tailwind, shadcn-vue), con su opción de equipos. Ya trae login, verificación de correo, 2FA, invitaciones y cambio de equipo. En el código la empresa se llama `Team`; en pantalla, "Empresa".

### Un código, dos configuraciones

| Opción                              | Autoalojada (por defecto) | Alojada              |
| ----------------------------------- | ------------------------- | -------------------- |
| Registro                            | cerrado                   | abierto              |
| Aprobación manual                   | no                        | sí                   |
| Proveedores propios de cada empresa | sí                        | no (pregunta 1)      |
| Límite diario                       | sin límite                | bajo, sube de a poco |
| Pausa automática                    | avisa                     | pausa                |
| Tenants de SES                      | no                        | sí                   |
| Eventos de SES                      | webhook                   | SQS                  |
| Pie "Enviado con Malka Mail"        | opcional                  | activado             |

Todas las opciones se documentan y funcionan en ambas modalidades.

### Aislamiento entre empresas

1. Toda tabla de negocio lleva `team_id`.
2. Un scope global filtra por empresa y **lanza un error si no hay empresa activa**, en vez de devolver todo.
3. Claves foráneas compuestas `(team_id, id)`: la base rechaza, por ejemplo, un contacto de A en una lista de B.
4. Los jobs reciben `team_id` explícito.
5. Un test recorre todos los modelos y rutas, y falla si aparece un recurso sin prueba de aislamiento.

No propongo Row Level Security en la primera versión: suma complejidad en jobs, migraciones y administración. El `team_id` en todas las tablas permite agregarlo después.

## 2. Modelo de datos

| Tabla                           | Contenido y restricciones clave                                                                           |
| ------------------------------- | --------------------------------------------------------------------------------------------------------- |
| `users`, `teams`, `team_user`   | Roles `owner`, `editor`, `viewer`. `teams` guarda estado, límite diario y dirección postal                |
| `provider_connections`          | Tipo, credenciales cifradas, tasa por segundo y cuota diaria. `team_id` nulo = proveedor de la plataforma |
| `sending_domains`               | Token de propiedad, registros esperados, estado. Un dominio verificado pertenece a una sola empresa       |
| `contacts`                      | Único `(team_id, email_normalized)`. Campos personalizados en JSONB                                       |
| `custom_fields`                 | Definición y tipo de cada campo                                                                           |
| `lists`, `tags` y tablas pivote | Claves foráneas compuestas                                                                                |
| `consents`                      | Historial de solo agregado: origen, fecha, evidencia, importación                                         |
| `imports`                       | Archivo, mapeo, progreso, errores por fila                                                                |
| `segments`                      | Reglas en JSONB con campos y operadores permitidos. Nunca SQL del usuario                                 |
| `suppressions`                  | Único `(team_id, email_hash)`. Motivo y origen. Sobrevive al borrado del contacto                         |
| `templates`, `media`            | Fuente MJML, HTML compilado, imágenes                                                                     |
| `campaigns`                     | Estado, contenido congelado al enviar, audiencia, fecha                                                   |
| `campaign_links`                | Destino original de cada link                                                                             |
| `campaign_recipients`           | **Único `(campaign_id, contact_id)`**. Estado, intento, ID del proveedor y fecha de cada hito             |
| `email_events`                  | Particionada por mes según `occurred_at`                                                                  |
| `daily_usage`                   | Único `(team_id, date)`. Consumo del límite diario                                                        |
| `abuse_reports`, `audit_logs`   | Denuncias y acciones administrativas                                                                      |

**Restricción de PostgreSQL:** en una tabla particionada, toda clave única debe incluir la columna de partición. La clave será `(occurred_at, dedupe_key)`. Funciona porque `occurred_at` es la fecha que informa el proveedor, idéntica en un evento repetido. SES solo da un ID propio (`feedbackId`) en rebotes y quejas; para el resto, `dedupe_key` se calcula con ID de mensaje, tipo, destinatario y fecha.

**Estadísticas:** salen de las fechas de `campaign_recipients`, no de contadores que suman por evento. Un evento repetido o desordenado no puede alterar el resultado.

## 3. Flujo de envío

### Estados del destinatario

```text
pending ──> queued ──> sending ──> sent ──> (delivered / bounced / complained: fechas)
   ^           │          │
   │           │          ├──> failed      rechazo definitivo
   │           │          ├──> pending     rechazo seguro por límite de tasa
   │           │          └──> uncertain   timeout, corte o worker muerto
   └───────────┘
 worker perdido antes de "sending"         skipped: suprimido / cancelled: campaña cancelada
```

### Pasos

1. **Inicio.** Se congela el contenido y se crean los destinatarios con un solo `INSERT ... SELECT ... ON CONFLICT DO NOTHING`. La audiencia se calcula al comenzar el envío, no al programarlo.
2. **Reparto.** El repartidor toma lotes chicos por turnos entre empresas, y solo encola lo que se puede enviar en segundos. Una campaña de 500.000 no bloquea a una de 200.
3. **Permisos.** El worker pide lugar al limitador (Redis, atómico) y al límite diario (PostgreSQL). El limitador es **por conexión de proveedor**. Si Redis no responde, no se envía.
4. **Reserva.** Una única actualización condicional pasa de `queued` a `sending`. Verifica que la campaña siga activa, la empresa no esté suspendida y el correo no esté suprimido. Si no cambia ninguna fila, no se envía.
5. **Envío.** Se llama al proveedor **una sola vez**, después de confirmar la reserva en la base.
6. **Resultado.** Aceptado: `sent`. Rechazo claro: `failed`, o `pending` si fue límite de tasa. Cualquier duda: `uncertain`.
7. **Recuperación.** Lo trabado en `queued` vuelve a `pending`: es seguro, nunca se llamó al proveedor. Lo trabado en `sending` pasa a `uncertain`.

### Lo que no se puede garantizar

El envío exactamente una vez no existe: SES no ofrece clave de idempotencia y su documentación admite que puede aceptar un correo aunque devuelva error. Garantizamos **como máximo una vez de forma automática, con toda duda registrada**.

- **Se desactivan los reintentos automáticos del SDK de AWS.** Podrían duplicar correos sin que lo sepamos.
- Cada correo de SES lleva nuestro ID como etiqueta. Si después llega un evento, el envío incierto se resuelve solo.
- Con SMTP no hay eventos. Una persona elige entre darlo por enviado o reintentar, con aviso de posible duplicado.

### Pausar y cancelar

Rige desde la siguiente reserva. Los correos que ya estén en `sending` salen igual, y la pantalla lo informa.

### Proveedores

Capacidades declaradas: `delivery_events`, `bounce_events`, `complaint_events`, `domain_management`, `tenants`. La interfaz se adapta a ellas.

Un mismo generador MIME sirve para SES (contenido _raw_) y SMTP. Así controlamos las cabeceras de baja y no dependemos de reglas que la documentación de SES no aclara para el contenido simple.

### Eventos

- Webhook: verifica la firma de SNS, el `TopicArn` esperado y el host del certificado. Responde 200 **después** de guardar. SNS reintenta ante errores 5xx y 429.
- SQS: borra el mensaje después de guardar. La entrega puede ser repetida y desordenada.
- Evento, fechas y supresión se guardan en una sola transacción.

### Bajas y seguimiento

- Cabeceras `List-Unsubscribe` y `List-Unsubscribe-Post`, más link visible. El GET muestra la confirmación; el POST da de baja.
- Los links de baja no vencen. Se firman con una clave propia que admite rotación.
- Un clic lleva ID de link y firma. El destino sale de la base, nunca de la URL.
- El seguimiento es propio, igual con SES o SMTP. El de SES queda desactivado.

### Prueba de la etapa 5

FakeProvider lleva un registro independiente de lo que "aceptó". Con 50.000 contactos y workers terminados a la fuerza en varios momentos, se comprueba:

- Ningún destinatario aceptado más de una vez
- La suma de estados da exactamente 50.000
- Todo lo aceptado que no figura como `sent` está en `uncertain`
- Los inciertos no superan los envíos en curso al matar los workers

## 4. Seguridad

- **Dominio ajeno.** Si una empresa carga un dominio que otra ya verificó en nuestra cuenta de SES, SES lo da por válido. Por eso cada empresa publica además **un registro TXT propio**.
- **SSRF.** Para cada host cargado: resolver DNS, rechazar IP privadas, locales y de metadatos, conectarse a la IP ya validada y limitar los puertos. En la autoalojada, el administrador puede autorizar un SMTP interno.
- **HTML.** El navegador envía MJML, no HTML final. El servidor aplica una lista de elementos permitidos, sin `mj-raw` ni `mj-include`, y compila. Sanear el HTML ya compilado rompería los comentarios que necesita Outlook. Costo: Node dentro de la imagen.
- **Vista previa** en un iframe aislado. **Imágenes** recodificadas, sin SVG.
- **CSV.** Se neutralizan fórmulas al exportar. Exportar queda auditado.
- **Credenciales** cifradas y nunca devueltas a la interfaz.

## 5. Riesgos

| Riesgo                                                        | Impacto                                            | Mitigación                                                                       |
| ------------------------------------------------------------- | -------------------------------------------------- | -------------------------------------------------------------------------------- |
| AWS demora o niega la salida del sandbox de SES               | Bloquea la versión alojada                         | Pedirla mucho antes de la etapa 9, con las reglas antiabuso documentadas         |
| Una empresa daña la reputación de todas                       | Pausa de toda la cuenta de SES                     | Aprobación, límites, tenants, pausa automática y monitoreo de la cuenta completa |
| Los rebotes llegan cuando la campaña ya salió                 | La pausa llega tarde                               | Límite inicial bajo y primer lote de prueba en cuentas nuevas                    |
| Gmail no informa quejas individuales                          | Las quejas medidas quedan por debajo de las reales | Google Postmaster Tools y vigilar también rebotes y bajas                        |
| Dominio de seguimiento compartido en una lista negra          | Afecta los links de todos                          | Dominio separado del de la aplicación; dominio propio por empresa más adelante   |
| El plugin MJML de GrapesJS usa MJML 4 y el oficial va por 5.4 | Diferencias entre editor y correo                  | Prueba corta al comenzar la etapa 4, antes de construir encima                   |
| Horizon no admite Redis Cluster                               | Falla en ElastiCache                               | Modo cluster desactivado                                                         |
| La documentación de Horizon no menciona Valkey                | Incompatibilidad posible                           | Probarlo en CI desde la etapa 1                                                  |
| El proveedor SMTP no informa rebotes                          | Listas deterioradas                                | Aviso permanente en pantalla e importación manual de supresiones                 |
| Crecimiento de `email_events`                                 | Disco lleno en un VPS chico                        | Retención configurable, borrando particiones enteras                             |
| Dos personas para mantener todo                               | Etapas largas                                      | Alcance cerrado y pocas dependencias                                             |

## 6. Comparación

|                                            | listmonk                        | Mautic                       | Keila                                 | Malka Mail 0.1            |
| ------------------------------------------ | ------------------------------- | ---------------------------- | ------------------------------------- | ------------------------- |
| Licencia                                   | AGPL-3.0                        | No verificada                | AGPL-3.0                              | AGPL-3.0                  |
| Tecnología                                 | Go, PostgreSQL                  | PHP, MySQL/MariaDB           | Elixir, PostgreSQL                    | Laravel, PostgreSQL       |
| Enfoque                                    | Listas y newsletters            | Automatización de marketing  | Newsletters simples                   | Campañas para pymes       |
| Varias empresas aisladas                   | No documentado; roles por lista | No documentado               | Proyectos; aislamiento no documentado | Sí                        |
| Envío                                      | SMTP                            | Configurable                 | SMTP, SES y otros cuatro              | SMTP y SES                |
| Rebotes                                    | Webhooks de SES y otros, POP3   | No verificado                | No documentado                        | SES; no con SMTP genérico |
| Traducción al español                      | Sí                              | No verificado                | Hay archivos en el repositorio        | Sí, desde el inicio       |
| Aprobación, límites y pausa por reputación | No documentado                  | No documentado               | No documentado                        | Sí                        |
| Garantía por destinatario                  | No documentada                  | No documentada               | No documentada                        | Documentada y probada     |
| Versión alojada                            | No encontrada                   | Existe; precio no verificado | Desde €8 al mes                       | Sí, con plan gratis       |

"No documentado" significa que no aparece en las páginas leídas, no que no exista.

### Qué nos diferencia

1. **Pensado para operar varias empresas.** Aislamiento, aprobación, límites y pausa por reputación, disponibles también para agencias que lo autoalojen.
2. **Envío verificable.** Ningún duplicado automático y ninguna duda oculta.
3. **Español de la región** en interfaz, documentación y ayuda para configurar DNS.

**Punto débil:** Keila es el competidor más cercano y la 0.1 tendrá menos funciones que él. "Para tiendas" todavía no se refleja en el alcance. Lo que más nos separaría es importar clientes desde Tiendanube, WooCommerce o Shopify; lo propongo como prioridad de la 0.2.

## 7. Observaciones sobre las reglas pedidas

1. **0,1% de quejas necesita un mínimo alto.** Con 500 envíos, una sola queja da 0,2% y pausaría la cuenta. Propongo ventana de 30 días, mínimo de 1.000 envíos y al menos 3 quejas. Por debajo de eso, solo aviso.
2. **4% de rebotes es permisivo.** AWS recomienda menos de 2%. Propongo aviso al 2% y pausa al 4%, más un control sobre el total de la cuenta de SES.
3. **Faltan formularios de suscripción.** Sin ellos, los contactos entran solo por CSV o carga manual, que es la fuente más riesgosa. Propongo un formulario simple con doble confirmación en la 0.2.
4. **Dirección postal en el pie.** Varias leyes la exigen, entre ellas CAN-SPAM. Propongo que sea obligatoria para enviar.
5. **Código fuente visible.** La AGPL exige ofrecer el código a quienes usan el servicio por red. La aplicación tendrá un link "Código fuente", configurable para quien la modifique.

## 8. Preguntas

1. **¿Las empresas de la versión alojada pueden conectar su propio SMTP o SES?** Recomiendo que no: simplifica soporte y seguridad.
2. **¿DCO o CLA para contribuciones externas?** Recomiendo DCO, que es más simple. CLA solo si quieren conservar la opción de vender una licencia distinta de la AGPL; después es difícil conseguirlo.
3. **¿Aceptan los umbrales de la sección 7, puntos 1 y 2?**
4. **¿El repositorio pasa a privado hasta terminar la etapa 1?** Hoy es público y está vacío: cualquier push queda publicado. Recomiendo seguir solo en local y hacer el primer push cuando aprueben la etapa 1.

## 9. Fuentes

- SES: [tenants](https://docs.aws.amazon.com/ses/latest/dg/tenants.html), [cuotas](https://docs.aws.amazon.com/ses/latest/dg/quotas.html), [SendEmail](https://docs.aws.amazon.com/ses/latest/APIReference-V2/API_SendEmail.html), [proceso de envío](https://docs.aws.amazon.com/ses/latest/dg/send-email-concepts-process.html), [eventos](https://docs.aws.amazon.com/ses/latest/dg/event-publishing-retrieving-sns-contents.html), [reputación](https://docs.aws.amazon.com/ses/latest/dg/reputationdashboardmessages.html)
- [Firma de SNS](https://docs.aws.amazon.com/sns/latest/dg/sns-verify-signature-of-message.html), [reintentos de SNS](https://docs.aws.amazon.com/sns/latest/dg/sns-message-delivery-retries.html), [colas SQS](https://docs.aws.amazon.com/AWSSimpleQueueService/latest/SQSDeveloperGuide/standard-queues.html)
- [Requisitos de Gmail](https://support.google.com/a/answer/81126)
- Laravel: [versiones](https://laravel.com/docs/releases), [kits](https://laravel.com/docs/starter-kits), [Horizon](https://laravel.com/docs/horizon). [Versiones de PostgreSQL](https://www.postgresql.org/support/versioning/)
- [listmonk](https://github.com/knadh/listmonk), [Mautic](https://github.com/mautic/mautic), [Keila](https://github.com/pentacent/keila), [precios de Keila](https://www.keila.io/pricing)
- [Compatibilidad de Apache-2.0 con GPLv3](https://www.apache.org/licenses/GPL-compatibility.html)

**Sin verificar:** gnu.org no respondió, así que lo dicho sobre la AGPL, igual que sobre CAN-SPAM y las quejas de Gmail, es conocimiento general y no asesoramiento legal. Las afirmaciones sobre PostgreSQL, los reintentos del SDK y la validación de dominios repetidos en SES se comprobarán con pruebas en su etapa.
