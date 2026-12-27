<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void {
        // A plan belongs to one user and month. Receipts contain no transaction
        // details and disappear with the plan on account deletion.
        Schema::create('write_receipts',function(Blueprint $table){
            $table->foreignId('monthly_plan_id')->constrained()->cascadeOnDelete();
            $table->string('action',8);
            $table->uuid('submission_key');
            $table->primary(['monthly_plan_id','action','submission_key']);
        });
    }

    public function down(): void {
        if(DB::table('write_receipts')->exists()){
            throw new RuntimeException('Cannot roll back write receipts while they exist.');
        }
        Schema::dropIfExists('write_receipts');
    }
};
