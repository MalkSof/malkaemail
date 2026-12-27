# Campañas

## Antes de enviar

La aplicación comprueba que haya asunto, remitente con un dominio verificado, dirección postal de la
empresa, un proveedor conectado y al menos un contacto que pueda recibir correos. Si falta algo, lo dice.

## Estados

| Estado     | Qué significa                                                         |
| ---------- | --------------------------------------------------------------------- |
| Borrador   | Se puede editar                                                       |
| Programada | Sale sola en la fecha elegida, después de volver a comprobar todo     |
| Preparando | Se congela el contenido y se anota a cada persona que la va a recibir |
| Enviando   | Se puede pausar o cancelar                                            |
| Pausada    | La pausó alguien o un problema del proveedor. Se puede reanudar       |
| Completada | No queda nadie pendiente                                              |
| Cancelada  | Los que faltaban no la reciben. No se puede reanudar                  |

La audiencia se calcula cuando empieza el envío, no cuando se programa.

## Nadie la recibe dos veces

- Cada persona tiene una sola fila por campaña; la base de datos impide otra.
- Un solo proceso puede tomar esa fila, y llama al proveedor una sola vez.
- Justo antes de enviar se vuelve a comprobar si se dio de baja.
- Si la conexión se corta y no se sabe si el correo salió, queda **sin confirmación** y no se reintenta.
  En el informe se puede dar por enviado o reintentar, sabiendo que alguien podría recibirlo dos veces.
  Con Amazon SES, muchos de estos casos se resuelven solos cuando llega el aviso de entrega.

Un correo que quedó sin confirmación porque se apagó el servidor aparece así a los cinco minutos.

## Velocidad

Con SES se usa el límite de la cuenta; con SMTP, `MALKA_SMTP_RATE` por segundo. Si varias empresas
comparten la cuenta, se turnan: una campaña grande no demora a una chica. `HORIZON_SENDING_PROCESSES`
define cuántos envíos hay a la vez.

Si el proveedor deja de aceptar correos, se espera cada vez más y, después de unos 15 minutos, la
campaña se pausa. Lo mismo ocurre con 20 rechazos seguidos.

## Estadísticas

Los porcentajes se calculan sobre los enviados, y cada persona cuenta una vez. Las aperturas son
aproximadas: Apple Mail descarga las imágenes solo y otros programas las bloquean.

Los enlaces y el píxel llevan una firma derivada de `APP_KEY`. Si cambiás esa clave, dejá la anterior en
`APP_PREVIOUS_KEYS` para que los enlaces de baja viejos sigan funcionando.

El detalle de cada apertura y clic se guarda `MALKA_EVENTS_MONTHS` meses. Los totales no se pierden.

## Bajas

Cada campaña lleva un enlace de baja y los encabezados que usan Gmail y Yahoo (RFC 8058). Abrir el enlace
muestra un botón; solo al presionarlo se da de baja, porque los antivirus abren todos los enlaces.
