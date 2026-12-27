<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::table('savings_goals', function (Blueprint $table) {
            $table->dateTime('archived_at')->nullable();
        });
    }

    public function down(): void {
        if(DB::table('savings_goals')->whereNotNull('archived_at')->exists()){
            throw new RuntimeException('Cannot roll back goal archives while archived goals exist.');
        }
        Schema::table('savings_goals', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
