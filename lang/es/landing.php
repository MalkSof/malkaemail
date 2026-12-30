<?php

// Texts of the public page. Only used with MALKA_LANDING=true.
return [
    'title' => 'Malka Mail: email marketing para tiendas y pymes',
    'description' => 'Mandá campañas de correo desde tu propio dominio y mirá cuántos abrieron e hicieron clic. En español, de código abierto. Alternativa a Mailchimp y Brevo.',

    'nav' => ['features' => 'Qué hace', 'prices' => 'Precios', 'options' => 'Cómo usarlo', 'questions' => 'Preguntas', 'login' => 'Entrar', 'skip' => 'Ir al contenido'],

    'hero' => [
        'title' => 'El correo de tu tienda, bien mandado',
        'text' => 'Diseñá tu campaña, elegí a quién va y mirá cuántos la abrieron. Malka Mail es email marketing en español para tiendas y pymes, con código abierto.',
        'request' => 'Pedir acceso',
        'register' => 'Crear una cuenta',
        'self_host' => 'Instalarlo en mi servidor',
        'price' => 'Desde US$ :price por mes. Gratis hasta :contacts contactos.',
    ],

    // The sample email of the drawing.
    'sample' => [
        'label' => 'Dibujo de un correo de ejemplo que sale de un sobre',
        'from' => 'Café del Sur',
        'subject' => 'Llegó el blend de otoño',
        'title' => '20% de descuento',
        'text' => 'Hola, Lucía: esta semana, en toda la tienda.',
        'button' => 'Comprar ahora',
        'postmark' => 'ENVIADO',
    ],

    'features' => [
        'title' => 'De tu lista de clientes a su bandeja',
        'editor' => [
            'title' => 'Diseñás arrastrando bloques',
            'text' => 'Partí de una plantilla o de cero. Sumá textos, fotos, botones y el nombre de cada cliente. Antes de enviar, mirás cómo queda en el celular y te mandás una prueba.',
            'alt' => 'Editor de Malka Mail con un correo de descuento y los bloques para agregar',
        ],
        'report' => [
            'title' => 'Sabés qué pasó con cada envío',
            'text' => 'Cuántos correos llegaron, cuántas personas los abrieron, en qué enlace hicieron clic y cuántas se dieron de baja.',
            'alt' => 'Informe de una campaña con los correos enviados, entregados, abiertos y con clic',
        ],
        'contacts' => [
            'title' => 'Le escribís a quien corresponde',
            'text' => 'Importá tus contactos desde un CSV y ordenalos con listas, etiquetas y campos propios. Después armás segmentos, como "clientes de Rosario que se sumaron este mes".',
            // The drawing of a segment: name, city and whether it is chosen.
            'segment' => 'Clientes de Rosario',
            'people' => [['Lucía Paz', 'Rosario', true], ['Martín Gil', 'Salta', false], ['Ana Ruiz', 'Rosario', true], ['Joaquín Sosa', 'Rosario', true]],
        ],
    ],

    'care' => [
        'title' => 'Cuidamos el envío por vos',
        'items' => [
            ['Nadie recibe dos veces la misma campaña', 'Aunque se corte la conexión o pauses por la mitad.'],
            ['Sale desde tu dominio', 'Te damos los registros que hay que cargar y revisamos que estén bien.'],
            ['Las direcciones que fallan se bloquean solas', 'También las de quienes te marcan como spam. Así cuidás tu reputación.'],
            ['La baja es con un clic', 'Quien se da de baja no vuelve a recibir, aunque lo importes otra vez.'],
        ],
    ],

    'prices' => [
        'title' => 'Pagás menos de la mitad que en Mailchimp',
        'text' => 'Elegís según cuántos contactos tenés. Todos los planes traen todas las funciones.',
        'question' => '¿Cuántos contactos tenés?',
        'month' => 'por mes',
        'includes' => 'Hasta :contacts contactos y :emails correos por mes.',
        'versus' => 'En Mailchimp: US$ :price por mes',
        'contacts' => 'Contactos',
        'emails' => 'Correos por mes',
        'up_to' => 'Hasta',
        'free' => 'Gratis',
        'terms' => 'Precios por mes, en dólares y sin impuestos. ¿Tenés más contactos? Escribinos y te pasamos un precio.',
        'source' => 'Mailchimp: precio de lista de su plan Essentials para los mismos contactos y correos, al :date. Ese día ofrecía 50% de descuento el primer año, y aun así costaba más. Fuente:',
    ],

    'options' => [
        'title' => 'Dos maneras de usarlo',
        'hosted' => [
            'title' => 'En nuestra plataforma',
            'text' => 'Nosotros nos ocupamos del servidor y de los envíos. Estamos sumando tiendas de a poco y revisamos cada pedido.',
        ],
        'own' => [
            'title' => 'En tu servidor',
            'text' => 'Es gratis y tiene todas las funciones. Necesitás un servidor con Docker y una cuenta de Amazon SES o de cualquier SMTP.',
            'button' => 'Ver el código en GitHub',
        ],
    ],

    'questions' => [
        'title' => 'Preguntas frecuentes',
        'items' => [
            ['¿Cuánto cuesta?', 'En tu propio servidor no pagás licencia: solo el servidor y lo que cobre tu proveedor de envíos. En nuestra plataforma es gratis hasta 100 contactos y 300 correos por mes. Después pagás según tus contactos, desde US$ 6 por mes.'],
            ['¿Puedo traer mis contactos de Mailchimp o Brevo?', 'Sí. Exportalos desde ahí en un archivo CSV e importalos en Malka Mail. Elegís qué columna va en cada campo.'],
            ['¿Se conecta con Tiendanube, Shopify o WooCommerce?', 'Todavía no de forma automática. Por ahora se pasan los clientes con un archivo CSV.'],
            ['¿Tiene automatizaciones, SMS o WhatsApp?', 'No. Hoy hace campañas de correo. Si necesitás carritos abandonados o secuencias automáticas, todavía no es para vos.'],
            ['¿Necesito un dominio propio?', 'Sí, por ejemplo tutienda.com. Con una dirección de Gmail o Hotmail los correos masivos terminan en spam.'],
            ['¿Puedo escribirle a una base comprada?', 'No. Solo a personas que aceptaron recibir tus correos. Es lo que mantiene los envíos fuera de spam para todos.'],
            ['¿Y si después me quiero ir?', 'Exportás tus contactos cuando quieras. Como el código es abierto, también podés seguir usando el mismo programa en tu servidor.'],
        ],
    ],

    'guides' => [
        'nav' => 'Guías',
        'title' => 'Guías de email marketing',
        'description' => 'Guías cortas en español para mandar mejores correos desde tu tienda: cómo empezar, cómo no caer en spam, qué asunto usar y qué herramienta elegir.',
        'updated' => 'Actualizada el :date',
        'more' => 'Seguí leyendo',
    ],

    'form' => [
        'title' => 'Pedí acceso para tu tienda',
        'text' => 'Leemos cada pedido. Si podemos sumarte, te llega un correo con el enlace para crear tu cuenta.',
        'company' => 'Nombre de la tienda o empresa',
        'email' => 'Correo electrónico',
        'message' => 'Contanos a cuántas personas les escribirías (opcional)',
        'privacy' => 'Usamos estos datos solo para responderte.',
        'button' => 'Pedir acceso',
        'done' => 'Recibimos tu pedido. Te vamos a responder por correo.',
    ],

    'footer' => ['made_by' => 'Hecho por Malka Digital', 'code' => 'Código fuente', 'abuse' => 'Denunciar un correo', 'language' => 'English'],
];
