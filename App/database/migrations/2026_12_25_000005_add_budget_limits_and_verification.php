<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void {
        Schema::table('users',function(Blueprint $table){
            $table->timestamp('email_verified_at')->nullable();
            $table->boolean('verification_required')->default(false);
        });
        Schema::create('category_limits',function(Blueprint $table){
            $table->foreignId('monthly_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained();
            $table->unsignedBigInteger('amount_piastres');
            $table->primary(['monthly_plan_id','category_id']);
        });
    }
    public function down(): void {
        if(DB::table('category_limits')->exists() || DB::table('users')->where('verification_required',true)->orWhereNotNull('email_verified_at')->exists()) {
            throw new RuntimeException('Cannot roll back category limits and email verification while their data exists.');
        }
        Schema::dropIfExists('category_limits');
        Schema::table('users',fn(Blueprint $table)=>$table->dropColumn(['email_verified_at','verification_required']));
    }
};
