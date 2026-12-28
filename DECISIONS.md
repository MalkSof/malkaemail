# Decisiones

Detalles resueltos con la opción más simple. El diseño general está en [docs/PLAN.md](docs/PLAN.md).
Estado: etapas 0 a 3 aprobadas. Las etapas 4 a 8 se hicieron de corrido, con autorización, y están pendientes de revisión.

| #   | Decisión                                                      | Motivo                                                   |
| --- | ------------------------------------------------------------- | -------------------------------------------------------- |
| 1   | Kit oficial de Laravel para Vue con equipos; `Team` = empresa | Evita construir login, 2FA e invitaciones                |
| 2   | PostgreSQL 18, no 19                                          | La 19 tiene un mes                                       |
| 3   | Sin Row Level Security por ahora                              | Scope estricto y claves compuestas alcanzan para empezar |
| 4   | PostgreSQL guarda el estado de envío; Valkey solo coordina    | Perder la cola no pierde envíos                          |
| 5   | Un generador MIME para SES y SMTP                             | Un solo camino para probar                               |
| 6   | Seguimiento de clics y aperturas propio                       | Igual comportamiento en todos los proveedores            |
| 7   | MJML compilado en el servidor                                 | Más seguro que confiar en HTML del navegador             |
| 8   | Sin pegado de HTML libre en la 0.1                            | Reduce el riesgo del saneamiento                         |
| 9   | Audiencia calculada al comenzar el envío                      | Incluye altas y bajas posteriores a programarlo          |
| 10  | Supresiones por empresa; en SES, a nivel de tenant            | Una empresa no afecta ni revela datos de otra            |
| 11  | Un configuration set de SES compartido entre tenants          | SES lo permite y la reputación se mide por tenant        |
| 12  | Rebotes transitorios no suprimen                              | Solo rebote permanente, queja o baja                     |
| 13  | Con SMTP, el usuario carga el selector DKIM de su proveedor   | Una conexión SMTP genérica no permite averiguarlo        |
| 14  | Reputación calculada con una ventana de 30 días               | Las cuentas chicas envían poco por día                   |

## Etapa 1

| #   | Decisión                                                                   | Motivo                                                    |
| --- | -------------------------------------------------------------------------- | --------------------------------------------------------- |
| 15  | Solo el dueño administra la empresa y sus integrantes                      | El editor trabaja con contenido, según los roles pedidos  |
| 16  | Registro por invitación como valor inicial                                 | "Cerrado" impediría que un dueño sume a su equipo         |
| 17  | El primer administrador se crea por consola                                | Un asistente web abierto podría usarlo otra persona antes |
| 18  | El texto en inglés es la clave de traducción, compartida por Laravel y Vue | Un solo archivo por idioma y ninguna dependencia nueva    |
| 19  | DCO en lugar de CLA                                                        | Más simple para quien contribuye                          |
| 20  | La auditoría no se puede editar desde la aplicación; la base no lo impide  | Permite aplicar una retención más adelante                |
| 21  | Herramientas de frontend del kit (Vite Plus)                               | Son las oficiales del kit; reemplazan ESLint y Prettier   |
| 22  | `composer.json` declara pcntl y posix como presentes                       | Permite instalar en Windows; Docker sí las incluye        |
| 23  | La imagen se publica recién con la versión 0.1.0                           | Nada se publica sin aprobación                            |

## Etapa 2

| #   | Decisión                                                                             | Motivo                                                                    |
| --- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------- |
| 24  | El proveedor de la plataforma se configura por entorno, no en `provider_connections` | En AWS usa el rol del servidor: no hay claves guardadas                   |
| 25  | Una sola conexión por empresa                                                        | Alcanza para la v1; cambia el plan solo en ese detalle                    |
| 26  | El modo se elige con una sola variable, `MALKA_PLATFORM_PROVIDER`                    | Dos opciones podrían contradecirse                                        |
| 27  | El SDK de AWS nunca reintenta                                                        | SES no tiene clave de idempotencia: reintentar puede duplicar             |
| 28  | Solo se reintenta lo que con certeza no se envió                                     | Un corte después de transmitir queda como incierto                        |
| 29  | DMARC y SPF se recomiendan, no bloquean                                              | DKIM alineado alcanza para que DMARC valide                               |
| 30  | Las identidades de una cuenta SES ajena no se borran ni se les cambia el MAIL FROM   | Otros sistemas de la empresa pueden usarlas                               |
| 31  | Cambiar de proveedor reinicia la verificación de los dominios                        | Los registros DNS son otros                                               |
| 32  | Los tenants de SES pasan a la etapa 7                                                | Solo los usa la versión alojada y hacen falta pruebas con una cuenta real |

## Etapa 3

| #   | Decisión                                                                               | Motivo                                                                                        |
| --- | -------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| 33  | Una sola columna `email`, siempre normalizada                                          | Dos versiones del mismo dato podrían contradecirse                                            |
| 34  | El correo de un contacto no se puede cambiar                                           | El permiso y las bajas corresponden a esa dirección                                           |
| 35  | Todo contacto nuevo exige declarar el permiso y cómo se obtuvo                         | Es la prueba que se pide ante un reclamo                                                      |
| 36  | La empresa no puede deshacer una baja ni una queja                                     | Solo la persona decide volver; hará falta el formulario de la 0.2                             |
| 37  | Una importación omite a los suprimidos: no los crea ni los modifica                    | Evita recrear datos de quien pidió que los borren                                             |
| 38  | La supresión guarda SHA-256 del correo y, al eliminar el contacto, solo eso            | Sigue bloqueando sin conservar la dirección. No es anónimo: se puede comprobar un correo dado |
| 39  | Si un correo se repite en el archivo, vale la primera fila                             | Un resultado predecible, que además figura en el informe                                      |
| 40  | Un número como `1.234` se rechaza por ambiguo                                          | Puede ser mil o uno con decimales; adivinar daña datos en silencio                            |
| 41  | Los segmentos tienen un solo nivel: todas o alguna de las condiciones                  | Cubre lo habitual con una pantalla simple                                                     |
| 42  | No se borra una lista, etiqueta o campo que usa un segmento                            | El segmento cambiaría de audiencia sin aviso                                                  |
| 43  | Exportar contactos es solo para el dueño                                               | Es la forma más simple de llevarse toda la base                                               |
| 44  | Los datos de una empresa eliminada se borran con la tarea que corre cada cinco minutos | Un solo camino, que se repite si falla                                                        |

## Etapa 4

| #   | Decisión                                                                  | Motivo                                                              |
| --- | ------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| 45  | El navegador manda MJML y el servidor lo limpia con una lista permitida   | El HTML final nunca depende de lo que mande el usuario              |
| 46  | Node viaja dentro de la imagen de Docker, en un solo archivo sin paquetes | MJML no tiene versión en PHP; así no hay otro servicio              |
| 47  | `overrides` en `package.json` para dependencias de MJML                   | Sus versiones fijas tenían vulnerabilidades conocidas               |
| 48  | Las imágenes JPG y PNG se vuelven a generar; los GIF, no                  | Quita datos ocultos como la ubicación. Un GIF perdería la animación |
| 49  | Las imágenes son públicas, con un nombre imposible de adivinar            | Los programas de correo las piden sin iniciar sesión                |

## Etapas 5 y 6

| #   | Decisión                                                                  | Motivo                                                      |
| --- | ------------------------------------------------------------------------- | ----------------------------------------------------------- |
| 50  | Un trabajo por correo, y solo se encolan cinco segundos de envíos         | Pausar tiene efecto enseguida y las empresas se turnan      |
| 51  | Reparte un comando con candado de PostgreSQL                              | Nunca hay dos repartidores, aunque se inicien dos por error |
| 52  | La espera por fallas es por empresa, aunque compartan la cuenta           | El problema puede ser solo de su dominio                    |
| 53  | Un envío incierto se resuelve solo si llega un evento que lo demuestra    | El evento es una prueba; reintentar sería una apuesta       |
| 54  | La firma de los enlaces deriva de `APP_KEY`                               | Una clave menos para configurar; admite claves anteriores   |
| 55  | Se guarda la primera apertura y el primer clic por enlace de cada persona | Alcanza para el informe y evita millones de filas           |
| 56  | El límite diario usa la fecha UTC                                         | Una sola regla para todas las empresas                      |
| 57  | Una conexión SMTP por correo                                              | Más lento, pero un corte afecta a un solo correo            |
| 58  | El paquete oficial de AWS valida las firmas de SNS                        | No conviene escribir criptografía propia                    |

## Etapa 7

| #   | Decisión                                                    | Motivo                                                                  |
| --- | ----------------------------------------------------------- | ----------------------------------------------------------------------- |
| 59  | Suspensión automática opcional; por defecto solo avisa      | En un servidor propio el dueño ya es quien decide                       |
| 60  | Para suspender por quejas hacen falta al menos tres         | Una sola queja en mil correos ya es 0,1%                                |
| 61  | Volver a aprobar una empresa reinicia la cuenta de rebotes  | Si no, se suspendería otra vez al minuto                                |
| 62  | El administrador no ve los contactos de las empresas        | No los necesita para decidir                                            |
| 63  | 2FA obligatorio para administradores y opcional para dueños | Exigirlo a toda tienda complica el alta; en la versión alojada conviene |
| 64  | Los tenants de SES se activan con `SES_ACCOUNT_ID`          | Solo hacen falta con una cuenta compartida                              |

## Etapa 8

| #   | Decisión                                                            | Motivo                                                                                        |
| --- | ------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| 65  | Las identidades que creamos en SES llevan una etiqueta              | Solo se borran o cambian esas; las de otros sistemas del servidor no se tocan                 |
| 66  | El dominio se vuelve a revisar antes de cada envío                  | Puede perderse, y otra empresa puede verificarlo                                              |
| 67  | Una dirección que siempre responde "más tarde" falla a los 8 envíos | Si no, la campaña nunca termina. Solo cuenta si el servidor lo dijo, nunca en un envío dudoso |
| 68  | Con proveedores propios, siempre queda un worker libre              | Un servidor SMTP lento no puede frenar a las demás empresas                                   |
| 69  | SES puede estar en otra cuenta de AWS (`SES_ROLE_ARN`)              | Un problema de reputación no afecta al resto, y no hay claves guardadas                       |
| 70  | La imagen se publica solo si pasan los tests                        | Una etiqueta sobre un commit roto no debe llegar a nadie                                      |

## Página pública

| #   | Decisión                                                   | Motivo                                                                                |
| --- | ---------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| 71  | La página pública es Blade y se activa con `MALKA_LANDING` | Los buscadores leen el texto sin ejecutar código, y quien se autoaloja no la necesita |
| 72  | Cada dirección tiene un idioma fijo                        | Los buscadores necesitan una dirección por idioma                                     |
| 73  | Las guías son archivos Markdown, solo en español           | Es lo que busca el público, y no hace falta un administrador de contenidos            |
| 74  | Un pedido de acceso aceptado permite registrarse           | Con registro por invitación no había manera de sumar una empresa nueva                |
