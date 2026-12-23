<?php
declare(strict_types=1);

return [
    'db_host' => getenv('DB_HOST') ?: '127.0.0.1',
    'db_name' => getenv('DB_NAME') ?: 'smart_finance',
    'db_user' => getenv('DB_USER') ?: 'root',
    'db_pass' => getenv('DB_PASS') ?: '',
    'timezone' => getenv('APP_TIMEZONE') ?: 'Africa/Cairo',
    'python_bin' => getenv('PYTHON_BIN') ?: 'python',
];
