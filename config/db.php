<?php

return [
    'class' => 'yii\db\Connection',
    'dsn' => getenv('DB_DSN') ?: 'mysql:host=db;dbname=yii2db',
    'username' => getenv('DB_USER') ?: 'yii2user',
    'password' => getenv('DB_PASSWORD') ?: throw new RuntimeException('Falta configurar DB_PASSWORD.'),
    'charset' => 'utf8',
];
