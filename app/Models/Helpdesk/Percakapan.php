<?php

namespace App\Models\Helpdesk;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Percakapan extends Model
{
    protected $table = 'core_helpdesk_percakapan';

    protected $fillable = ['user_id', 'pesan_terakhir_at'];

    protected $casts = ['pesan_terakhir_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function pesan()
    {
        return $this->hasMany(Pesan::class, 'percakapan_id');
    }

    public function pesanTerakhir()
    {
        return $this->hasOne(Pesan::class, 'percakapan_id')->latestOfMany();
    }
}
