# Proveedores y dominios

## Quién pone el proveedor

| `MALKA_PLATFORM_PROVIDER` | Comportamiento                                                                                                               |
| ------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| vacío                     | Cada empresa conecta su propia cuenta de SES o SMTP. Las credenciales se guardan cifradas con `APP_KEY`                      |
| `ses`                     | Todas envían por la cuenta de AWS del servidor, en la región `SES_REGION`. Las credenciales salen del entorno, no de la base |
| `fake`                    | Acepta todo y no envía nada. No funciona en producción                                                                       |

Si se pierde `APP_KEY`, hay que volver a cargar las credenciales de cada empresa.

## Amazon SES

Permisos de IAM que usa la aplicación:

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "ses:GetAccount",
                "ses:GetEmailIdentity",
                "ses:CreateEmailIdentity",
                "ses:TagResource",
                "ses:PutEmailIdentityMailFromAttributes",
                "ses:DeleteEmailIdentity",
                "ses:SendEmail",
                "ses:SendRawEmail",
                "ses:CreateConfigurationSet",
                "ses:CreateConfigurationSetEventDestination",
                "sns:CreateTopic",
                "sns:SetTopicAttributes",
                "sns:Subscribe"
            ],
            "Resource": "*"
        }
    ]
}
```

`DeleteEmailIdentity` solo hace falta con `MALKA_PLATFORM_PROVIDER=ses`: en una cuenta conectada por una
empresa nunca se borran identidades, porque otros sistemas podrían usarlas. Esta política todavía no se
probó con una cuenta real.

### Entregas, rebotes y quejas

**Cuenta de cada empresa:** el botón "Activar la recepción de rebotes" crea en su cuenta un tema de SNS y un
configuration set que avisan a este servidor. Hace falta que `APP_URL` sea pública y con `https`.

**Cuenta del servidor** (`MALKA_PLATFORM_PROVIDER=ses`): se preparan a mano y se indican en `.env`.

| Variable                | Contenido                                                                                        |
| ----------------------- | ------------------------------------------------------------------------------------------------ |
| `SES_CONFIGURATION_SET` | Configuration set con los eventos Delivery, Bounce, Complaint y Reject                           |
| `SES_TOPIC_ARN`         | Tema de SNS suscrito a `https://TU-SERVIDOR/webhooks/ses/platform`                               |
| `SES_QUEUE_URL`         | En lugar del anterior, una cola de SQS suscrita al tema. No se pierden avisos si el servidor cae |
| `SES_ACCOUNT_ID`        | Opcional. Cada empresa recibe su propio tenant de SES, con reputación separada                   |
| `SES_ROLE_ARN`          | Solo si SES está en otra cuenta de AWS: el rol que asume el servidor                             |

Con cola hacen falta `sqs:ReceiveMessage` y `sqs:DeleteMessage`. Con tenants: `ses:CreateTenant`,
`ses:GetTenant`, `ses:CreateTenantResourceAssociation`, `ses:DeleteTenantResourceAssociation` y
`ses:UpdateReputationEntityCustomerManagedStatus`.

## SMTP

- Puertos permitidos: 25, 465, 587 y 2525. TLS es obligatorio.
- El servidor tiene que tener una dirección pública. Para un servidor interno, el administrador lo agrega
  a `MALKA_TRUSTED_SMTP_HOSTS`; en ese caso tampoco se exige TLS.
- No informa rebotes ni quejas: los correos rebotados llegan a la casilla del remitente.
- Envía `MALKA_SMTP_RATE` correos por segundo. Consultá el límite de tu proveedor.

## Cómo se verifica un dominio

1. **Propiedad:** un registro TXT distinto para cada empresa.
2. **Firma DKIM:** la confirma SES; con SMTP se comprueba que la clave esté publicada.

SPF y DMARC se recomiendan, pero no bloquean. Un dominio verificado pertenece a una sola empresa. Los
pendientes se revisan cada hora durante 14 días y los verificados, una vez por día. Si un registro
desaparece, el dominio deja de estar verificado; si la consulta DNS falla, conserva su estado.
