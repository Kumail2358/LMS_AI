<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A syllabus topic that a class section has been taught. */
class CoveredTopic extends Model
{
    protected $fillable = ['class_section_id', 'syllabus_topic_id', 'covered_on'];
    protected $casts    = ['covered_on' => 'date'];
}
