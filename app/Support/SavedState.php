<?php

namespace App\Support;

/**
 * A short code for what the site holds about a register, a diary entry or the marks of a paper. A device
 * keeps the code it saw. If the code differs when the device sends its work, someone else changed it meanwhile.
 */
class SavedState
{
    /** @return array<int, array{string, ?string}> status and note by student id */
    public static function ofRegister(iterable $records): array
    {
        return collect($records)->mapWithKeys(fn ($row) => [$row->student_id => [$row->status, $row->remarks]])->sortKeys()->all();
    }

    /** @return array<int, ?float> marks by student id. Null means absent. */
    public static function ofMarks(iterable $marks): array
    {
        return collect($marks)->mapWithKeys(fn ($row) => [$row->student_id => $row->marks === null ? null : (float) $row->marks])->sortKeys()->all();
    }

    /** @return array<int, ?string> */
    public static function ofDiary(?object $entry): array
    {
        return $entry ? [$entry->classwork, $entry->homework] : [];
    }

    /** Empty when nothing was saved yet, so a device needs no copy to know the code of a coming day. */
    public static function code(array $state): string
    {
        return $state ? md5(json_encode($state)) : '';
    }
}
