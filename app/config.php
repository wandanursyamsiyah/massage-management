<?php
return [
    'db_host'   => getenv('DB_HOST') ?: 'localhost',
    'db_port'   => (int)(getenv('DB_PORT') ?: 3306),
    'db_name'   => getenv('DB_NAME') ?: 'massagem_massage',
    'db_user'   => getenv('DB_USER') ?: 'root',
    'db_pass'   => getenv('DB_PASS') ?: 'cpSQ9K1ucHcR',
    'setup_key' => getenv('SETUP_KEY') ?: '7c4e9a1b2f8d0536e1a9c4b7f2d8e501',
    'timezone'  => 'Asia/Jakarta',
];
