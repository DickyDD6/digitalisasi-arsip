<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Disk dan file yang diimpor
    |--------------------------------------------------------------------------
    |
    | Command `php artisan documents:import-r2` hanya MEMBACA file di disk ini.
    | File di R2 tidak pernah diubah atau dihapus.
    |
    */

    'disk' => 'r2',

    /*
    |--------------------------------------------------------------------------
    | Metadata default
    |--------------------------------------------------------------------------
    |
    | Nilai ini dipakai untuk semua file yang tidak punya override di bawah.
    | `uploaded_by` adalah ID user di tabel users (1 = Manager pertama).
    | `status` harus salah satu: menunggu verifikasi | terverifikasi | tidak terverifikasi.
    |
    */

    'defaults' => [
        'uploaded_by' => 1,
        'prodi' => 'Teknik Informatika',
        'status' => 'menunggu verifikasi',
        'tahun_ajaran' => '2026/2027',
        'mata_kuliah' => 'Belum Diisi',
        'kelas' => 'A',
        'tahun_lulus' => '2026',
        'npm' => '00000000',
    ],

    /*
    |--------------------------------------------------------------------------
    | Daftar file lama di R2 dan override metadata
    |--------------------------------------------------------------------------
    |
    | Key = path file di bucket R2. Value = metadata khusus file tersebut
    | (menimpa metadata default). Tipe dokumen diambil otomatis dari segmen
    | path setelah `archives/` (nilai/transkrip/ijazah/berita_acara_sidang).
    |
    | Nilai default di bawah sengaja dibuat berbeda supaya `duplicate_key`
    | kelima file tidak bentrok. Ganti dengan metadata asli bila sudah tahu.
    |
    */

    'files' => [
        'archives/nilai/2026/11/2l0oNaap6lzSnQLBAorRmrzA01a3ybTFfPhVIKJI.pdf' => [
            'mata_kuliah' => 'Belum Diisi 1',
            'kelas' => 'A',
        ],
        'archives/nilai/2026/11/oXrQdxP92Ugm2sufFNFr572Iqf4Q6tbSeEvvZGfu.pdf' => [
            'mata_kuliah' => 'Belum Diisi 2',
            'kelas' => 'A',
        ],
        'archives/nilai/2026/12/WaImymOSdgWliIpZxW9OcA0QYv3skINHwQeXD9eN.pdf' => [
            'mata_kuliah' => 'Belum Diisi 3',
            'kelas' => 'A',
        ],
        'archives/transkrip/2026/12/N1B7yTre6AgL2UqdkxhqC0sKUjSLDnWhrxSYTSoW.pdf' => [
            'npm' => '00000001',
        ],
        'archives/transkrip/2026/12/cwxXaop4ghEAshorQFaOHvzrJNfnvxJJbNQEcKsq.pdf' => [
            'npm' => '00000002',
        ],
    ],

];
