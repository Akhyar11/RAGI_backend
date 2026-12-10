<?php

namespace App\Models\Lms;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ForumPost extends Model
{
    use SoftDeletes;

    protected $table = 'lms_forum_post';

    protected $fillable = [
        'topik_id',
        'parent_id',
        'user_id',
        'nama_penulis',
        'isi',
        'deleted_by',
        'deleted_by_name',
    ];

    /**
     * Penanda `is_edited` & `is_deleted` dihitung dari timestamp agar konsisten.
     */
    protected $appends = ['is_edited', 'is_deleted'];

    public function topik()
    {
        return $this->belongsTo(ForumTopik::class, 'topik_id');
    }

    public function parent()
    {
        return $this->belongsTo(ForumPost::class, 'parent_id');
    }

    public function balasan()
    {
        return $this->hasMany(ForumPost::class, 'parent_id')
            ->withTrashed()
            ->orderBy('created_at');
    }

    public function penulis()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function penghapus()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Apakah pesan pernah diedit (dibandingkan dengan waktu dibuat).
     * Pesan yang sudah dihapus tidak ditandai sebagai diedit.
     */
    public function getIsEditedAttribute(): bool
    {
        if ($this->deleted_at !== null || ! $this->created_at || ! $this->updated_at) {
            return false;
        }

        return $this->updated_at->gt($this->created_at);
    }

    public function getIsDeletedAttribute(): bool
    {
        return $this->deleted_at !== null;
    }

    public function toArray(): array
    {
        $data = parent::toArray();
        if ($this->trashed()) {
            $data['isi'] = '';
        }

        return $data;
    }
}
