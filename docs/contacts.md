# Contactos

## Importar un CSV

- Hasta 20 MB. Separador coma, punto y coma, tabulación o barra; UTF-8, UTF-16 o Windows-1252. Se detectan solos.
- La primera fila puede ser el encabezado o ya un contacto.
- Fechas: `2026-12-31` siempre; `31/12/2026` o `12/31/2026` según el formato elegido.
- Números: sin separador de miles. `1.234` se rechaza porque es ambiguo.
- Sí o no: `sí`, `yes`, `true`, `1`, `x` / `no`, `false`, `0`.

Cada fila omitida figura en el informe con su número y el motivo.

La importación avanza en lotes de 500. Cada lote guarda sus contactos y su posición en el archivo en la misma
transacción: si el proceso se corta, continúa sin repetir ni saltear filas. `malka:maintenance` retoma
cada cinco minutos las que quedaron detenidas.

## Direcciones bloqueadas

| Motivo                   | ¿La empresa lo puede deshacer? |
| ------------------------ | ------------------------------ |
| Se dio de baja           | No                             |
| Marcó como spam          | No                             |
| Rebotó                   | Sí                             |
| Bloqueado por la empresa | Sí                             |

Un bloqueo vale para una sola empresa y sobrevive al contacto.

## Qué datos se guardan y por cuánto tiempo

| Dato                                  | Se borra                                                        |
| ------------------------------------- | --------------------------------------------------------------- |
| Contacto, listas, etiquetas, permisos | Al eliminar el contacto                                         |
| Dirección en la supresión             | Al eliminar el contacto; queda su hash SHA-256                  |
| Archivo importado                     | A los cinco minutos de terminar, o en una semana si se abandona |
| Informe de filas omitidas             | A los 30 días                                                   |
| Todo lo de una empresa eliminada      | A los cinco minutos                                             |

El registro de actividad guarda el número del contacto, nunca su correo.
