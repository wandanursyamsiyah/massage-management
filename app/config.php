<?php
// Isi sesuai data database dari panel hosting Anda.
return [
    'db_host' => 'localhost',                    // CWP/cPanel biasanya 'localhost'. InfinityFree: salin "MySQL Hostname" (mis. sql301.infinityfree.com)
    'db_port' => 3306,
    'db_name' => 'NAMA_DATABASE_LENGKAP',        // nama lengkap termasuk awalan akun, mis. massagem_terapis
    'db_user' => 'USER_DATABASE',                // pengguna database (bukan username panel)
    'db_pass' => '',                             // password pengguna database. Jangan dibagikan ke siapa pun, termasuk di chat
    'setup_key' => 'GANTI-DENGAN-KODE-RAHASIA',  // kode karangan Anda sendiri; dipakai sekali di setup.php
    'timezone' => 'Asia/Jakarta',
];
