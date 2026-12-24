<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aldente_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('scope', 64)->nullable();
            $table->char('owner', 64)->index();
            $table->string('actor');
            $table->uuid('workflow');
            $table->string('name');
            $table->string('status', 24)->index();
            $table->unsignedInteger('revision')->default(0);
            $table->unsignedInteger('priority')->default(0);
            $table->unsignedInteger('total');
            $table->unsignedInteger('done')->default(0);
            $table->longText('snapshot')->nullable();
            $table->longText('inspection')->nullable();
            $table->longText('results')->nullable();
            $table->longText('breakpoints');
            $table->longText('boundaries');
            $table->text('node')->nullable();
            $table->string('phase')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('deadline')->nullable();
            $table->timestamps();
        });
        Schema::create('aldente_keys', function (Blueprint $table) {
            $table->char('owner', 64);
            $table->string('actor');
            $table->uuid('workflow');
            $table->char('digest', 64)->unique();
            $table->primary(['owner', 'workflow']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aldente_keys');
        Schema::dropIfExists('aldente_runs');
    }
};
