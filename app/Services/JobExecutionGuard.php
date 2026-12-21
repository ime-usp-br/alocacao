<?php

namespace App\Services;

use App\Models\SchoolTerm;
use App\Models\SolverJobState;
use Illuminate\Support\Facades\DB;

class JobExecutionGuard
{
    public const ORPHAN_TIMEOUT_SECONDS = 1120;

    public const MUTUALLY_EXCLUSIVE_JOB_TYPES = ['distribution', 'comparison'];

    public static function reserve(
        string $jobType,
        int $schoolTermId,
        string $idempotencyKey,
        ?string $jobId = null,
        ?string $message = null
    ): SolverJobState {
        if (! in_array($jobType, SolverJobState::JOB_TYPES, true)) {
            throw new \InvalidArgumentException("Unsupported job type: {$jobType}");
        }

        if (trim($idempotencyKey) === '') {
            throw new \InvalidArgumentException('Idempotency key is required.');
        }

        return DB::transaction(function () use ($jobType, $schoolTermId, $idempotencyKey, $jobId, $message) {
            SchoolTerm::whereKey($schoolTermId)->lockForUpdate()->firstOrFail();

            self::reconcileOrphanStates($schoolTermId);

            $existing = SolverJobState::findByIdempotencyKey($idempotencyKey);

            if ($existing !== null) {
                return $existing;
            }

            $activeQuery = SolverJobState::query()
                ->nonTerminal()
                ->where('school_term_id', $schoolTermId);

            if (in_array($jobType, self::MUTUALLY_EXCLUSIVE_JOB_TYPES, true)) {
                $activeQuery->whereIn('job_type', self::MUTUALLY_EXCLUSIVE_JOB_TYPES);
            } else {
                $activeQuery->where('job_type', $jobType);
            }

            if ($activeQuery->exists()) {
                throw new \RuntimeException('Another job execution is already active for this school term.');
            }

            return SolverJobState::create([
                'job_id' => $jobId,
                'idempotency_key' => $idempotencyKey,
                'job_type' => $jobType,
                'school_term_id' => $schoolTermId,
                'status' => 'pending',
                'progress' => 0,
                'message' => $message,
                'started_at' => now(),
                'finished_at' => null,
            ]);
        });
    }

    private static function reconcileOrphanStates(int $schoolTermId): void
    {
        $cutoff = now()->subSeconds(self::ORPHAN_TIMEOUT_SECONDS);

        $orphans = SolverJobState::query()
            ->nonTerminal()
            ->where('school_term_id', $schoolTermId)
            ->where(function ($query) use ($cutoff) {
                $query->where('started_at', '<', $cutoff)
                    ->orWhere(function ($query) use ($cutoff) {
                        $query->whereNull('started_at')
                            ->where('created_at', '<', $cutoff);
                    });
            })
            ->get();

        foreach ($orphans as $orphan) {
            $orphan->update([
                'status' => 'timeout',
                'finished_at' => now(),
            ]);
        }
    }
}
