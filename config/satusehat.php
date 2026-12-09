<?php

$environment = env('SATUSEHAT_ENV', 'development');

/*
|--------------------------------------------------------------------------
| Base URL per environment
|--------------------------------------------------------------------------
|
| Satu Sehat memisahkan lingkungan development dan production. URL OAuth dan
| FHIR diturunkan dari base URL di bawah supaya nilai yang dipakai klien selalu
| konsisten dengan environment yang aktif.
|
*/

$baseUrls = [
    'development' => 'https://api-satusehat-dev.dto.kemkes.go.id',
    'production'  => 'https://api-satusehat.kemkes.go.id',
];

// Environment yang tidak dikenal selalu jatuh ke development supaya salah
// konfigurasi tidak pernah mengirim data ke production.
if (! array_key_exists($environment, $baseUrls)) {
    $environment = 'development';
}

$baseUrl = $baseUrls[$environment];

return [

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    |
    | Atur environment untuk terhubung ke Satu Sehat: `development` atau
    | `production`.
    |
    */

    'environment' => $environment,

    /*
    |--------------------------------------------------------------------------
    | Base URL
    |--------------------------------------------------------------------------
    |
    | `base_urls` menyimpan peta environment ke host Satu Sehat, sedangkan
    | `base_url`, `oauth_base_url`, dan `fhir_base_url` adalah nilai turunan
    | untuk environment yang sedang aktif.
    |
    */

    'base_urls'      => $baseUrls,
    'base_url'       => $baseUrl,
    'oauth_base_url' => $baseUrl.'/oauth2/v1',
    'fhir_base_url'  => $baseUrl.'/fhir-r4/v1',

    /*
    |--------------------------------------------------------------------------
    | Organization ID
    |--------------------------------------------------------------------------
    |
    | @TODO untuk saat ini belum digunakan
    |
    */

    'organization_id' => env('SATUSEHAT_ORGANIZATION_ID'),

    /*
    |--------------------------------------------------------------------------
    | API Configuration
    |--------------------------------------------------------------------------
    |
    | Atur client key dan secret key. Diharap **UNTUK TIDAK HARDCODE VALUENYA DISINI**.
    | Simpan value client dan secret di file .env
    |
    */

    'client' => env('SATUSEHAT_CLIENT'),
    'secret' => env('SATUSEHAT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Timeout
    |--------------------------------------------------------------------------
    |
    | Batas waktu permintaan HTTP ke Satu Sehat dalam detik.
    |
    */

    'timeout' => (int) env('SATUSEHAT_TIMEOUT', 20),
];
