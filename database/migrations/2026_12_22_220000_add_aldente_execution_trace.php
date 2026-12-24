<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aldente_runs', function (Blueprint $table) {
            $table->string('exceptions', 16)->default('never');
            $table->longText('trace')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('aldente_runs', function (Blueprint $table) {
            $table->dropColumn(['exceptions', 'trace']);
        });
    }
};
