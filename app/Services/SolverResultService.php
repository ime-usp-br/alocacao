<?php

namespace App\Services;

use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SolverLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SolverResultService
{
    public const VALID_STATUSES = ['optimal', 'feasible', 'stopped', 'infeasible', 'error'];

    public const SUCCESS_STATUSES = ['optimal', 'feasible'];

    public const FAILURE_STATUSES = ['infeasible', 'error'];

    public const PARTIAL_STATUS = 'stopped';

    public const TERMINAL_STATUSES = ['completed', 'partial', 'error', 'failed', 'cancelled', 'timeout'];

    /**
     * Validate the shared solver webhook token using a timing-safe comparison.
     */
    public static function tokenIsValid(Request $request): bool
    {
        $expectedToken = config('alocacao.solver.api_token');

        if (! is_string($expectedToken) || $expectedToken === '') {
            return false;
        }

        $providedToken = $request->header('X-Webhook-Token');

        if (! is_string($providedToken) || $providedToken === '') {
            return false;
        }

        return hash_equals($expectedToken, $providedToken);
    }

    public static function isValidStatus($status): bool
    {
        return is_string($status) && in_array($status, self::VALID_STATUSES, true);
    }

    public static function isTerminalStatus($status): bool
    {
        return is_string($status) && in_array($status, self::TERMINAL_STATUSES, true);
    }

    public static function isSolveErrorResponse(array $payload): bool
    {
        if (array_key_exists('error', $payload)) {
            $error = $payload['error'];

            if ($error !== null && $error !== '' && $error !== false && $error !== []) {
                return true;
            }
        }

        foreach (['error_code', 'error_message', 'error_type', 'errors'] as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $value = $payload[$key];

            if ($value !== null && $value !== '' && $value !== false && $value !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate and apply a solver result payload using the single state mapping.
     *
     * Outcomes:
     * - ignored: terminal/cancelled dispatch (no writes)
     * - rejected: divergent payload (no writes)
     * - failed: solver failure or SolveErrorResponse (no allocation writes)
     * - partial: stopped with preserved partial allocations
     * - completed: optimal/feasible with applied allocations
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function applyResult(array $payload, array $context = []): array
    {
        $schoolTermId = (int) ($context['school_term_id'] ?? 0);
        $activeJobId = isset($context['active_job_id']) ? (string) $context['active_job_id'] : null;
        $activeStatus = $context['active_status'] ?? null;
        $apply = (bool) ($context['apply'] ?? true);

        $status = $payload['status'] ?? null;
        $jobId = $payload['job_id'] ?? $activeJobId;

        $result = [
            'outcome' => 'rejected',
            'reason' => 'invalid_payload',
            'solver_status' => is_string($status) ? $status : null,
            'partial' => false,
            'message' => '',
            'auto_count' => 0,
            'manual_count' => 0,
            'unassigned_count' => 0,
            'assignments' => [],
            'unassigned_groups' => [],
            'suggestions' => [],
            'payload' => $payload,
            'school_term_id' => $schoolTermId > 0 ? $schoolTermId : null,
            'job_id' => is_string($jobId) ? $jobId : null,
        ];

        if (self::isTerminalStatus($activeStatus)) {
            $result['outcome'] = 'ignored';
            $result['reason'] = $activeStatus === 'cancelled' ? 'cancelled' : 'terminal';

            if ($activeStatus === 'cancelled') {
                $result['message'] = 'Ignored. Job was cancelled.';
            } else {
                $result['message'] = 'Ignored. Job already finished.';
            }

            return $result;
        }

        if (! is_string($jobId) || $jobId === '' || ($activeJobId !== null && $jobId !== $activeJobId)) {
            $result['reason'] = 'job_id_mismatch';
            $result['message'] = 'Ignored. Job does not match active dispatch.';

            return $result;
        }

        $looksLikeError = self::isSolveErrorResponse($payload);
        $hasValidStatus = self::isValidStatus($status);

        if (! $hasValidStatus || ($looksLikeError && in_array($status, self::SUCCESS_STATUSES, true))) {
            $result['outcome'] = 'failed';
            $result['reason'] = $looksLikeError ? 'solve_error_response' : 'invalid_status';
            $result['solver_status'] = $hasValidStatus ? $status : 'error';
            $result['message'] = 'SolveErrorResponse rejected';

            return $result;
        }

        $assignmentsInput = $payload['allocations'] ?? [];
        $unassignedInput = $payload['unassigned_groups'] ?? [];
        $suggestionsInput = $payload['suggestions'] ?? [];

        if (! is_array($assignmentsInput) || ! is_array($unassignedInput) || ! is_array($suggestionsInput)) {
            $result['reason'] = 'malformed_payload';
            $result['message'] = 'Invalid solver result payload';

            return $result;
        }

        $assignments = [];
        foreach ($assignmentsInput as $assignment) {
            if (! is_array($assignment) || ! array_key_exists('group_id', $assignment) || ! array_key_exists('room_id', $assignment)) {
                $result['reason'] = 'malformed_payload';
                $result['message'] = 'Invalid solver allocation entry';

                return $result;
            }

            if (! is_numeric($assignment['group_id']) || ! is_numeric($assignment['room_id'])) {
                $result['reason'] = 'malformed_payload';
                $result['message'] = 'Invalid solver allocation identifiers';

                return $result;
            }

            $assignments[] = [
                'group_id' => (int) $assignment['group_id'],
                'room_id' => (int) $assignment['room_id'],
            ];
        }

        $unassignedGroups = [];
        foreach ($unassignedInput as $groupId) {
            if (! is_numeric($groupId)) {
                $result['reason'] = 'malformed_payload';
                $result['message'] = 'Invalid unassigned group identifier';

                return $result;
            }

            $unassignedGroups[] = (int) $groupId;
        }
        $unassignedGroups = array_values(array_unique($unassignedGroups));

        $suggestions = [];
        foreach ($suggestionsInput as $suggestion) {
            if (! is_array($suggestion)) {
                $result['reason'] = 'malformed_payload';

                return $result;
            }

            foreach (['group_id', 'suggested_room_id'] as $key) {
                if (array_key_exists($key, $suggestion) && ! is_numeric($suggestion[$key])) {
                    $result['reason'] = 'malformed_payload';

                    return $result;
                }
            }

            $suggestions[] = $suggestion;
        }

        if ($schoolTermId <= 0) {
            $result['reason'] = 'missing_school_term';
            $result['message'] = 'Missing active school term context';

            return $result;
        }

        $groupIds = [];
        foreach ($assignments as $assignment) {
            $groupIds[] = $assignment['group_id'];
        }
        foreach ($unassignedGroups as $groupId) {
            $groupIds[] = $groupId;
        }
        foreach ($suggestions as $suggestion) {
            if (isset($suggestion['group_id'])) {
                $groupIds[] = (int) $suggestion['group_id'];
            }
        }
        $groupIds = array_values(array_unique($groupIds));

        if (! empty($groupIds)) {
            $existingGroupIds = SchoolClass::where('school_term_id', $schoolTermId)
                ->whereIn('id', $groupIds)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (! empty(array_diff($groupIds, $existingGroupIds))) {
                $result['reason'] = 'group_not_in_school_term';
                $result['message'] = 'Group identifiers do not belong to the active school term';

                return $result;
            }
        }

        $roomIds = [];
        foreach ($assignments as $assignment) {
            $roomIds[] = $assignment['room_id'];
        }
        foreach ($suggestions as $suggestion) {
            if (isset($suggestion['suggested_room_id'])) {
                $roomIds[] = (int) $suggestion['suggested_room_id'];
            }
        }
        $roomIds = array_values(array_unique($roomIds));

        if (! empty($roomIds)) {
            $existingRoomIds = Room::whereIn('id', $roomIds)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (! empty(array_diff($roomIds, $existingRoomIds))) {
                $result['reason'] = 'room_not_found';
                $result['message'] = 'Room identifiers do not exist';

                return $result;
            }
        }

        $dispatchPayload = $context['dispatch_payload'] ?? self::loadDispatchPayload($jobId, $schoolTermId);

        if (is_array($dispatchPayload) && ! empty($dispatchPayload)) {
            $dispatchGroups = $dispatchPayload['groups'] ?? [];

            if (is_array($dispatchGroups) && ! empty($dispatchGroups)) {
                $dispatchGroupIds = [];
                foreach ($dispatchGroups as $group) {
                    if (is_array($group) && isset($group['id'])) {
                        $dispatchGroupIds[] = (int) $group['id'];
                    }
                }

                if (! empty($dispatchGroupIds)) {
                    $dispatchGroupIds = array_values(array_unique($dispatchGroupIds));

                    if (! empty(array_diff($groupIds, $dispatchGroupIds))) {
                        $result['reason'] = 'group_not_in_dispatch';
                        $result['message'] = 'Group identifiers are not part of the persisted dispatch';

                        return $result;
                    }

                    $dispatchRooms = $dispatchPayload['rooms'] ?? [];

                    if (is_array($dispatchRooms) && ! empty($dispatchRooms)) {
                        $allowedRoomIds = [];
                        $hasDispatchRooms = false;

                        foreach ($dispatchRooms as $room) {
                            if (! is_array($room) || ! isset($room['id'])) {
                                continue;
                            }

                            $hasDispatchRooms = true;
                            $hasAvailabilityFlag = array_key_exists('available_for_auto', $room);

                            if (! $hasAvailabilityFlag || $room['available_for_auto'] === true) {
                                $allowedRoomIds[] = (int) $room['id'];
                            }
                        }

                        foreach ($dispatchGroups as $group) {
                            if (! is_array($group)) {
                                continue;
                            }

                            if (isset($group['preassigned_room_id']) && $group['preassigned_room_id'] !== null) {
                                $allowedRoomIds[] = (int) $group['preassigned_room_id'];
                            }
                        }

                        $allowedRoomIds = array_values(array_unique($allowedRoomIds));

                        if ($hasDispatchRooms && ! empty($roomIds) && ! empty(array_diff($roomIds, $allowedRoomIds))) {
                            $result['reason'] = 'room_not_in_dispatch';
                            $result['message'] = 'Room identifiers are not available in the persisted dispatch';

                            return $result;
                        }
                    }
                }
            }
        }

        $result['assignments'] = $assignments;
        $result['unassigned_groups'] = $unassignedGroups;
        $result['suggestions'] = $suggestions;

        if (in_array($status, self::FAILURE_STATUSES, true)) {
            $result['outcome'] = 'failed';
            $result['reason'] = $status;
            $result['message'] = 'Solver reported failure';

            return $result;
        }

        if ($status === self::PARTIAL_STATUS) {
            $result['outcome'] = 'partial';
            $result['partial'] = true;
            $result['message'] = 'Partial solver result';
        } else {
            $result['outcome'] = 'completed';
            $result['partial'] = false;
            $result['message'] = 'Solver result validated';
        }

        if ($apply) {
            $counts = DB::transaction(fn () => self::applyAssignments($assignments, $unassignedGroups));
            $result['auto_count'] = $counts['auto'];
            $result['manual_count'] = $counts['manual'];
            $result['unassigned_count'] = $counts['unassigned'];
        }

        return $result;
    }

    /**
     * Apply validated solver allocations inside the current transaction context.
     *
     * @param  array<int, array{group_id: int, room_id: int}>  $assignments
     * @param  array<int, int>  $unassignedGroups
     * @return array{auto: int, manual: int, unassigned: int}
     */
    public static function applyAssignments(array $assignments, array $unassignedGroups = []): array
    {
        $autoCount = 0;
        $manualCount = 0;

        foreach ($assignments as $assignment) {
            SchoolClass::where('id', $assignment['group_id'])
                ->update(['room_id' => $assignment['room_id']]);
            $autoCount++;
        }

        if (! empty($unassignedGroups)) {
            $alreadyAllocated = SchoolClass::whereIn('id', $unassignedGroups)
                ->whereNotNull('room_id')
                ->pluck('id')
                ->toArray();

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
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function loadDispatchPayload(string $jobId, int $schoolTermId): ?array
    {
        $solverLog = SolverLog::where('job_id', $jobId)
            ->where('school_term_id', $schoolTermId)
            ->first();

        $payload = $solverLog ? $solverLog->payload : null;

        return is_array($payload) && ! empty($payload) ? $payload : null;
    }
}
