<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One use of the AI. What was asked and answered is not kept here. */
class AiRequest extends Model
{
    public const FEATURES = ['ai-reports' => 'School report', 'ai-questions' => 'Question drafts', 'ai-lessons' => 'Lesson and slides'];
    public const STATUSES = ['running' => 'Not finished', 'done' => 'Done', 'unanswered' => 'No usable answer', 'failed' => 'Service did not answer'];

    protected $fillable = ['institution_id', 'user_id', 'feature', 'model', 'status', 'input_tokens', 'output_tokens', 'cost'];
    protected $casts    = ['cost' => 'float'];

    public function user() { return $this->belongsTo(User::class); }
}
