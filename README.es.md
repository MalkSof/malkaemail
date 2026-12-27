# Malka Mail

[English](README.md)

Email marketing open source para tiendas y pymes de habla hispana.
Una alternativa a Brevo y Mailchimp que podés instalar en tu servidor.
Creado por [Malka Digital](https://github.com/MalkSof).

![Informe de una campaña](docs/images/report.png)

## Qué hace

- **Contactos:** listas, etiquetas, campos propios, segmentos e importación de CSV con prueba del permiso.
- **Correos:** editor visual, plantillas, imágenes y datos de cada contacto.
- **Campañas:** enviar, programar, pausar, reanudar y cancelar. Nadie recibe dos veces la misma.
- **Resultados:** entregas, aperturas, clics, rebotes, quejas y bajas.
- **Tu proveedor:** Amazon SES o cualquier SMTP.
- **Varias empresas** en un servidor, aisladas entre sí, con dueños, editores y lectores.

Todavía no tiene automatizaciones, formularios de suscripción, SMS, WhatsApp ni API pública.

| Editor                                       | Inicio                                       |
| -------------------------------------------- | -------------------------------------------- |
| ![Editor de correos](docs/images/editor.png) | ![Primeros pasos](docs/images/dashboard.png) |

## Instalación

Necesitás un servidor con Docker, Docker Compose, 2 GB de memoria y un dominio que apunte a él.

```sh
git clone https://github.com/MalkSof/malkaemail.git
cd malkaemail
cp .env.example .env   # completá APP_URL y los datos MAIL_
./install.sh
```

El instalador genera las claves, inicia los servicios y te pide los datos del administrador. Con una
dirección `https://` el certificado se obtiene solo.

Los datos `MAIL_` son para los avisos de la aplicación, como recuperar la contraseña. Las campañas salen
por el proveedor que cada empresa conecta desde la pantalla.

## Actualización

Primero hacé una [copia de seguridad](docs/administration.md#copias-de-seguridad).

```sh
git pull
docker compose build
docker compose run --rm app php artisan migrate --force
docker compose up -d
```

## Documentación

[Campañas](docs/campaigns.md) · [Contactos](docs/contacts.md) · [Proveedores y dominios](docs/providers.md) ·
[Administración](docs/administration.md) · [Permisos](docs/security/permissions.md) · [Datos](docs/security/data.md) ·
[Decisiones](DECISIONS.md)

## Privacidad

Sin telemetría.

## Licencia

[AGPL-3.0](LICENSE). Si ofrecés una versión modificada por red, tenés que compartir su código:
configurá `MALKA_SOURCE_URL` con tu repositorio.

[Contribuir](CONTRIBUTING.md) · [Seguridad](SECURITY.md) · [Cambios](CHANGELOG.md)
