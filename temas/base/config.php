<?php
/**
 * Tema base (marca neutra de demo). Para un cliente: copiar a temas/<cliente>/config.php,
 * completar lo que cambia y poner TEMA=<cliente> en .env. Ver temas/README.md.
 * Los secretos (base de datos, mail) van en .env, nunca acá.
 */
return [
    // Marca y palabras visibles
    'NOMBRE_NEGOCIO' => 'Turnero',
    'ETIQUETA_PROFESIONAL' => 'Profesional',
    'ETIQUETA_PROFESIONALES' => 'Profesionales',
    'ETIQUETA_LOCAL' => 'Sede',
    'ETIQUETA_LOCALES' => 'Sedes',
    'ETIQUETA_SERVICIO' => 'Servicio',

    // Contacto (vacío = no se muestra)
    'CONTACT_EMAIL' => '',
    'CONTACT_PHONE' => '',
    'CONTACT_ADDRESS' => '',
    'INSTAGRAM_HANDLE' => '',
    'INSTAGRAM_URL' => '',
    'TIKTOK_URL' => '',
    'WHATSAPP_URL' => '',
    'GOOGLE_MAPS_EMBED_URL' => '',
    'HORARIO_TEXTO' => '', // vacío = se arma solo con las franjas y días de abajo

    // Horario del local (quien no tenga franjas propias usa este). Días ISO: 1 = lunes ... 7 = domingo.
    'TURNOS_BLOQUES' => [['10:30', '20:30']],
    'TURNOS_DIAS_CERRADOS' => [7],
    'TURNOS_SLOT_MIN' => 30,

    // Reglas de reserva
    'TURNOS_ANTICIPACION_MIN_MIN' => 60,
    'TURNOS_ANTICIPACION_MAX_DIAS' => 30,
    'TURNOS_MAX_SEMANA' => 3,
    'TURNOS_CANASTA_POLITICA' => 'canasta',
    'TURNOS_MAX_CANASTA' => 3,
    'TURNOS_MAX_POR_DIA' => 1,
];
