<?php
namespace App;

use App\Models\{Category,MonthlyPlan,User};
use Carbon\CarbonImmutable as Date;
use Illuminate\Support\Facades\DB;

final class Planning {
    public static function limits(User $user,MonthlyPlan $plan): array {
        $limits=DB::table('category_limits')->where('monthly_plan_id',$plan->id)->pluck('amount_piastres','category_id');
        $categories=Category::where(fn($query)=>$query->whereNull('user_id')->orWhere('user_id',$user->id))
            ->where('kind','expense')->where(fn($query)=>$query->where('retired',false)->orWhereIn('id',$limits->keys()))->orderBy('name')->get();
        $totals=[];
        foreach($plan->entries as $row){
            $id=$row->category_id;
            $totals[$id]=($totals[$id]??0)+$row->amount_piastres;
        }
        return $categories->map(function($category) use($totals,$limits){
            $limit=(int)($limits[$category->id]??0);
            $spent=$totals[$category->id]??0;
            return ['id'=>$category->id,'name'=>$category->name,'customName'=>(bool)$category->user_id,
                'retired'=>$category->retired,'limit'=>$limit,'spent'=>$spent,'remaining'=>$limit-$spent];
        })->all();
    }

    public static function today(MonthlyPlan $plan,Date $today,array $summary): array {
        $day=$today->toDateString();
        $recorded=$summary['originalGuide']??DB::table('guides')->where('monthly_plan_id',$plan->id)->where('day',$day)->value('amount');
        $spent=$summary['spending'][$day]??0;
        $total=$summary['dailyExpenses'][$day]??0;
        $guide=(int)($recorded??$summary['daily']);
        return ['guide'=>$guide,'spent'=>$spent,'total'=>$total,'left'=>min(max(0,$guide-$spent),max(0,$summary['free'])),
            'over'=>max(0,$spent-$guide),'estimated'=>$recorded===null];
    }

    public static function goalPace(Date $today,string $deadline,int $remaining): array {
        // Cairo can skip midnight. Compare local dates at noon and include the deadline.
        $due=Date::parse($deadline,$today->timezone)->midDay();
        $days=(int)$today->midDay()->diffInDays($due,false)+1;
        return ['days'=>$days,
            'perDay'=>$days>0?(int)ceil($remaining/$days):null,
            'perWeek'=>$days>0?(int)ceil($remaining*min(7,$days)/$days):null];
    }

    // All pending entries are reviewable in the current month, including overdue entries.
    // Future occurrences are projected from each active schedule, without writing records.
    public static function forecast(User $user,Date $today,array $summary): array {
        $day=$today->toDateString();
        $end=$today->endOfMonth()->toDateString();
        $income=$expense=$count=0;
        $add=function(string $kind,int $amount) use(&$income,&$expense,&$count){
            if($kind==='income') $income+=$amount;
            else $expense+=$amount;
            $count++;
        };
        foreach(StudentDay::pending($user)->get() as $occurrence) $add($occurrence->kind,$occurrence->amount);
        $schedules=DB::table('schedules as s')->join('categories as c','c.id','=','s.category_id')
            ->where('s.user_id',$user->id)->whereNotNull('s.next_due')->where('s.next_due','<=',$end)
            ->select('s.*','c.kind')->get();
        foreach($schedules as $schedule){
            $due=Date::parse($schedule->next_due);
            while($due->toDateString()<=$end){
                if($due->toDateString()>$day) $add($schedule->kind,$schedule->amount);
                $due=StudentDay::nextDate($schedule,$due);
            }
        }
        return ['income'=>$income,'expense'=>$expense,'count'=>$count,'cash'=>$summary['cash']+$income-$expense,
            'free'=>$summary['free']+$income-$expense,
            'dailyCommitted'=>intdiv(max(0,$summary['free']-$expense),$summary['days'])];
    }
}
