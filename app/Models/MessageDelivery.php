<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;

/** One message to one person through one channel. */
class MessageDelivery extends Model
{
    use BelongsToCampus;

    public const STATUSES = ['queued' => 'Waiting', 'sending' => 'Sending', 'sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'No address'];

    protected $fillable = ['institution_id', 'campus_id', 'user_id', 'channel', 'address', 'title', 'body', 'status', 'attempts', 'error', 'send_after', 'sent_at'];
    protected $casts    = ['send_after' => 'datetime', 'sent_at' => 'datetime'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function user()        { return $this->belongsTo(User::class); }
}
