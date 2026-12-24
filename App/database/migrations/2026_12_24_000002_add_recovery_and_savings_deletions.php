<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('password_reset_tokens',function(Blueprint $table){
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        foreach(['savings_goals','goal_contributions'] as $name){
            Schema::table($name,fn(Blueprint $table)=>$table->softDeletes());
        }
    }

    public function down(): void {
        foreach(['goal_contributions','savings_goals'] as $name){
            if(DB::table($name)->whereNotNull('deleted_at')->exists()){
                throw new RuntimeException('Cannot roll back savings deletion while deleted records exist. Restore a pre-upgrade backup instead.');
            }
        }
        if(DB::table('password_reset_tokens')->exists()){
            throw new RuntimeException('Cannot roll back password recovery while reset tokens exist. Restore a pre-upgrade backup instead.');
        }
        foreach(['goal_contributions','savings_goals'] as $name){
            Schema::table($name,fn(Blueprint $table)=>$table->dropSoftDeletes());
        }
        Schema::dropIfExists('password_reset_tokens');
    }
};
