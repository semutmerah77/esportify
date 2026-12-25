<?php

return [
    // Revisi PB-18/PB-19 (R17.14, R17.18): masa banding turnamen sebelum sanksi Suspend dan
    // penghentian turnamen berlaku otomatis (scheduler sanksi:berlakukan-kedaluwarsa).
    // Asli: 7 hari = 10080 menit. Untuk pengujian pakai angka kecil, misalnya 5.
    'masa_banding_menit' => 5,
];