<?php
return [
    'db_host'   => getenv('DB_HOST') ?: 'mysql-a18dbfd-massage-management.f.aivencloud.com',
    'db_port'   => (int)(getenv('DB_PORT') ?: 13386),
    'db_name'   => getenv('DB_NAME') ?: 'massagem_massage',
    'db_user'   => getenv('DB_USER') ?: 'avnadmin',
    'db_pass'   => getenv('DB_PASS') ?: 'AVNS_z5gWvggAOABGfrkywXC',
    'setup_key' => getenv('SETUP_KEY') ?: '7c4e9a1b2f8d0536e1a9c4b7f2d8e501',
    'timezone'  => 'Asia/Jakarta',
];
