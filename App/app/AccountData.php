<?php
namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AccountData {
    public static function export(User $user): array {
        $plans=DB::table('monthly_plans')->where('user_id',$user->id)->get()->map(function($row){
            $row->extra_reserves=$row->extra_reserves===null?null:json_decode($row->extra_reserves,true,512,JSON_THROW_ON_ERROR);
            return $row;
        });
        $planIds=$plans->pluck('id');
        $goals=DB::table('savings_goals')->where('user_id',$user->id)->get();
        $schedules=DB::table('schedules')->where('user_id',$user->id)->get()->map(function($row){
            unset($row->submission_key);
            return $row;
        });
        $entries=DB::table('transactions')->whereIn('monthly_plan_id',$planIds)->get()->map(function($row){
            unset($row->submission_key,$row->edit_version);
            return $row;
        });
        $contributions=DB::table('goal_contributions')->whereIn('monthly_plan_id',$planIds)
            ->whereIn('savings_goal_id',$goals->pluck('id'))->get()->map(function($row){
                unset($row->submission_key);
                return $row;
            });
        $limits=DB::table('category_limits')->whereIn('monthly_plan_id',$planIds)->get();
        // Bind each category once so a long transaction history cannot exhaust SQL parameters.
        $categoryIds=$entries->pluck('category_id')
            ->merge($limits->pluck('category_id'))
            ->merge($schedules->pluck('category_id'))
            ->unique();
        return [
            'format_version'=>1,'exported_at'=>now()->toIso8601String(),'currency'=>'EGP','money_unit'=>'piastre',
            'profile'=>$user->only(['id','name','email','email_verified_at','created_at','updated_at','alert_preferences']),
            'monthly_plans'=>$plans,'transactions'=>$entries,'category_limits'=>$limits,'savings_goals'=>$goals,
            'goal_contributions'=>$contributions,'recurring_schedules'=>$schedules,
            'recurring_occurrences'=>DB::table('occurrences')->whereIn('schedule_id',$schedules->pluck('id'))->get(),
            'categories'=>DB::table('categories')->where('user_id',$user->id)
                ->orWhere(fn($query)=>$query->whereNull('user_id')->whereIn('id',$categoryIds))->get(),
            'daily_guides'=>DB::table('guides')->whereIn('monthly_plan_id',$planIds)->get(),
            'notifications'=>DB::table('alerts')->where('user_id',$user->id)->get(),
        ];
    }

    // Called under the owner's database lock, including for expired demos.
    public static function delete(User $user): void {
        $id=$user->id;
        $plans=$user->plans()->pluck('id');
        DB::table('goal_contributions')->whereIn('monthly_plan_id',$plans)->delete();
        DB::table('transactions')->whereIn('monthly_plan_id',$plans)->delete();
        DB::table('savings_goals')->where('user_id',$id)->delete();
        $user->plans()->delete(); // cascades category limits, guide snapshots and write receipts
        DB::table('schedules')->where('user_id',$id)->delete();
        DB::table('categories')->where('user_id',$id)->delete();
        DB::table('password_reset_tokens')->where('email',$user->email)->delete();
        $user->delete();
    }
}
