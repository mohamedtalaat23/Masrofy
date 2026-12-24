<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('schedules',function(Blueprint $table){
            // Previously created schedules retain their IDs and have no submission token.
            $table->uuid('submission_key')->nullable();
            $table->unique(['user_id','submission_key']);
        });
        Schema::table('users',function(Blueprint $table){
            // Record the simulated date of an authenticated legacy demo separately
            // from the explicit marker that controls automatic account deletion.
            $table->date('legacy_demo_day')->nullable();
        });
    }

    public function down(): void {
        if(DB::table('schedules')->whereNotNull('submission_key')->exists() ||
           DB::table('users')->whereNotNull('legacy_demo_day')->exists()){
            throw new RuntimeException('Cannot roll back schedule and demo safeguards while their data exists. Restore a pre-upgrade backup instead.');
        }
        // MySQL may replace the implicit foreign-key index with the composite
        // unique index. Ensure the owner FK still has an index before dropping it.
        if(DB::connection()->getDriverName()==='mysql' && !Schema::hasIndex('schedules',['user_id'])){
            Schema::table('schedules',fn(Blueprint $table)=>$table->index('user_id'));
        }
        Schema::table('schedules',function(Blueprint $table){
            $table->dropUnique(['user_id','submission_key']);
            $table->dropColumn('submission_key');
        });
        Schema::table('users',fn(Blueprint $table)=>$table->dropColumn('legacy_demo_day'));
    }
};
