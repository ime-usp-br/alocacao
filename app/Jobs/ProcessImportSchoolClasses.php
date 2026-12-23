<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use romanzipp\QueueMonitor\Traits\IsMonitored;
use App\Models\SchoolTerm;
use App\Models\SchoolClass;
use App\Models\SolverJobState;
use App\Models\Instructor;
use App\Models\ClassSchedule;
use App\Models\Priority;
use App\Models\Room;
use App\Models\CourseInformation;
use App\Models\Fusion;
use App\Models\Course;
use App\Services\HistoricalEnrollmentService;
use App\Services\JobExecutionGuard;

class ProcessImportSchoolClasses implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, IsMonitored;

    public ?string $idempotencyKey = null;
    public ?int $schoolTermId = null;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(?string $idempotencyKey = null, ?int $schoolTermId = null)
    {
        $this->idempotencyKey = $idempotencyKey;
        $this->schoolTermId = $schoolTermId;
        $this->onQueue('long');
    }

    public function progressCooldown(): int
    {
        return 1; 
    }

    public $timeout = 780;

    public function idempotencyKey(): string
    {
        return (string) $this->idempotencyKey;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $schoolterm = $this->resolveSchoolTerm();

        if ($schoolterm === null) {
            Log::warning('ProcessImportSchoolClasses: no school term available');

            return;
        }

        $idempotencyKey = $this->resolveIdempotencyKey($schoolterm);

        $state = SolverJobState::findByIdempotencyKey($idempotencyKey);

        if ($state === null) {
            $state = JobExecutionGuard::reserve(
                'import',
                $schoolterm->id,
                $idempotencyKey,
                null,
                'Aguardando inicio da importacao'
            );
        }

        if ($state->isTerminal()) {
            Log::info('ProcessImportSchoolClasses: idempotent dispatch already completed', [
                'school_term_id' => $schoolterm->id,
                'state_id' => $state->id,
                'status' => $state->status,
            ]);

            return;
        }

        $this->markProcessing($state, 'Importacao de turmas iniciada');

        try {
            $this->executeImport($schoolterm, $state);
            $this->markCompleted($state);
        } catch (\Throwable $e) {
            $this->markStateError($state, 'Falha na importacao: ' . $e->getMessage());
            Log::error('ProcessImportSchoolClasses: failed', [
                'school_term_id' => $schoolterm->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        $state = $this->idempotencyKey !== null
            ? SolverJobState::findByIdempotencyKey($this->idempotencyKey)
            : null;

        if ($state === null) {
            $schoolterm = $this->resolveSchoolTerm();
            if ($schoolterm !== null) {
                $state = SolverJobState::query()
                    ->nonTerminal()
                    ->where('job_type', 'import')
                    ->where('school_term_id', $schoolterm->id)
                    ->orderByDesc('id')
                    ->first();
            }
        }

        if ($state !== null && ! $state->isTerminal()) {
            $this->markStateError($state, 'Execucao encerrada sem resposta: ' . $exception->getMessage());
        }

        Log::error('ProcessImportSchoolClasses: failed', [
            'idempotency_key' => $this->idempotencyKey,
            'error' => $exception->getMessage(),
        ]);
    }

    protected function loadSchoolClasses(SchoolTerm $schoolterm): array
    {
        return SchoolClass::getFromReplicadoBySchoolTerm($schoolterm);
    }

    private function executeImport(SchoolTerm $schoolterm, SolverJobState $state): void
    {
        $this->queueProgress(1);
        $this->recordProgress($state, 1, 'Consultando turmas no Replicado');

        $turmas = $this->loadSchoolClasses($schoolterm);

        $this->queueProgress(10);
        $t = count($turmas);
        $n = 0;

        foreach($turmas as $turma){
            if (($turma['tiptur'] == "Pós Graduação") or 
                ($turma['tiptur'] == "Graduação" and substr($turma["codtur"], -2, 2) >= "40") or
                ($turma['coddis'] == "MAT0112" and substr($turma["codtur"], -2, 2) == "34") or
                ($turma['coddis'] == "MAT0111" and substr($turma["codtur"], -2, 2) == "34") or
                ($turma['coddis'] == "MAT0121" and substr($turma["codtur"], -2, 2) == "34") or
                ($turma['tiptur'] == "Graduação" and $turma["coddis"] == "MAE0116") or
                ($turma["externa"])){
                if($turma['class_schedules']){
                    $schoolclass = SchoolClass::where(array_intersect_key($turma, array_flip(array('codtur', 'coddis'))))->first();
        
                    if(!$schoolclass){
                        $schoolclass = new SchoolClass;
                        $schoolclass->fill($turma);
                        $schoolclass->save();
                
                        foreach($turma['instructors'] as $instructor){
                            if($instructor){
                                $docente = Instructor::getFromReplicadoByCodpes($instructor["codpes"]);
                                $schoolclass->instructors()->attach(Instructor::updateOrCreate(["nompes"=>$docente["nompes"],"codpes"=>$docente["codpes"]],["codema"=>$docente["codema"]]));
                            }
                        }
            
                        foreach($turma['class_schedules'] as $classSchedule){
                            $schoolclass->classschedules()->attach(ClassSchedule::firstOrCreate($classSchedule));
                        }

                        $priorities = Priority::$priorities_by_course;

                        if(in_array($schoolclass->coddis,array_keys($priorities))){
                            foreach($priorities[$schoolclass->coddis] as $codtur=>$salas){
                                if($codtur == substr($schoolclass->codtur, -2, 2) and $schoolclass->tiptur == "Graduação"){
                                    foreach($salas as $room_name=>$priority){
                                        if($priority > 20){
                                            $room = Room::where("nome", $room_name)->first();
                                            if($room){
                                                Priority::updateOrCreate(
                                                    ["room_id"=>$room->id,"school_class_id"=>$schoolclass->id],
                                                    ["priority"=>$priority]
                                                );
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }else{
                        $schoolclass->instructors()->detach();
                        foreach($turma['instructors'] as $instructor){
                            if($instructor){
                                $docente = Instructor::getFromReplicadoByCodpes($instructor["codpes"]);
                                $schoolclass->instructors()->attach(Instructor::updateOrCreate(["nompes"=>$docente["nompes"],"codpes"=>$docente["codpes"]],["codema"=>$docente["codema"]]));
                            }
                        }

                        $schoolclass->classschedules()->detach();            
                        foreach($turma['class_schedules'] as $classSchedule){
                            $schoolclass->classschedules()->attach(ClassSchedule::firstOrCreate($classSchedule));
                        }

                        $schoolclass->school_term_id = $schoolterm->id;
                        $schoolclass->save();
                    }

                    foreach(CourseInformation::getFromReplicadoBySchoolClass($schoolclass) as $info){
                        if(in_array($info["nomcur"],Course::all()->pluck("nomcur")->toArray())){
                            $ci = CourseInformation::firstOrCreate($info);
                            if(!$ci->schoolclasses->contains($schoolclass->id)){
                                $ci->schoolclasses()->save($schoolclass);
                            }
                        }
                    }

                    $schoolclass->calcEstimadedEnrollment();
                    $schoolclass->save();

                    // Issue #35: Aplica correção heurística por média histórica para turmas de 1º semestre
                    try {
                        $historicalService = app(HistoricalEnrollmentService::class);
                        $historicalService->applyToSchoolClass($schoolclass);
                    } catch (\Exception $e) {
                        \Log::error('ProcessImportSchoolClasses: erro ao aplicar média histórica', [
                            'coddis' => $schoolclass->coddis,
                            'codtur' => $schoolclass->codtur,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    $schoolclass->searchForFusion();
                }
            }
            $n += 1;
            $progress = 10 + (int) floor($n * 70 / max(1, $t));
            $this->queueProgress($progress);
            $this->recordProgress($state, $progress, 'Importando turmas');
        }

        $toleranciaMinutos = 20;

        $schoolclasses = SchoolClass::whereBelongsTo($schoolterm)->get();
        $schoolclasses = $schoolclasses->filter(function($schoolclass){
            $porDia = $schoolclass->classschedules->groupBy("diasmnocp");
            return $porDia->contains(function($schedulesDoDia){
                return $schedulesDoDia->count() > 1;
            });
        });

        foreach($schoolclasses as $schoolclass){
            $schedulesAtuais = $schoolclass->classschedules;
            $schoolclass->classschedules()->detach();

            $porDia = $schedulesAtuais->groupBy("diasmnocp");

            foreach($porDia as $diasmnocp => $schedulesDoDia){
                $schedulesDoDia = $schedulesDoDia->sortBy("horent")->values();

                $blocos = collect();
                $blocoAtual = null;

                foreach($schedulesDoDia as $schedule){
                    if($blocoAtual === null){
                        $blocoAtual = [
                            "diasmnocp" => $schedule->diasmnocp,
                            "horent" => $schedule->horent,
                            "horsai" => $schedule->horsai,
                        ];
                        continue;
                    }

                    $fimAtual = strtotime($blocoAtual["horsai"]);
                    $inicioProximo = strtotime($schedule->horent);
                    $gapMinutos = ($inicioProximo - $fimAtual) / 60;

                    if($gapMinutos <= $toleranciaMinutos){
                        if(strtotime($schedule->horsai) > strtotime($blocoAtual["horsai"])){
                            $blocoAtual["horsai"] = $schedule->horsai;
                        }
                        if(strtotime($schedule->horent) < strtotime($blocoAtual["horent"])){
                            $blocoAtual["horent"] = $schedule->horent;
                        }
                    } else {
                        $blocos->push($blocoAtual);
                        $blocoAtual = [
                            "diasmnocp" => $schedule->diasmnocp,
                            "horent" => $schedule->horent,
                            "horsai" => $schedule->horsai,
                        ];
                    }
                }
                if($blocoAtual !== null){
                    $blocos->push($blocoAtual);
                }

                foreach($blocos as $bloco){
                    $schoolclass->classschedules()->attach(ClassSchedule::firstOrCreate($bloco));
                }
            }
        }

        $schoolclasses = SchoolClass::whereBelongsTo($schoolterm)->where("tiptur", "Graduação")->get();
        $schoolclasses = $schoolclasses->filter(function($schoolclass){
            if(count(SchoolClass::whereBelongsTo($schoolclass->schoolterm)->where("coddis",$schoolclass->coddis)->get())==1){
                return true;
            }
            return false;
        });

        foreach($schoolclasses as $schoolclass){
            $schoolclass->courseinformations()->detach();
            foreach(CourseInformation::getFromReplicadoBySchoolClassAlternative($schoolclass) as $info){
                CourseInformation::firstOrCreate($info)->schoolclasses()->save($schoolclass);
            }
        }

        $cis = [];
        foreach(SchoolClass::whereBelongsTo($schoolterm)->where("tiptur", "Graduação")->whereDoesntHave("courseinformations")->get() as $schoolclass){
            if(!SchoolClass::whereBelongsTo($schoolterm)->where("coddis",$schoolclass->coddis)->whereHas("courseinformations")->exists()){
                array_push($cis,["schoolclass"=>$schoolclass,"infos"=>CourseInformation::getFromReplicadoBySchoolClassAlternative($schoolclass)]);
            }
        }

        foreach($cis as $ci){
            foreach($ci["infos"] as $info){
                CourseInformation::firstOrCreate($info)->schoolclasses()->save($ci["schoolclass"]);
            }
        }


        $this->queueProgress(100);
        $this->recordProgress($state, 100, 'Importacao finalizada');
    }

    private function resolveSchoolTerm(): ?SchoolTerm
    {
        if ($this->schoolTermId !== null) {
            $term = SchoolTerm::find($this->schoolTermId);
            if ($term !== null) {
                return $term;
            }
        }

        if ($this->idempotencyKey !== null) {
            $state = SolverJobState::findByIdempotencyKey($this->idempotencyKey);
            if ($state !== null) {
                $term = SchoolTerm::find($state->school_term_id);
                if ($term !== null) {
                    return $term;
                }
            }
        }

        return SchoolTerm::getLatest();
    }

    private function resolveIdempotencyKey(SchoolTerm $schoolterm): string
    {
        if ($this->idempotencyKey !== null && $this->idempotencyKey !== '') {
            return $this->idempotencyKey;
        }

        $active = SolverJobState::query()
            ->nonTerminal()
            ->where('job_type', 'import')
            ->where('school_term_id', $schoolterm->id)
            ->orderByDesc('id')
            ->first();

        if ($active !== null) {
            $this->idempotencyKey = $active->idempotency_key;

            return $this->idempotencyKey;
        }

        $this->idempotencyKey = 'import-school-classes:' . $schoolterm->id . ':' . (string) Str::uuid();

        return $this->idempotencyKey;
    }

    private function markProcessing(SolverJobState $state, string $message): void
    {
        DB::transaction(function () use ($state, $message) {
            SolverJobState::whereKey($state->id)
                ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                ->update([
                    'status' => 'processing',
                    'message' => $message,
                    'started_at' => $state->started_at ?: now(),
                    'finished_at' => null,
                ]);
        });

        $state->refresh();
    }

    private function recordProgress(SolverJobState $state, int $progress, ?string $message = null): void
    {
        $progress = max(0, min(100, $progress));

        DB::transaction(function () use ($state, $progress, $message) {
            $data = [
                'status' => 'processing',
                'progress' => $progress,
            ];

            if ($message !== null) {
                $data['message'] = $message;
            }

            SolverJobState::whereKey($state->id)
                ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                ->update($data);
        });

        $state->refresh();
    }

    private function markCompleted(SolverJobState $state): void
    {
        DB::transaction(function () use ($state) {
            SolverJobState::whereKey($state->id)
                ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                ->update([
                    'status' => 'completed',
                    'progress' => 100,
                    'message' => 'Importacao concluida',
                    'finished_at' => now(),
                ]);
        });

        $state->refresh();
    }

    private function markStateError(SolverJobState $state, string $message): void
    {
        DB::transaction(function () use ($state, $message) {
            SolverJobState::whereKey($state->id)
                ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                ->update([
                    'status' => 'error',
                    'message' => $message,
                    'finished_at' => now(),
                ]);
        });

        $state->refresh();
    }
}
