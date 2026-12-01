<?php

namespace App\Models;

use Database\Factories\PlatformFailureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformFailure extends Model
{
    /** @use HasFactory<PlatformFailureFactory> */
    use HasFactory;

    protected $fillable = ['business_id', 'channel', 'subject', 'subject_id', 'error_type', 'resolved_at'];

    public function business(): BelongsTo
    {
        return $this->belongsTo(User::class, 'business_id');
    }

    public function canRetry(): bool
    {
        return $this->resolved_at === null
            && $this->channel === 'pdf'
            && in_array($this->subject, ['invoice', 'quotation', 'receipt'], true)
            && $this->business_id !== null
            && $this->subject_id !== null;
    }

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
