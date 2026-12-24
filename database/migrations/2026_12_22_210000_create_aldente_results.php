<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aldente_results', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('owner', 64);
            $table->uuid('run');
            $table->string('workflow');
            $table->text('node');
            $table->text('path');
            $table->string('recovery', 16);
            $table->timestamp('created_at');
            $table->index(['owner', 'id']);
            $table->index(['owner', 'run']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aldente_results');
    }
};
