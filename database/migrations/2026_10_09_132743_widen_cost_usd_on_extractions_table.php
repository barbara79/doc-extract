<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{

    public function up(): void
    {
        Schema::table('extractions', function (Blueprint $table) {
            $table->decimal('cost_usd', 10, 6)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('extractions', function (Blueprint $table) {
            $table->decimal('cost_usd', 8, 4)->nullable()->change();
        });
    }
};
