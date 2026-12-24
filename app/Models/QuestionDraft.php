<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

/** A question written by AI that no teacher has approved yet. */
class QuestionDraft extends Question
{
    protected $table = 'question_drafts';

    /** Move it into the bank, with a teacher's changes if there are any. Two people pressing at once add it once. */
    public function approve(User $by, array $changes = []): void
    {
        DB::transaction(function () use ($by, $changes) {
            $draft = self::whereKey($this->id)->lockForUpdate()->firstOrFail();

            // query() matters: in a child class, Question::create() would run on this draft and make another draft.
            Question::query()->create(['created_by' => $by->id] + $changes + $draft->only($draft->getFillable()));
            $draft->delete();
        });
    }
}
