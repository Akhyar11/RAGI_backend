<?php

return [
    // Lama audit log disimpan (hari). Log yang lebih tua dihapus permanen. 0 = simpan selamanya.
    'retention_days' => (int) env('AUDIT_LOG_RETENTION_DAYS', 7),
];
