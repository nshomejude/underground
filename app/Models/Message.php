<?php

declare(strict_types=1);

namespace App\Models;

use Application\Messaging\Support\UnreadCountCache;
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

    protected static function booted(): void
    {
        // The unread badge is cached per user (UnreadCountCache): any model write refreshes both parties.
        $forget = function (self $message): void {
            $link = Conversation::query()->find($message->conversation_id)?->link;
            if ($link !== null) {
                UnreadCountCache::forget((int) $link->requester_id);
                UnreadCountCache::forget((int) $link->addressee_id);
            }
        };
        self::saved($forget);
        self::deleted($forget);
    }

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
