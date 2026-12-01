<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // Feriados nacionales del Perú («Cargar feriados Perú»): Nager.Date es gratuita y no pide llave. {year} se
    // reemplaza por el año. Si no responde dentro del tiempo indicado (segundos), se usa la lista del sistema.
    'holidays' => [
        'url' => env('HOLIDAYS_API_URL', 'https://date.nager.at/api/v3/PublicHolidays/{year}/PE'),
        'timeout' => (int) env('HOLIDAYS_API_TIMEOUT', 8),
    ],

    // Notificaciones push a la app del vecino (Firebase Cloud Messaging, API HTTP v1). Sin «credentials» no se envía nada: el sistema
    // funciona igual y las notificaciones quedan apagadas. Ver «Notificaciones push (Firebase)» en el README.
    'fcm' => [
        // Ruta del JSON de la cuenta de servicio de Firebase (relativa a la carpeta del proyecto, o absoluta). Es un secreto: no se sube a git.
        'credentials' => env('FCM_CREDENTIALS'),
        // Opcional: si no se indica se lee del propio JSON de la cuenta de servicio.
        'project_id' => env('FCM_PROJECT_ID'),
        // Se antepone al nombre de los temas por zona. Vacío en producción; en otro entorno (local, pruebas) lleva el nombre del entorno
        // para que una prueba hecha en una PC no avise a los vecinos reales.
        'topic_prefix' => env('FCM_TOPIC_PREFIX'),
        // Segundos máximos de espera a Google por cada llamada.
        'timeout' => (int) env('FCM_TIMEOUT', 5),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
