<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aldente_pdf_previews', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->foreignId('run_id')->index()->constrained('aldente_runs')->cascadeOnDelete();
            $table->text('node');
            $table->longText('contents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aldente_pdf_previews');
    }
};
