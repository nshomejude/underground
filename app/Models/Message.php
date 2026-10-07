<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'conversation_id',
        'sender_id',
        'body',
        'read_at',
        'reported_at',
        'report_reason',
        'reported_by',
        'notified_at',
    ];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'reported_at' => 'datetime', 'notified_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
