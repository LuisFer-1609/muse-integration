<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcessedMessengerMessage extends Model
{
    protected $table = 'messenger_processed_messages';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'message_id',
        'sender_id',
        'recipient_id',
        'status',
        'report_id',
        'event_timestamp',
        'processed_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_timestamp' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
