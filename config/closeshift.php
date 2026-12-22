<?php

return [
    // Disk privat untuk bukti transaksi. Jangan diarahkan ke disk "public".
    'attachment_disk' => env('CLOSE_SHIFT_DISK', 'local'),
    'attachment_max_kb' => (int) env('CLOSE_SHIFT_MAX_KB', 5120),
    'attachment_max_per_type' => 10,

    // Pengingat dikirim sekian menit sebelum jam tutup shift.
    'remind_before_minutes' => (int) env('CLOSE_SHIFT_REMIND_BEFORE', 30),

    // Batas baris laporan PDF; di atas ini pengguna diarahkan ke Excel.
    'pdf_max_rows' => 1500,
];
