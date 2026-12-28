<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Requests\CompatibleRoomRequest;
use App\Http\Requests\AllocateRoomRequest;
use App\Http\Requests\DistributesRoomRequest;
use App\Http\Requests\EmptyRoomRequest;
use App\Http\Requests\ReservationRoomRequest;
use Ismaelw\LaraTeX\LaraTeX;
use App\Jobs\ProcessReport;
use App\Jobs\ProcessReservation;
use romanzipp\QueueMonitor\Models\Monitor;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Session;
use App\Jobs\ProcessRoomDistribution;
use App\Jobs\ProcessLegacyRoomDistribution;
use App\Jobs\ProcessAlgorithmComparison;
use App\Models\Requisition;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\SchoolTerm;
use App\Models\AllocationState;
use App\Models\Priority;
use App\Models\SchoolClass;
use App\Models\CourseInformation;
use App\Models\Fusion;
use App\Models\SolverJobState;
use App\Models\SolverLog;
use App\Services\JobExecutionGuard;
use App\Services\ReservationApiService;
use App\Services\AllocationStateService;
use App\Services\SchoolClassAllocationWriter;
use App\Services\SolverResultService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;


class RoomController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if(!Auth::check() or !Auth::user()->canView()){
            abort(403);
        }

        $st = SchoolTerm::getLatest();

        $salas = Room::with(['schoolclasses' => function ($query) use ($st) {
            $query->whereBelongsTo($st);
        }, 'schoolclasses.classschedules'])->get();

        $turmas_nao_alocadas = SchoolClass::whereBelongsTo($st)
            ->whereDoesntHave("room")
            ->whereDoesntHave("fusion")
            ->with(['classschedules', 'fusion.schoolclasses'])
            ->get()
            ->sortBy("coddis");

        $dobradinhas_nao_alocadas = Fusion::whereHas("schoolclasses", function ($query) use ($st) {
            $query->whereBelongsTo($st)->where("externa", false);
        })->whereHas("master", function ($query) {
            $query->whereDoesntHave("room")->where("externa", false);
        })->with([
            'master.classschedules',
            'master.fusion.schoolclasses',
            'schoolclasses' => function ($q) { $q->where("externa", false); },
        ])
          ->get()
          ->filter(fn ($f) => $f->schoolclasses->isNotEmpty());

        return view('rooms.index', compact(['salas', 'st', 'turmas_nao_alocadas', 'dobradinhas_nao_alocadas']));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Room  $room
     * @return \Illuminate\Http\Response
     */
    public function show(Room $room)
    {
        if(!Auth::check() or !Auth::user()->canView()){
            abort(403);
        }

        $st = SchoolTerm::getLatest();

        $room->load(['schoolclasses' => function ($query) use ($st) {
            $query->whereBelongsTo($st)
                  ->where('externa', false)
                  ->with(['classschedules', 'fusion.schoolclasses' => function ($q) {
                      $q->where('externa', false);
                  }]);
        }]);

        $slots = [];
        foreach ($room->schoolclasses as $sc) {
            foreach ($sc->classschedules as $cs) {
                $slots[$cs->diasmnocp][$cs->horent] = ['class' => $sc, 'schedule' => $cs];
            }
        }

        $turmas_nao_alocadas = SchoolClass::whereBelongsTo($st)
            ->where("externa", false)
            ->whereDoesntHave("room")
            ->whereDoesntHave("fusion")
            ->with(['classschedules', 'instructors'])
            ->get()
            ->sortBy("coddis");

        $dobradinhas_nao_alocadas = Fusion::whereHas("schoolclasses", function ($query) use ($st) {
            $query->whereBelongsTo($st)->where("externa", false);
        })->whereHas("master", function ($query) {
            $query->whereDoesntHave("room")->where("externa", false);
        })->with([
            'master.classschedules',
            'master.fusion.schoolclasses',
            'schoolclasses' => function ($q) { $q->where("externa", false); },
            'schoolclasses.instructors',
        ])
          ->get()
          ->filter(fn ($f) => $f->schoolclasses->isNotEmpty());

        return view('rooms.show', compact(['room', 'st', 'slots', 'turmas_nao_alocadas', 'dobradinhas_nao_alocadas']));
    }

    public function showFreeTime()
    {
        if(!Auth::check() or !Auth::user()->canView()){
            abort(403);
        }

        $st = SchoolTerm::getLatest();

        $horarios = [
            "08:00"=>"09:40",
            "10:00"=>"11:40",
            "14:00"=>"15:40",
            "16:00"=>"17:40",
            "19:20"=>"21:00",
            "21:10"=>"22:50",
        ];

        $dias = ['seg', 'ter', 'qua', 'qui', 'sex'];  

        // A single eager-loaded collection of rooms (with their allocated
        // classes and schedules) reused for both the free-time grid and the
        // "Salas Compatíveis" column. This replaces the per-turma Room::all()
        // calls previously made inside the Blade, which triggered an N+1
        // explosion of ~12.700 queries via isCompatible/isInConflict.
        //
        // schoolclasses is loaded unscoped (all semesters) on purpose: that is
        // exactly what the former Room::all()->isCompatible() iterated over, so
        // the compatibility output is byte-identical. The grid, which the old
        // SQL scoped with whereBelongsTo($st), filters by the active semester
        // in PHP below.
        $salasCompativeis = Room::with([
            'schoolclasses',
            'schoolclasses.classschedules',
        ])->get();

        // Free-time grid: a room is free at (dia, horent, horsai) when none of
        // its schoolclasses of the active semester has a schedule that overlaps
        // the slot (same overlap criterion as the former NOT EXISTS query:
        // diasmnocp == dia && horsai > horent && horent < horsai).
        $rooms = [];
        foreach($dias as $dia){
            foreach($horarios as $horent => $horsai){
                $rooms[$dia][$horent][$horsai] = collect();
            }
        }

        foreach($salasCompativeis as $room){
            foreach($dias as $dia){
                foreach($horarios as $horent => $horsai){
                    $busy = false;
                    foreach($room->schoolclasses as $sc){
                        if($sc->school_term_id != $st->id){
                            continue;
                        }
                        foreach($sc->classschedules as $cs){
                            if($cs->diasmnocp === $dia && $cs->horsai > $horent && $cs->horent < $horsai){
                                $busy = true;
                                break 2;
                            }
                        }
                    }
                    if(!$busy){
                        $rooms[$dia][$horent][$horsai]->push($room);
                    }
                }
            }
        }

        // Unallocated classes moved out of the Blade, with eager loading of the
        // pivot relationships (classschedules, instructors) accessed while
        // rendering each row.
        $turmas_nao_alocadas = SchoolClass::whereBelongsTo($st)
            ->where("externa", false)
            ->whereDoesntHave("room")
            ->whereDoesntHave("fusion")
            ->with(['classschedules', 'instructors'])
            ->get()
            ->sortBy("coddis");

        // Unallocated fusions moved out of the Blade, with eager loading.
        $dobradinhas_nao_alocadas = Fusion::whereHas("schoolclasses", function ($query) use ($st){
            $query->whereBelongsTo($st)->where("externa", false);
        })->whereHas("master", function ($query){
            $query->whereDoesntHave("room")->where("externa", false);
        })->with([
            'master.classschedules',
            'master.instructors',
            'schoolclasses' => function ($q) { $q->where("externa", false); },
        ])
          ->get()
          ->filter(fn ($f) => $f->schoolclasses->isNotEmpty());

        return view('rooms.showFreeTime', compact([
            "st",
            "dias",
            "horarios",
            "rooms",
            "salasCompativeis",
            "turmas_nao_alocadas",
            "dobradinhas_nao_alocadas",
        ]));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Room  $room
     * @return \Illuminate\Http\Response
     */
    public function edit(Room $room)
    {
        //
    }

    /**CourseInformation
     */
    public function update(Request $request, Room $room)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Room  $room
     * @return \Illuminate\Http\Response
     */
    public function destroy(Room $room)
    {
        //
    }

    public function dissociate(SchoolClass $schoolclass)
    {
        if(!Auth::check() or !Auth::user()->hasRole(["Administrador", "Operador"])){
            abort(403);
        }

        $schoolclass->room()->dissociate();
        $schoolclass->save();

        return back();
    }

    public function compatible(CompatibleRoomRequest $request)
    {
        if(!Auth::check() or !Auth::user()->canView()){
            abort(403);
        }

        $validated = $request->validated();

        $st = SchoolTerm::getLatest();

        $room = Room::with(['schoolclasses' => function ($query) use ($st) {
            $query->whereBelongsTo($st);
        }, 'schoolclasses.classschedules'])->find($validated["room_id"]);

        $res = [];

        $turmas = SchoolClass::whereBelongsTo($st)->whereDoesntHave("room")->whereDoesntHave("fusion")
                    ->union(SchoolClass::whereExists(function($query){
                        $query->from("fusions")->whereColumn("fusions.master_id","school_classes.id");
                    })->whereBelongsTo($st)->whereDoesntHave("room"))->get()->sortBy("coddis");

        foreach($turmas as $turma){
            if($room->isCompatible($turma, $ignore_block=true, $ignore_estmtr=true)){
                array_push($res, $turma);
            }
        }

        return response()->json(json_encode($res));
    }

    public function allocate(AllocateRoomRequest $request, Room $room)
    {
        if(!Auth::check() or !Auth::user()->hasRole(["Administrador", "Operador"])){
            abort(403);
        }

        $validated = $request->validated();

        $schoolClass = SchoolClass::find($validated["school_class_id"]);
        $room->schoolclasses()->save($schoolClass);

        // If the class is part of a fusion, ensure the master also gets the room_id
        if ($schoolClass->fusion_id) {
            $fusion = $schoolClass->fusion;
            if ($fusion && $fusion->master_id && $fusion->master_id != $schoolClass->id) {
                $master = $fusion->master;
                $master->room_id = $room->id;
                $master->save();
            }
        }

        return back();
    }

    public function makeReport()
    {
        if(!Auth::check() or !Auth::user()->hasRole(["Administrador", "Operador"])){
            abort(403);
        }

        ProcessReport::dispatch();

        return back();
    }

    public function downloadReport()
    {
        if(!Auth::check() or !Auth::user()->hasRole(["Administrador", "Operador"])){
            abort(403);
        }

        $job = Monitor::where("name","App\Jobs\ProcessReport")->latest("started_at")->first();

        $file = json_decode($job->data)->fileName;

        $job->delete();

        return Storage::download($file);
    }

    public function distributes(DistributesRoomRequest $request)
    {
        if(!Auth::check() or !Auth::user()->hasRole(["Administrador", "Operador"])){
            abort(403);
        }

        $validated = $request->validated();
        $schoolterm = SchoolTerm::getLatest();

        // Prevent double-dispatch for the same school term using the durable
        // execution guard (production and comparison are mutually exclusive).
        $cutoff = now()->subSeconds(JobExecutionGuard::ORPHAN_TIMEOUT_SECONDS);
        $hasActiveState = SolverJobState::query()
            ->nonTerminal()
            ->where('school_term_id', $schoolterm->id)
            ->whereIn('job_type', JobExecutionGuard::MUTUALLY_EXCLUSIVE_JOB_TYPES)
            ->where(function ($query) use ($cutoff) {
                $query->where('started_at', '>=', $cutoff)
                    ->orWhere(function ($query) use ($cutoff) {
                        $query->whereNull('started_at')->where('created_at', '>=', $cutoff);
                    });
            })
            ->exists();

        if ($hasActiveState) {
            Session::put("alert-warning", "Já existe uma distribuição em andamento para este semestre.");
            return back();
        }

        if ((bool) ($validated['compare_algorithms'] ?? false)) {
            $baseStateId = $validated['base_allocation_state_id'] ?? null;

            if (! $baseStateId) {
                Session::put("alert-danger", "Selecione um estado base para a comparação.");
                return back();
            }

            $baseState = AllocationState::whereBelongsTo($schoolterm)->find($baseStateId);
            if (! $baseState) {
                Session::put("alert-danger", "O estado base selecionado não pertence ao semestre atual.");
                return back();
            }

            ProcessAlgorithmComparison::dispatch(
                $schoolterm->id,
                $baseState->id,
                $validated['rooms_id'],
                $validated['solver_config'] ?? [],
                (bool) ($validated['use_skuld_prediction'] ?? false)
            );

            Session::put("alert-info", "Comparação de algoritmos iniciada. A distribuição de produção não será alterada. Acompanhe o resultado em /comparison-reports.");
            return back();
        }

        if ((bool) ($validated['use_legacy'] ?? false)) {
            ProcessLegacyRoomDistribution::dispatch(
                $schoolterm->id,
                $validated['rooms_id']
            );

            Session::put("alert-info", "A distribuição legada de salas foi iniciada. Aguarde a conclusão no botão abaixo.");
            return back();
        }

        $solverUrl = rtrim(config('alocacao.solver.url'), '/');
        $apiToken = config('alocacao.solver.api_token');
        $verifySsl = config('alocacao.solver.verify_ssl', true);

        try {
            $healthCheck = Http::withHeaders(['Accept' => 'application/json'])
                ->timeout(5)
                ->when(! $verifySsl, fn ($r) => $r->withoutVerifying())
                ->get("{$solverUrl}/health");

            if (! $healthCheck->ok() || ($healthCheck->json('status') ?? '') !== 'ok') {
                Session::put("alert-danger", "O solver de otimização não está respondendo. Comunique o administrador do sistema. Você ainda pode usar a distribuição legada (opção 'Usar distribuicao legada (sem solver)' no formulário).");
                return back();
            }
        } catch (\Throwable $e) {
            Log::warning('RoomController@distributes: solver health check failed', [
                'solver_url' => $solverUrl,
                'error' => $e->getMessage(),
            ]);

            Session::put("alert-danger", "O solver de otimização não está respondendo. Comunique o administrador do sistema. Você ainda pode usar a distribuição legada (opção 'Usar distribuicao legada (sem solver)' no formulário).");
            return back();
        }

        ProcessRoomDistribution::dispatch(
            $schoolterm->id,
            $validated['rooms_id'],
            $validated['solver_config'] ?? [],
            (bool) ($validated['sync_enrollment'] ?? false),
            (bool) ($validated['use_skuld_prediction'] ?? false),
            (string) Str::uuid()
        );

        Session::put("alert-info", "A distribuição de salas foi iniciada. Aguarde a conclusão no botão abaixo.");
        return back();
    }

    public function distributionHealth()
    {
        if (! Auth::check() || ! Auth::user()->canView()) {
            abort(403);
        }

        return response()->json([
            'solver' => $this->checkServiceHealth(
                (string) config('alocacao.solver.url'),
                (bool) config('alocacao.solver.verify_ssl', true),
                'solver'
            ),
            'skuld' => $this->checkServiceHealth(
                (string) config('alocacao.skuld.url'),
                (bool) config('alocacao.skuld.verify_ssl', true),
                'skuld'
            ),
        ]);
    }

    private function checkServiceHealth(string $baseUrl, bool $verifySsl, string $service): array
    {
        $baseUrl = rtrim(trim($baseUrl), '/');

        if ($baseUrl === '') {
            return [
                'status' => 'not_configured',
                'http_status' => null,
            ];
        }

        try {
            $response = Http::withHeaders(['Accept' => 'application/json'])
                ->timeout(5)
                ->when(! $verifySsl, fn ($r) => $r->withoutVerifying())
                ->get("{$baseUrl}/health");
        } catch (\Throwable $e) {
            Log::warning("RoomController@distributionHealth: {$service} health check failed", [
                'base_url' => $baseUrl,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 'unreachable',
                'http_status' => null,
            ];
        }

        $healthy = $response->successful() && ($response->json('status') ?? '') === 'ok';

        return [
            'status' => $healthy ? 'ok' : 'error',
            'http_status' => $response->status(),
        ];
    }

    public function stopDistribution(Request $request)
    {
        if(!Auth::check() or !Auth::user()->hasRole(["Administrador", "Operador"])){
            abort(403);
        }

        $schoolterm = SchoolTerm::getLatest();

        if (! $schoolterm) {
            Session::put("alert-warning", "Não há semestre letivo ativo.");
            return back();
        }

        $state = SolverJobState::query()
            ->nonTerminal()
            ->where('school_term_id', $schoolterm->id)
            ->where('job_type', 'distribution')
            ->orderByDesc('id')
            ->first();

        $cached = Cache::get("allocation:{$schoolterm->id}");

        if ($state !== null) {
            $jobId = $state->job_id;
        } else {
            if (! $cached || empty($cached['job_id'])) {
                Session::put("alert-warning", "Não há distribuição em andamento para cancelar.");
                return back();
            }

            if (in_array($cached['status'] ?? null, ['completed', 'error', 'timeout', 'cancelled'], true)) {
                Session::put("alert-info", "A distribuição já foi finalizada.");
                return back();
            }

            if (($cached['mode'] ?? null) === 'legacy') {
                Session::put("alert-warning", "A distribuição legada não pode ser cancelada manualmente. Aguarde a conclusão do job na fila.");
                return back();
            }

            $jobId = $cached['job_id'];
        }

        $solverUrl = rtrim(config('alocacao.solver.url'), '/');
        $apiToken = config('alocacao.solver.api_token');

        $solverNotified = false;
        if (! empty($jobId)) {
            try {
                $http = Http::withHeaders([
                        'X-Webhook-Token' => $apiToken,
                        'Accept' => 'application/json',
                    ])
                    ->timeout(30);

                if (! config('alocacao.solver.verify_ssl', true)) {
                    $http = $http->withoutVerifying();
                }

                $response = $http->post("{$solverUrl}/api/v1/jobs/{$jobId}/stop");
                $solverNotified = $response->successful();
            } catch (\Exception $e) {
                Log::error('RoomController@stopDistribution: failed to contact solver', [
                    'job_id' => $jobId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $message = $solverNotified
            ? 'Distribuição cancelada. O solver foi notificado.'
            : 'Distribuição cancelada. Não foi possível notificar o solver (o worker pode ter sido finalizado).';

        DB::transaction(function () use ($state, $schoolterm, $jobId, $message) {
            if ($state !== null) {
                SolverJobState::whereKey($state->id)
                    ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                    ->update([
                        'status' => 'cancelled',
                        'progress' => 100,
                        'message' => $message,
                        'finished_at' => now(),
                    ]);
            }

            if (! empty($jobId)) {
                SolverLog::where('job_id', $jobId)->update([
                    'status' => 'cancelled',
                    'responded_at' => now(),
                ]);
            }
        });

        if (is_array($cached)) {
            $cached['status'] = 'cancelled';
            $cached['progress'] = 100;
            $cached['message'] = $message;
            $cached['finished_at'] = now()->toIso8601String();
            Cache::put("allocation:{$schoolterm->id}", $cached, now()->addHours(4));
        }

        Session::put("alert-info", $solverNotified
            ? "Distribuição cancelada com sucesso."
            : "Distribuição cancelada. O solver não respondeu, mas a distribuição foi finalizada localmente.");

        return back();
    }

    public function fallbackDistribution(Request $request)
    {
        if(!Auth::check() or !Auth::user()->hasRole(["Administrador", "Operador"])){
            abort(403);
        }

        $schoolterm = SchoolTerm::getLatest();

        if (! $schoolterm) {
            Session::put("alert-warning", "Não há semestre letivo ativo.");
            return back();
        }

        $state = SolverJobState::query()
            ->where('school_term_id', $schoolterm->id)
            ->where('job_type', 'distribution')
            ->orderByDesc('id')
            ->first();

        if ($state !== null) {
            if ($state->isTerminal()) {
                Session::put(
                    "alert-info",
                    $state->status === 'completed'
                        ? "A distribuição já foi concluída."
                        : "A distribuição já foi finalizada."
                );

                return back();
            }

            $jobId = $state->job_id;

            if (empty($jobId)) {
                Session::put("alert-warning", "Não há distribuição para resgatar.");
                return back();
            }

            $cached = Cache::get("allocation:{$schoolterm->id}");
            $activeStatus = $state->status;
        } else {
            $cached = Cache::get("allocation:{$schoolterm->id}");

            if (! $cached || empty($cached['job_id'])) {
                Session::put("alert-warning", "Não há distribuição para resgatar.");
                return back();
            }

            if (SolverResultService::isTerminalStatus($cached['status'] ?? null)) {
                Session::put(
                    "alert-info",
                    ($cached['status'] ?? null) === 'completed'
                        ? "A distribuição já foi concluída."
                        : "A distribuição já foi finalizada."
                );
                return back();
            }

            if (($cached['mode'] ?? null) === 'legacy') {
                Session::put("alert-warning", "O resgate manual é exclusivo do solver. Para a distribuição legada, aguarde o job na fila.");
                return back();
            }

            $jobId = $cached['job_id'];
            $activeStatus = $cached['status'] ?? null;
        }

        $solverUrl = rtrim(config('alocacao.solver.url'), '/');
        $apiToken = config('alocacao.solver.api_token');

        try {
            $http = Http::withHeaders([
                    'X-Webhook-Token' => $apiToken,
                    'Accept' => 'application/json',
                ])
                ->timeout(config('alocacao.solver.timeout', 60));

            if (! config('alocacao.solver.verify_ssl', true)) {
                $http = $http->withoutVerifying();
            }

            $response = $http->get("{$solverUrl}/api/v1/jobs/{$jobId}/result");

            if ($response->status() === 425) {
                Session::put("alert-warning", "O solver ainda está processando este job. Tente novamente em instantes.");
                return back();
            }

            if (! $response->successful()) {
                Session::put("alert-danger", "O solver não possui resultado disponível para este job.");
                return back();
            }

            $data = $response->json();

            if (! is_array($data)) {
                Session::put("alert-danger", "Resposta inválida do solver ao tentar resgatar o resultado.");
                return back();
            }

            $result = SolverResultService::applyResult($data, [
                'mode' => 'rescue',
                'school_term_id' => $schoolterm->id,
                'active_job_id' => $jobId,
                'active_status' => $activeStatus,
                'apply' => false,
            ]);

            if ($result['outcome'] === 'ignored') {
                Session::put("alert-info", $result['message']);
                return back();
            }

            if ($result['outcome'] === 'rejected') {
                Log::warning('RoomController@fallbackDistribution: rejecting divergent solver result', [
                    'job_id' => $jobId,
                    'school_term_id' => $schoolterm->id,
                    'reason' => $result['reason'],
                ]);
                Session::put("alert-danger", "O resultado do solver foi rejeitado por divergência com o job ativo.");
                return back();
            }

            if ($result['outcome'] === 'failed') {
                DB::transaction(function () use ($state, $jobId, $data) {
                    if ($state !== null) {
                        SolverJobState::whereKey($state->id)
                            ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                            ->update([
                                'status' => 'error',
                                'progress' => 100,
                                'message' => 'Erro no solver',
                                'finished_at' => now(),
                            ]);
                    }

                    SolverLog::where('job_id', $jobId)->update([
                        'response' => $data,
                        'status' => 'error',
                        'responded_at' => now(),
                    ]);
                });

                $failedCache = is_array($cached) ? $cached : ['job_id' => $jobId];
                $failedCache['job_id'] = $jobId;
                $failedCache['status'] = 'error';
                $failedCache['progress'] = 100;
                $failedCache['message'] = 'Erro no solver';
                $failedCache['finished_at'] = now()->toIso8601String();
                Cache::put("allocation:{$schoolterm->id}", $failedCache, now()->addHours(4));

                Log::error('RoomController@fallbackDistribution: solver reported failure', [
                    'job_id' => $jobId,
                    'school_term_id' => $schoolterm->id,
                    'solver_status' => $result['solver_status'],
                    'reason' => $result['reason'],
                ]);

                Session::put("alert-danger", "O solver retornou falha para este job. O resultado não foi aplicado.");
                return back();
            }

            $isPartial = $result['outcome'] === 'partial';

            $transactionResult = DB::transaction(function () use ($state, $jobId, $data, $result, $isPartial, $schoolterm) {
                $counts = SchoolClassAllocationWriter::apply(
                    $result['assignments'],
                    $result['unassigned_groups']
                );

                $message = $isPartial
                    ? 'Distribuição parcial/interrompida (via resgate): o solver parou antes de concluir.'
                    : 'Distribuição concluída (via resgate)';

                if ($state !== null) {
                    SolverJobState::whereKey($state->id)
                        ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                        ->update([
                            'status' => $isPartial ? 'partial' : 'completed',
                            'progress' => 100,
                            'message' => $message,
                            'finished_at' => now(),
                        ]);
                }

                if ($isPartial) {
                    SolverLog::where('job_id', $jobId)->update([
                        'response' => array_merge($data, ['partial' => true]),
                        'status' => 'stopped',
                        'allocations_count' => $counts['auto'],
                        'unassigned_count' => $counts['unassigned'],
                        'responded_at' => now(),
                    ]);
                } else {
                    SolverLog::where('job_id', $jobId)->update([
                        'response' => $data,
                        'status' => $result['solver_status'],
                        'allocations_count' => $counts['auto'],
                        'unassigned_count' => $counts['unassigned'],
                        'responded_at' => now(),
                    ]);
                }

                return ['counts' => $counts, 'message' => $message];
            });

            $autoCount = $transactionResult['counts']['auto'];
            $manualCount = $transactionResult['counts']['manual'];
            $unassignedCount = $transactionResult['counts']['unassigned'];

            $suggestions = $result['suggestions'];
            if (! empty($suggestions)) {
                Cache::put("allocation_suggestions:{$schoolterm->id}", $suggestions, now()->addDays(7));
            }

            if ($isPartial) {
                Cache::put("allocation:{$schoolterm->id}", [
                    'job_id' => $jobId,
                    'status' => 'partial',
                    'partial' => true,
                    'progress' => 100,
                    'message' => $transactionResult['message'],
                    'finished_at' => now()->toIso8601String(),
                    'assignments_count' => $autoCount,
                    'unassigned_count' => $unassignedCount,
                    'manual_count' => $manualCount,
                ], now()->addHours(4));

                Session::put("alert-warning", "Resultado parcial resgatado: o solver foi interrompido antes da conclusão.");
                return back();
            }

            Cache::put("allocation:{$schoolterm->id}", [
                'job_id' => $jobId,
                'status' => 'completed',
                'progress' => 100,
                'message' => $transactionResult['message'],
                'finished_at' => now()->toIso8601String(),
                'assignments_count' => $autoCount,
                'unassigned_count' => $unassignedCount,
                'manual_count' => $manualCount,
            ], now()->addHours(4));

            Session::put("alert-info", "Resultado resgatado e aplicado com sucesso.");
        } catch (\Exception $e) {
            Log::error('RoomController@fallbackDistribution: failed to contact solver', [
                'job_id' => $jobId,
                'error' => $e->getMessage(),
            ]);
            Session::put("alert-danger", "Erro de comunicação com o solver ao tentar resgatar o resultado.");
        }

        return back();
    }

    public function reservation(ReservationRoomRequest $request)
    {
        if(!Auth::check() or !Auth::user()->hasRole(["Administrador"])){
            abort(403);
        }

        $validated = $request->validated();

        // AC5: API connectivity validation with explicit error handling
        $useApiService = config('salas.use_api', false);

        if ($useApiService) {
            try {
                $reservationApiService = app(ReservationApiService::class);
                $apiHealthy = $reservationApiService->checkApiHealth();
                
                if (!$apiHealthy) {
                    // AC5 Architectural Decision: No fallback - explicit error to user
                    \Log::error('Salas API indisponível - operação de reserva bloqueada', [
                        'operation' => 'reservation',
                        'rooms_count' => count($validated["rooms_id"]),
                        'user_id' => Auth::id(),
                        'timestamp' => now()->toISOString(),
                        'action_required' => 'Verificar status da API Salas'
                    ]);

                    Session::put("alert-danger", "Sistema de reservas temporariamente indisponível. Tente novamente em alguns minutos ou entre em contato com o suporte.");
                    return back();
                }
            } catch (\Exception $e) {
                // AC5 Architectural Decision: Explicit error handling without fallback
                \Log::error('Falha crítica na conectividade com API Salas - operação de reserva bloqueada', [
                    'operation' => 'reservation',
                    'error' => $e->getMessage(),
                    'error_class' => get_class($e),
                    'rooms_count' => count($validated["rooms_id"]),
                    'user_id' => Auth::id(),
                    'timestamp' => now()->toISOString(),
                    'action_required' => 'Verificar conectividade e status da API Salas'
                ]);

                Session::put("alert-danger", "Erro na conexão com o sistema de reservas. Por favor, tente novamente em alguns minutos.");
                return back();
            }
        }

        $schoolterm = SchoolTerm::getLatest();

        if (! $schoolterm) {
            Session::put("alert-danger", "Nenhum semestre disponível para reserva.");
            return back();
        }

        $dispatchUuid = (string) Str::uuid();
        $idempotencyKey = 'reservation:' . $schoolterm->id . ':' . $dispatchUuid;

        try {
            JobExecutionGuard::reserve(
                'reservation',
                $schoolterm->id,
                $idempotencyKey,
                null,
                'Aguardando inicio das reservas'
            );
        } catch (\RuntimeException $e) {
            Log::warning('RoomController@reservation: reserva bloqueada por execucao ativa', [
                'school_term_id' => $schoolterm->id,
                'error' => $e->getMessage(),
            ]);
            Session::put("alert-warning", "Já existe uma reserva em andamento para este semestre.");
            return back();
        }

        // Only dispatch job if API is healthy (when API is enabled) or API is disabled (legacy mode)
        ProcessReservation::dispatch($validated["rooms_id"], $idempotencyKey);

        // AC5: Preserve exact feedback message - maintains existing user experience
        Session::put("alert-info", "As reservas no Urano estão sendo processadas.");
        return back();
    }

    public function empty(EmptyRoomRequest $request)
    {
        if(!Auth::check() or !Auth::user()->hasRole(["Administrador", "Operador"])){
            abort(403);
        }

        $validated = $request->validated();

        $rooms_ids = $validated["rooms_id"];

        $schoolterm = SchoolTerm::getLatest();

        AllocationStateService::capture(
            $schoolterm,
            'Pré-Esvaziamento - ' . now()->format('d/m/Y H:i:s')
        );

        $schoolclasses = SchoolClass::whereBelongsTo($schoolterm)->whereHas("room", function($query)use($rooms_ids){
            $query->whereIn("id", $rooms_ids);
        })->get();

        foreach($schoolclasses as $schoolclass){
            $schoolclass->room()->dissociate();
            $schoolclass->save();
        }

        Session::put("alert-info", "As salas foram esvaziadas com sucesso.");
        return back();
    }
}
