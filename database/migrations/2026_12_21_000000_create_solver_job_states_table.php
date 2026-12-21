<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSolverJobStatesTable extends Migration
{
    public function up()
    {
        Schema::create('solver_job_states', function (Blueprint $table) {
            $table->id();
            $table->string('job_id')->nullable()->unique();
            $table->string('idempotency_key')->unique();
            $table->string('job_type', 32);
            $table->foreignId('school_term_id')->constrained('school_terms')->cascadeOnDelete();
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('progress')->default(0);
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('solver_job_states');
    }
}
