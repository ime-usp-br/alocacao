<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SolverJobState extends Model
{
    use HasFactory;

    public const JOB_TYPES = ['distribution', 'comparison', 'import', 'reservation'];

    public const TERMINAL_STATUSES = ['completed', 'partial', 'error', 'cancelled', 'timeout'];

    protected $table = 'solver_job_states';

    protected $fillable = [
        'job_id',
        'idempotency_key',
        'job_type',
        'school_term_id',
        'status',
        'progress',
        'message',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'school_term_id' => 'integer',
        'progress' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function schoolTerm()
    {
        return $this->belongsTo(SchoolTerm::class);
    }

    public function scopeNonTerminal(Builder $query): Builder
    {
        return $query->whereNotIn('status', self::TERMINAL_STATUSES);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', self::TERMINAL_STATUSES);
    }

    public static function findByJobId(string $jobId): ?self
    {
        return static::where('job_id', $jobId)->first();
    }

    public static function findByIdempotencyKey(string $idempotencyKey): ?self
    {
        return static::where('idempotency_key', $idempotencyKey)->first();
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }
}
