<?php

namespace App\Models\Helpdesk;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Pesan extends Model
{
    protected $table = 'core_helpdesk_pesan';

    protected $fillable = [
        'percakapan_id', 'pengirim_id', 'is_balasan', 'isi', 'lampiran_path', 'lampiran_nama',
        'lampiran_mime', 'lampiran_ukuran', 'lampiran_dihapus_at', 'diterima_at', 'dibaca_at',
    ];

    protected $casts = ['is_balasan' => 'boolean', 'lampiran_dihapus_at' => 'datetime', 'diterima_at' => 'datetime', 'dibaca_at' => 'datetime'];

    public function pengirim()
    {
        return $this->belongsTo(User::class, 'pengirim_id');
    }
}
