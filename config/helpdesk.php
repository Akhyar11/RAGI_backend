<?php

return [
    // Lampiran chat dihapus setelah sekian hari; teks pesan tetap tersimpan.
    'retensi_lampiran_hari' => (int) env('HELPDESK_RETENSI_LAMPIRAN_HARI', 7),
    'maks_lampiran_kb' => (int) env('HELPDESK_MAKS_LAMPIRAN_KB', 10240),
    'tipe_lampiran' => ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt'],
];
