<?php

namespace App\Services;

use App\Models\SchoolClass;
use Illuminate\Support\Facades\DB;

class SchoolClassAllocationWriter
{
    /**
     * @param  array<int, array{group_id: int, room_id: int}>  $assignments
     * @param  array<int, int|string>  $unassignedGroups
     * @return array{auto: int, manual: int, unassigned: int}
     */
    public static function apply(array $assignments, array $unassignedGroups = []): array
    {
        return DB::transaction(function () use ($assignments, $unassignedGroups) {
            $autoCount = 0;

            foreach ($assignments as $assignment) {
                SchoolClass::where('id', $assignment['group_id'])
                    ->update(['room_id' => $assignment['room_id']]);
                $autoCount++;
            }

            $unassignedGroups = array_values(array_unique(array_map('intval', $unassignedGroups)));
            $manualCount = 0;

            if (! empty($unassignedGroups)) {
                $alreadyAllocated = SchoolClass::whereIn('id', $unassignedGroups)
                    ->whereNotNull('room_id')
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                $toClear = array_diff($unassignedGroups, $alreadyAllocated);

                if (! empty($toClear)) {
                    SchoolClass::whereIn('id', $toClear)->update(['room_id' => null]);
                }

                $manualCount = count($alreadyAllocated);
            }

            return [
                'auto' => $autoCount,
                'manual' => $manualCount,
                'unassigned' => count($unassignedGroups) - $manualCount,
            ];
        });
    }
}
