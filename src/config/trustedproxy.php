<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Container `api` tidak menerima koneksi langsung dari internet. Setiap
    | request lewat Traefik dulu, jadi REMOTE_ADDR yang dilihat PHP adalah IP
    | Traefik di jaringan Docker (mis. 172.18.0.2), bukan IP tablet.
    |
    | Selama daftar ini kosong, `$request->ip()` selalu berisi IP Traefik itu.
    | Akibatnya:
    | - `throttle:20,1` di /login-pin dan /auth/refresh dikunci per IP, jadi
    |   semua outlet berbagi SATU bucket 20 request/menit. Pergantian shift
    |   serentak di beberapa outlet saling mengunci (429).
    | - `close_day_logs.ip_address` dan audit lain mencatat IP yang tidak
    |   membedakan apa pun.
    |
    | Isi dengan IP/CIDR proxy, dipisah koma. `*` = percayai pemanggil
    | langsung, apa pun IP-nya. Itu hanya aman kalau app memang tidak bisa
    | dijangkau selain lewat proxy. Kosong = tidak ada proxy yang dipercaya
    | (cocok untuk `php artisan serve` di lokal).
    |
    | Nilai produksi diset di docker-compose.yml, bukan di src/.env.
    |
    | Dibaca dari sini, bukan dengan env() di middleware: entrypoint
    | menjalankan `config:cache`, dan setelah itu env() di luar config/
    | mengembalikan null.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
