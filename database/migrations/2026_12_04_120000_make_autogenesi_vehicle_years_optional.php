<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('autogenesi_products', function (Blueprint $table) {
            $table->unsignedSmallInteger('year_from')->nullable()->change();
            $table->unsignedSmallInteger('year_to')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('autogenesi_products')->whereNull('year_from')->orWhereNull('year_to')->exists()) {
            throw new RuntimeException('Esistono bozze senza anni veicolo.');
        }

        Schema::table('autogenesi_products', function (Blueprint $table) {
            $table->unsignedSmallInteger('year_from')->nullable(false)->change();
            $table->unsignedSmallInteger('year_to')->nullable(false)->change();
        });
    }
};
