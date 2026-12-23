<?php

namespace App\Http\Controllers;

use App\Models\SolverJobState;
use App\Services\SolverResultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AllocationProgressWebhookController extends Controller
{
    /**
     * Handle progress webhook from the Python solver.
     */
    public function __invoke(Request $request)
    {
        if (! SolverResultService::tokenIsValid($request)) {
            abort(401, 'Unauthorized');
        }

        $validated = $request->validate([
            'job_id' => 'required|string',
            'progress' => 'required|numeric|min:0|max:100',
            'message' => 'nullable|string',
        ]);

        $jobId = $validated['job_id'];
        $progress = (int) $validated['progress'];
        $message = $validated['message'] ?? '';

        $state = SolverJobState::findByJobId($jobId);

        if ($state !== null) {
            return $this->handleDurableState($state, $jobId, $progress, $message);
        }

        // Compatibility path for jobs registered before durable state existed.
        $schoolTermId = $this->findSchoolTermIdByJobId($jobId);

        if ($schoolTermId === null) {
            Log::warning('AllocationProgressWebhook: received progress for unknown job_id', [
                'job_id' => $jobId,
            ]);

            return response()->json(['message' => 'Job not found'], 404);
        }

        $comparisonReportId = Cache::get("comparison:job:{$jobId}");
        if ($comparisonReportId !== null) {
            Log::info('AllocationProgressWebhook: progress for comparison job', [
                'job_id' => $jobId,
                'comparison_report_id' => (int) $comparisonReportId,
                'progress' => $progress,
            ]);

            return response()->json(['message' => 'Progress acknowledged (comparison)'], 200);
        }

        $cacheKey = "allocation:{$schoolTermId}";
        $existing = Cache::get($cacheKey);

        if ($existing === null) {
            return response()->json(['message' => 'Job not found'], 404);
        }

        if (($existing['job_id'] ?? null) !== $jobId) {
            Log::warning('AllocationProgressWebhook: ignoring obsolete progress', [
                'job_id' => $jobId,
                'school_term_id' => $schoolTermId,
            ]);

            return response()->json(['message' => 'Ignored. Obsolete job.'], 200);
        }

        $isTerminal = SolverResultService::isTerminalStatus($existing['status'] ?? null);
        $currentProgress = $existing['progress'] ?? 0;

        if ($isTerminal || $progress < $currentProgress) {
            Log::info('AllocationProgressWebhook: ignoring stale progress', [
                'job_id' => $jobId,
                'school_term_id' => $schoolTermId,
                'received_progress' => $progress,
                'current_progress' => $currentProgress,
                'current_status' => $existing['status'] ?? 'unknown',
            ]);

            return response()->json(['message' => 'Ignored. Stale progress.'], 200);
        }

        $existing['progress'] = $progress;
        $existing['message'] = $message;
        $existing['status'] = 'solving';
        $existing['updated_at'] = now()->toIso8601String();

        Cache::put($cacheKey, $existing, now()->addHours(4));

        return response()->json(['message' => 'Progress updated'], 200);
    }

    private function handleDurableState(SolverJobState $state, string $jobId, int $progress, string $message)
    {
        $hasOtherActive = SolverJobState::query()
            ->nonTerminal()
            ->where('school_term_id', $state->school_term_id)
            ->where('id', '!=', $state->id)
            ->exists();

        if ($state->isTerminal()) {
            $label = $hasOtherActive ? 'Ignored. Obsolete job.' : 'Ignored. Stale progress.';

            Log::info('AllocationProgressWebhook: ignoring progress for terminal job', [
                'job_id' => $jobId,
                'school_term_id' => $state->school_term_id,
                'current_status' => $state->status,
            ]);

            return response()->json(['message' => $label], 200);
        }

        if ($hasOtherActive) {
            Log::warning('AllocationProgressWebhook: ignoring obsolete progress', [
                'job_id' => $jobId,
                'school_term_id' => $state->school_term_id,
            ]);

            return response()->json(['message' => 'Ignored. Obsolete job.'], 200);
        }

        if ($progress < (int) $state->progress) {
            Log::info('AllocationProgressWebhook: ignoring stale progress', [
                'job_id' => $jobId,
                'school_term_id' => $state->school_term_id,
                'received_progress' => $progress,
                'current_progress' => (int) $state->progress,
            ]);

            return response()->json(['message' => 'Ignored. Stale progress.'], 200);
        }

        DB::transaction(function () use ($state, $progress, $message) {
            SolverJobState::whereKey($state->id)
                ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                ->update([
                    'status' => $state->status === 'pending' ? 'solving' : $state->status,
                    'progress' => $progress,
                    'message' => $message,
                ]);
        });

        // Comparison jobs never touch the production allocation projection.
        if ($state->job_type === 'comparison') {
            Log::info('AllocationProgressWebhook: progress for comparison job', [
                'job_id' => $jobId,
                'school_term_id' => $state->school_term_id,
                'progress' => $progress,
            ]);

            return response()->json(['message' => 'Progress acknowledged (comparison)'], 200);
        }

        $cacheKey = "allocation:{$state->school_term_id}";
        $existing = Cache::get($cacheKey);

        if (is_array($existing)
            && ($existing['job_id'] ?? null) === $jobId
            && ! SolverResultService::isTerminalStatus($existing['status'] ?? null)) {
            $existing['progress'] = $progress;
            $existing['message'] = $message;
            $existing['status'] = 'solving';
            $existing['updated_at'] = now()->toIso8601String();
            Cache::put($cacheKey, $existing, now()->addHours(4));
        }

        Log::info('AllocationProgressWebhook: progress updated', [
            'job_id' => $jobId,
            'school_term_id' => $state->school_term_id,
            'progress' => $progress,
        ]);

        return response()->json(['message' => 'Progress updated'], 200);
    }

    /**
     * Find the school term ID associated with the given job ID via legacy cache.
     */
    private function findSchoolTermIdByJobId(string $jobId): ?int
    {
        $schoolTermId = Cache::get("allocation:job:{$jobId}");

        if ($schoolTermId !== null) {
            return (int) $schoolTermId;
        }

        $comparisonReportId = Cache::get("comparison:job:{$jobId}");
        if ($comparisonReportId !== null) {
            $report = \App\Models\ComparisonReport::find((int) $comparisonReportId);
            if ($report) {
                return $report->school_term_id;
            }
        }

        $maxId = 1000;
        for ($id = 1; $id <= $maxId; $id++) {
            $cached = Cache::get("allocation:{$id}");
            if (isset($cached['job_id']) && $cached['job_id'] === $jobId) {
                return $id;
            }
        }

        return null;
    }
}
