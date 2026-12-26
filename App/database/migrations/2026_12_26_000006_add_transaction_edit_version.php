<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void {
        Schema::table('transactions',fn(Blueprint $table)=>$table->uuid('edit_version')->nullable());
    }

    public function down(): void {
        if(DB::table('transactions')->whereNotNull('edit_version')->exists()){
            throw new RuntimeException('Cannot roll back transaction edit versions after edits have been saved.');
        }
        Schema::table('transactions',fn(Blueprint $table)=>$table->dropColumn('edit_version'));
    }
};
