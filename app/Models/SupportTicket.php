<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A helpdesk request or feedback message. `user_id` is set only when the sender
 * was signed in; a typed email address never links a ticket to an account.
 */
class SupportTicket extends Model
{
    public const OPEN = 'open';

    public const REPLIED = 'replied';

    public const RESOLVED = 'resolved';

    public const STATUSES = [
        self::OPEN => 'Open',
        self::REPLIED => 'Replied',
        self::RESOLVED => 'Resolved',
    ];

    public const CATEGORIES = [
        'payment' => 'Payment not received or not verified',
        'billing' => 'Plan, subscription or billing',
        'account' => 'Account approval or login',
        'upi_setup' => 'UPI account or email verification setup',
        'integration' => 'API, webhook or website integration',
        'feedback' => 'Feedback or suggestion',
        'other' => 'Other problem',
    ];

    protected $fillable = ['user_id', 'name', 'email', 'phone', 'category', 'message'];

    protected $attributes = ['status' => self::OPEN];

    protected function casts(): array
    {
        return ['replied_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Other problem';
    }

    public function reference(): string
    {
        return 'HD-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
