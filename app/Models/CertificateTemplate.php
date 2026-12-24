<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Wording with {placeholders} that are filled from the student's record, and [notes in square
 * brackets] that the office replaces by hand before a certificate is issued.
 */
class CertificateTemplate extends Model
{
    public const PLACEHOLDERS = [
        'student_name'   => 'Student name',
        'parent_name'    => 'Parent name',
        'son_daughter'   => 'Son or daughter',
        'he_she'         => 'He or she',
        'his_her'        => 'His or her',
        'admission_no'   => 'Admission number',
        'class'          => 'Class',
        'date_of_birth'  => 'Date of birth',
        'admission_date' => 'Admission date',
        'b_form_number'  => 'B-Form number',
        'school_name'    => 'School name',
    ];

    /** Starting points for a new school. It can change or delete them. */
    public const DEFAULTS = [
        'School Leaving Certificate' => "This is to certify that {student_name}, {son_daughter} of {parent_name}, was a student of {school_name}.\n\n"
            . "Admission number: {admission_no}\nDate of birth: {date_of_birth}\nDate of admission: {admission_date}\nClass last attended: {class}\n"
            . "Date of leaving: [date of leaving]\nReason for leaving: [reason for leaving]\nSchool dues: [all paid, or the amount owed]",
        'Character Certificate' => "This is to certify that {student_name}, {son_daughter} of {parent_name}, admission number {admission_no}, has studied at {school_name} in {class}.\n\n"
            . "To the best of our knowledge, {his_her} conduct and character have been [good, very good or excellent].",
        'Bonafide Certificate' => "This is to certify that {student_name}, {son_daughter} of {parent_name}, admission number {admission_no}, is a bona fide student of {school_name} and is studying in {class}.\n\n"
            . "According to our records, {his_her} date of birth is {date_of_birth}.\n\nThis certificate is issued at the request of the family for [purpose].",
    ];

    protected $fillable = ['institution_id', 'title', 'body'];

    /** The wording for one student. Details missing from the record stay as [Date of birth], to be filled in by hand. */
    public function textFor(Student $student): string
    {
        $parents = $student->guardians->sortByDesc('pivot.is_primary');
        $parent  = $parents->firstWhere('relation', 'father') ?? $parents->first();
        $gender  = $student->user->gender;
        $values  = [
            'student_name'   => $student->name,
            'parent_name'    => $parent?->name,
            'son_daughter'   => ['male' => 'son', 'female' => 'daughter'][$gender] ?? 'child',
            'he_she'         => ['male' => 'he', 'female' => 'she'][$gender] ?? 'they',
            'his_her'        => ['male' => 'his', 'female' => 'her'][$gender] ?? 'their',
            'admission_no'   => $student->student_id,
            'class'          => $student->gradeLevel?->name,
            'date_of_birth'  => $student->user->date_of_birth?->format('j F Y'),
            'admission_date' => $student->admission_date?->format('j F Y'),
            'b_form_number'  => $student->b_form_number,
            'school_name'    => $student->institution->name,
        ];

        $replace = [];
        foreach (self::PLACEHOLDERS as $key => $label) {
            $replace['{' . $key . '}'] = $values[$key] ?: "[{$label}]";
        }

        return strtr($this->body, $replace);
    }
}
