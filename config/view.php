<?php

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    |
    | Most templating systems load templates from disk. Here you may specify
    | an array of paths that should be checked for your views. Of course
    | the usual Laravel view path has already been registered for you.
    |
    */

    'paths' => [
        resource_path('views'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Compiled View Path
    |--------------------------------------------------------------------------
    |
    | Menggunakan fallback storage_path('framework/views') secara langsung
    | (tanpa realpath() yang mengembalikan false jika direktori belum ada)
    | serta operator ?: agar string kosong pada .env tidak memicu error
    | "Please provide a valid cache path." di Docker / Linux lokal.
    |
    */

    'compiled' => env('VIEW_COMPILED_PATH') ?: storage_path('framework/views'),

];
