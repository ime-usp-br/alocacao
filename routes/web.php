<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\SchoolTermController;
use App\Http\Controllers\SchoolClassController;
use App\Http\Controllers\InstructorController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\FusionController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\CourseScheduleController;
use App\Http\Controllers\ObservationController;
use App\Http\Controllers\CourseInformationController;
use App\Http\Controllers\CurriculumController;
use App\Http\Controllers\SpecialOfferController;
use App\Http\Controllers\SolverLogController;
use App\Http\Controllers\AllocationStateController;
use App\Http\Controllers\ComparisonReportController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/health', function () {
    try {
        DB::connection()->select('SELECT 1');
    } catch (\Throwable $e) {
        return response()->json(['status' => 'error', 'database' => 'unavailable'], 503);
    }

    return response()->json(['status' => 'ok', 'database' => 'ok']);
})->name('health');

Route::get('/', function () {
    if(Auth::check()){
        if(Auth::user()->hasRole(["Operador","Administrador"])){
            return view("instructions");
        }
    }
    return view('main');
})->name("home");

Route::get('/users/loginas', [UserController::class, 'loginas'])->name("users.loginas");
Route::resource('users', UserController::class);

Route::resource('schoolterms', SchoolTermController::class);

Route::post('/schoolclasses/makeExternalInBatch', [SchoolClassController::class, 'makeExternalInBatch'])->name('schoolclasses.makeExternalInBatch');
Route::post('/schoolclasses/makeInternalInBatch', [SchoolClassController::class, 'makeInternalInBatch'])->name('schoolclasses.makeInternalInBatch');
Route::post('/schoolclasses/destroyInBatch', [SchoolClassController::class, 'destroyInBatch'])->name('schoolclasses.destroyInBatch');
Route::get('/schoolclasses/externals', [SchoolClassController::class, 'externals'])->name('schoolclasses.externals');
Route::get('/schoolclasses/search', [SchoolClassController::class, 'search'])->name('schoolclasses.search');
Route::get('/schoolclasses/import', [SchoolClassController::class, 'import'])->name('schoolclasses.import');
Route::resource('schoolclasses', SchoolClassController::class);

Route::resource('instructors', InstructorController::class);

Route::get('/rooms/showFreeTime', [RoomController::class, 'showFreeTime'])->name('rooms.showFreeTime');
Route::patch('/rooms/empty', [RoomController::class, 'empty'])->name('rooms.empty');
Route::get('/rooms/reservation', [RoomController::class, 'reservation'])->name('rooms.reservation');
Route::get('/rooms/makeReport', [RoomController::class, 'makeReport'])->name('rooms.makeReport');
Route::get('/rooms/downloadReport', [RoomController::class, 'downloadReport'])->name('rooms.downloadReport');
Route::patch('/rooms/{room}/allocate', [RoomController::class, 'allocate'])->name('rooms.allocate');
Route::get('/rooms/compatible', [RoomController::class, 'compatible'])->name('rooms.compatible');
Route::patch('/rooms/distributes', [RoomController::class, 'distributes'])->name('rooms.distributes');
Route::get('/rooms/distribution/health', [RoomController::class, 'distributionHealth'])->name('rooms.distribution.health');
Route::post('/rooms/distribution/stop', [RoomController::class, 'stopDistribution'])->name('rooms.distribution.stop');
Route::post('/rooms/distribution/fallback', [RoomController::class, 'fallbackDistribution'])->name('rooms.distribution.fallback');
Route::get('/rooms/dissociate/{schoolclass}', [RoomController::class, 'dissociate'])->name('rooms.dissociate');
Route::resource('rooms', RoomController::class);

Route::get('/allocation-states', [AllocationStateController::class, 'index'])->name('allocation-states.index');
Route::post('/allocation-states', [AllocationStateController::class, 'store'])->name('allocation-states.store');
Route::post('/allocation-states/{state}/restore', [AllocationStateController::class, 'restore'])->name('allocation-states.restore');
Route::delete('/allocation-states/{state}', [AllocationStateController::class, 'destroy'])->name('allocation-states.destroy');

Route::get('/fusions/disjoint/{schoolclass}', [FusionController::class, 'disjoint'])->name('fusions.disjoint');
Route::resource('fusions', FusionController::class);

Route::get('/monitor/getImportProcess', [MonitorController::class, 'getImportProcess']);
Route::get('/monitor/getReportProcess', [MonitorController::class, 'getReportProcess']);
Route::get('/monitor/getReservationProcess', [MonitorController::class, 'getReservationProcess']);
Route::get('/monitor/getDistributionProcess', [MonitorController::class, 'getDistributionProcess']);

Route::get('/courseschedules/department', [CourseScheduleController::class, 'showByDepartment'])->name('courseschedules.showByDepartment');
Route::get('/courseschedules/pos', [CourseScheduleController::class, 'showPos'])->name('courseschedules.showPos');
Route::get('/courseschedules/all', [CourseScheduleController::class, 'showAll'])->name('courseschedules.showAll');
Route::get('/courseschedules/licnot', [CourseScheduleController::class, 'showLicNot'])->name('courseschedules.showLicNot');
Route::get('/courseschedules', [CourseScheduleController::class, 'index'])->name('courseschedules.index');
Route::get('/courseschedules/{course}', [CourseScheduleController::class, 'show'])->name('courseschedules.show');

Route::resource('observations', ObservationController::class);

Route::get("/courseinformations/{ci}/detach/{sc}", [CourseInformationController::class, "detach"])->name("courseinformations.detach");
Route::patch("/courseinformations/attach}", [CourseInformationController::class, "attach"])->name("courseinformations.attach");

Route::get("curriculum/licnot/semesters/{semester}", [CurriculumController::class, "editLicNot"])->name("curriculum.edit.licnot");
Route::get("curriculum/licnot/semesters", [CurriculumController::class, "semestersLicNot"])->name("curriculum.semesters.licnot");
Route::get("curriculum/{course}/semesters/{semester}", [CurriculumController::class, "edit"])->name("curriculum.edit");
Route::get("curriculum/{course}/semesters", [CurriculumController::class, "semesters"])->name("curriculum.semesters");
Route::get("curriculum", [CurriculumController::class, "index"])->name("curriculum.index");

Route::resource("specialoffers", SpecialOfferController::class);

Route::resource('solverlogs', SolverLogController::class)->only(['index', 'show']);

Route::resource('comparison-reports', ComparisonReportController::class)->only(['index', 'show']);