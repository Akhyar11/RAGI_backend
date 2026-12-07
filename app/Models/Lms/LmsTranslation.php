<?php

namespace App\Models\Lms;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LmsTranslation extends Model
{
    protected $table = 'lms_translations';

    protected $fillable = [
        'hash',
        'source_lang',
        'target_lang',
        'mode',
        'context',
        'source_text',
        'translated_text',
        'provider',
        'char_count',
        'requested_by',
    ];

    protected $casts = [
        'char_count' => 'integer',
        'requested_by' => 'integer',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
