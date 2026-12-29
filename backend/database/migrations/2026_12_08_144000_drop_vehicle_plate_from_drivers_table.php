<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('drivers', 'vehicle_plate')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->dropColumn('vehicle_plate');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('drivers', 'vehicle_plate')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->string('vehicle_plate', 30)->nullable()->after('phone');
            });
        }
    }
};
