<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('users',function(Blueprint $t){
            $t->boolean('is_demo')->default(false);
            $t->timestamp('demo_activity')->nullable();
            $t->json('alert_preferences')->nullable();
            $t->index(['is_demo','demo_activity']);
        });
        // Legacy reserve fields remain the first slot. Extra slots have stable keys.
        Schema::table('monthly_plans',fn(Blueprint $t)=>$t->json('extra_reserves')->nullable());
        Schema::table('transactions',fn(Blueprint $t)=>$t->string('reserve_key',40)->nullable());
        Schema::table('savings_goals',fn(Blueprint $t)=>$t->date('deadline')->nullable());
        Schema::table('categories',function(Blueprint $t){
            $t->dropUnique(['name','kind']);
            $t->foreignId('user_id')->nullable()->constrained();
            $t->boolean('retired')->default(false);
            $t->unique(['user_id','name','kind']);
        });
        Schema::create('schedules',function(Blueprint $t){
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('category_id')->constrained();
            $t->unsignedBigInteger('amount');
            $t->string('note',120)->nullable();
            $t->string('frequency',10);
            $t->date('starts');
            $t->date('next_due')->nullable();
        });
        Schema::create('occurrences',function(Blueprint $t){
            $t->id();
            $t->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $t->date('due');
            $t->string('status',12)->default('pending');
            $t->unique(['schedule_id','due']);
        });
        Schema::create('guides',function(Blueprint $t){
            $t->foreignId('monthly_plan_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->unsignedBigInteger('amount');
            $t->primary(['monthly_plan_id','day']);
        });
        Schema::create('alerts',function(Blueprint $t){
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('event_key',100);
            $t->string('kind',20);
            $t->string('subject')->nullable();
            $t->date('day');
            $t->boolean('seen')->default(false);
            $t->unique(['user_id','event_key']);
        });
    }
    public function down(): void {
        if(DB::table('categories')->whereNotNull('user_id')->exists() ||
           DB::table('transactions')->whereNotNull('reserve_key')->exists() ||
           DB::table('monthly_plans')->whereNotNull('extra_reserves')->exists() ||
           DB::table('categories')->where('retired',true)->exists() ||
           DB::table('savings_goals')->whereNotNull('deadline')->exists() ||
           DB::table('users')->where('is_demo',true)->orWhereNotNull('demo_activity')->orWhereNotNull('alert_preferences')->exists()){
            throw new RuntimeException('Cannot roll back student tools while student tool data exists. Restore a pre-upgrade backup instead.');
        }
        foreach(['alerts','guides','occurrences','schedules'] as $table){
            if(DB::table($table)->exists()){
                throw new RuntimeException('Cannot roll back student tools while '.$table.' contains data. Restore a pre-upgrade backup instead.');
            }
        }
        foreach(['alerts','guides','occurrences','schedules'] as $table) Schema::dropIfExists($table);
        Schema::table('categories',function(Blueprint $t){
            $t->dropForeign(['user_id']);
            $t->dropUnique(['user_id','name','kind']);
            $t->dropColumn('user_id');
            $t->dropColumn('retired');
            $t->unique(['name','kind']);
        });
        Schema::table('users',function(Blueprint $t){
            $t->dropIndex(['is_demo','demo_activity']);
            $t->dropColumn(['is_demo','demo_activity','alert_preferences']);
        });
        Schema::table('monthly_plans',fn(Blueprint $t)=>$t->dropColumn('extra_reserves'));
        Schema::table('transactions',fn(Blueprint $t)=>$t->dropColumn('reserve_key'));
        Schema::table('savings_goals',fn(Blueprint $t)=>$t->dropColumn('deadline'));
    }
};
