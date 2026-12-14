<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name',60); $t->string('email')->unique();
            $t->string('password'); $t->timestamps();
        });
        Schema::create('monthly_plans', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained();
            $t->date('month_start'); $t->unique(['user_id','month_start']);
            $t->unsignedBigInteger('opening_piastres'); $t->unsignedBigInteger('reserve_piastres');
            $t->string('reserve_label',40)->nullable(); $t->timestamps();
        });
        Schema::create('categories', function (Blueprint $t) {
            $t->id(); $t->string('name',40); $t->enum('kind',['income','expense']);
            $t->unique(['name','kind']);
        });
        foreach (['expense'=>['Food','Transport','Books','Entertainment','Shopping','Other'],
                  'income'=>['Allowance','Part-time work','Gift']] as $kind=>$names) {
            foreach ($names as $name) DB::table('categories')->insert(compact('name','kind'));
        }
        Schema::create('transactions', function (Blueprint $t) {
            $t->id(); $t->foreignId('monthly_plan_id')->constrained();
            $t->foreignId('category_id')->constrained(); $t->unsignedBigInteger('amount_piastres');
            $t->date('entry_date'); $t->string('note',120)->nullable();
            $t->boolean('uses_reserve')->default(false); $t->uuid('submission_key')->unique();
            $t->timestamps(); $t->index(['monthly_plan_id','entry_date']);
        });
        Schema::create('savings_goals', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained(); $t->string('name',50);
            $t->unsignedBigInteger('target_piastres'); $t->timestamps();
        });
        Schema::create('goal_contributions', function (Blueprint $t) {
            $t->id(); $t->foreignId('savings_goal_id')->constrained();
            $t->foreignId('monthly_plan_id')->constrained(); $t->unsignedBigInteger('amount_piastres');
            $t->date('contributed_on'); $t->uuid('submission_key')->unique(); $t->timestamps();
        });
    }
    public function down(): void {
        foreach (['goal_contributions','savings_goals','transactions','categories','monthly_plans','users'] as $table)
            Schema::dropIfExists($table);
    }
};
