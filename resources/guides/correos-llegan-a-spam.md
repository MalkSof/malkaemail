Casi siempre es por una de estas tres causas: tu dominio no está bien autenticado, le escribís a personas que no lo pidieron o mucha gente te marca como spam. La primera se arregla en una tarde. Las otras dos, cambiando a quién le mandás.

## Cómo saber cuál es tu problema

Mandate una campaña a una cuenta de Gmail y abrila desde una computadora. Tocá los tres puntos del mensaje y elegí **Mostrar original**. Arriba vas a ver SPF, DKIM y DMARC, cada uno con su resultado.

- Si alguno no dice **PASS**, empezá por ahí.
- Si los tres dicen **PASS** y aun así llega a spam, el problema es la reputación o el contenido.

## Qué son SPF, DKIM y DMARC

Son registros que se cargan en el DNS, el panel donde administrás tu dominio.

- **SPF** dice qué servidores pueden mandar correos en nombre de tu dominio.
- **DKIM** agrega una firma que prueba que el mensaje es tuyo y nadie lo cambió.
- **DMARC** dice qué hacer con los correos que no pasan esas pruebas.

## Cómo configurarlos

1. Entrá a tu herramienta de envíos y buscá la sección de dominios. Te va a dar los registros exactos.
2. Abrí el panel donde compraste el dominio, o el servicio que maneja su DNS, y buscá **Zona DNS**.
3. Copiá cada registro tal cual, con su tipo y su nombre.
4. **Tené un solo registro SPF.** Si ya hay uno, sumale el nuevo servicio en lugar de crear otro: con dos, SPF falla.
5. Si no tenés DMARC, empezá con uno que solo observe:

```
Nombre: _dmarc
Tipo:   TXT
Valor:  v=DMARC1; p=none
```

6. Esperá a que se actualice. Suele tardar minutos, y a veces hasta dos días.
7. Repetí la prueba con Gmail.

## Qué piden Gmail y Yahoo

[Gmail](https://support.google.com/mail/answer/81126) exige esto a quienes mandan más de 5.000 mensajes por día a sus cuentas. Aunque mandes menos, conviene cumplirlo:

- SPF, DKIM y DMARC configurados.
- Baja con un clic en los correos de marketing, y un enlace de baja visible en el mensaje.
- Quejas por spam por debajo del 0,1%, sin llegar nunca al 0,3%.

[Yahoo](https://senders.yahooinc.com/best-practices/) pide algo parecido a los remitentes masivos, y que cada baja se cumpla en dos días como máximo.

Un 0,3% es poco: son tres quejas cada mil correos.

## Si ya está todo configurado

- **Dejá de escribirle a quien no abre ni hace clic hace muchos meses.** Mandales un último correo para preguntar si quieren seguir.
- **Sacá las direcciones que rebotan.** Insistir con casillas que no existen es típico de quien usa bases compradas.
- **Poné la baja a la vista.** Quien no la encuentra toca "Es spam", y eso te perjudica mucho más.
- **Subí de a poco.** Si tu dominio nunca mandó campañas, empezá por tus clientes más activos y aumentá la cantidad semana a semana.
- **No mandes una sola imagen grande.** Sumá texto de verdad.
- **Evitá los acortadores de enlaces.** Usá direcciones de tu propio dominio.

## Cuánto tarda en mejorar

Los registros hacen efecto enseguida. La reputación, en cambio, se recupera con varios envíos que la gente quiera recibir. No hay ningún truco ni palabra mágica que garantice la bandeja de entrada, y conviene desconfiar de quien lo prometa.

[Malka Mail](/) te da los registros para tu dominio, comprueba que estén bien, bloquea solas las direcciones que fallan y agrega la baja con un clic a cada campaña.
