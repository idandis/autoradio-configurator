<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_year_counters', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('sequence');
        });

        DB::table('invoice_year_counters')->insert(['year' => 2026, 'sequence' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_year_counters');
    }
};
