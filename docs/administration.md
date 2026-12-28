# Administración del servidor

## Administradores

El primero se crea al instalar. Para sumar o quitar otros:

```sh
docker compose exec app php artisan malka:admin persona@example.com
docker compose exec app php artisan malka:admin persona@example.com --remove
```

El panel **Administración** exige la verificación en dos pasos. Muestra los números, los dominios y los
asuntos de cada empresa, nunca sus contactos. Las colas se ven en `/horizon`.

## Abrir el servidor a otras empresas

| Variable                                    | Qué hace                                                                  |
| ------------------------------------------- | ------------------------------------------------------------------------- |
| `MALKA_REGISTRATION`                        | `open`, `invite` o `closed`                                               |
| `MALKA_LANDING`                             | Página pública de presentación en `/`, `/en` y `/guias`                   |
| `MALKA_REQUIRE_APPROVAL`                    | Cada empresa nueva espera tu aprobación para enviar                       |
| `MALKA_DAILY_LIMIT`                         | Correos por día de cada empresa. En el panel se puede cambiar una por una |
| `MALKA_AUTO_SUSPEND`                        | Suspende sola a la empresa que pasa los límites de abajo. Si no, avisa    |
| `MALKA_MAX_BOUNCES`, `MALKA_MAX_COMPLAINTS` | Porcentajes en 30 días: 4 y 0,1                                           |
| `MALKA_REPUTATION_MIN_SENT`                 | Con menos envíos que estos no se juzga: 1000                              |
| `MALKA_OWNERS_NEED_2FA`                     | Los dueños de empresas también necesitan verificación en dos pasos        |
| `MALKA_POWERED_BY`                          | "Enviado con Malka Mail" al pie de las campañas                           |

Hacen falta además tres quejas como mínimo para suspender por quejas. Al volver a aprobar una empresa, la
cuenta empieza de nuevo. Los dueños reciben un correo con el motivo de cada suspensión.

## Página pública y pedidos de acceso

Con `MALKA_LANDING=true` y registro `invite`, la página tiene un formulario para pedir acceso. Los pedidos
llegan por correo a los administradores y se ven en **Administración → Pedidos de acceso**. "Invitar" manda
un enlace que sirve 30 días y solo con esa dirección. Al crear la cuenta, el pedido se borra.

Los textos están en `lang/{es,en}/landing.php`. Para sumar una guía, agregala en `config/guides.php` y
escribila en `resources/guides/{dirección}.md`.

## Denuncias

`/abuse` es un formulario público, enlazado desde la página de baja de cada correo. Las denuncias llegan
al panel y por correo a los administradores.

## Copias de seguridad

Hay que guardar tres cosas: la base, el volumen `storage` (imágenes) y el archivo `.env`. Sin `APP_KEY` no
se pueden leer las credenciales de los proveedores.

```sh
docker compose exec -T postgres pg_dump -U malka -Fc malka > malka.dump
docker compose exec -T app tar czf - -C /app/storage/app . > storage.tar.gz
```

Para restaurar en un servidor nuevo, con el mismo `.env`:

```sh
docker compose up -d postgres
docker compose exec -T postgres pg_restore -U malka -d malka --clean --if-exists < malka.dump
docker compose up -d
docker compose exec -T app tar xzf - -C /app/storage/app < storage.tar.gz
```

Guardá las copias cifradas y fuera del servidor. Cada tanto, probá restaurar una.

## Imágenes en S3

Con `FILESYSTEM_DISK=s3` y las variables `AWS_*`, las imágenes se guardan en S3. `MALKA_MEDIA_URL` es la
dirección pública de un CDN; sin ella, las sirve la aplicación.

## Tareas automáticas

El servicio `scheduler` reparte los envíos, revisa dominios y reputación, borra los datos de empresas
eliminadas y limpia archivos viejos. Tiene que estar siempre encendido y ser uno solo.
