<?php
namespace App;

use App\Models\User;
use Carbon\CarbonImmutable as Date;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class StudentDay {
    public const DEMO_DATE='2026-12-22';
    public const DEFAULTS=[
        'balance'=>['Low available balance',20,100,'% remaining'],
        'reserve'=>['Low reserve',20,100,'% remaining'],
        'due'=>['Recurring transaction',0,30,'days before'],
        'goal'=>['Savings deadline',7,365,'days before'],
        'daily'=>['Daily spending',100,500,'% of daily guide'],
    ];
    public static function preferences(User $user): array {
        $prefs=$user->alert_preferences??[];
        foreach(self::DEFAULTS as $code=>[$label,$default]){
            $prefs[$code]??=['enabled'=>true,'value'=>$default];
        }
        return $prefs;
    }
    public static function date(User $user): Date {
        $simulated=$user->is_demo ? self::DEMO_DATE : $user->legacy_demo_day;
        return $simulated ? Date::parse($simulated) : Date::today();
    }
    public static function isSimulated(User $user): bool {
        return $user->is_demo || $user->legacy_demo_day!==null;
    }
    public function handle($request,$next){
        $user=$request->user();
        // Hosts without cron still discard expired reset records during ordinary visits.
        if(Cache::add('expired-reset-cleanup',true,3600) && \Illuminate\Support\Facades\Schema::hasTable('password_reset_tokens')){
            \Illuminate\Support\Facades\Password::broker()->getRepository()->deleteExpired();
        }
        $expired=$user?->is_demo && $user->demo_activity && Date::parse($user->demo_activity)->lte(now()->subRealHours(48));
        if($expired || (Cache::add('demo-cleanup',true,300) && \Illuminate\Support\Facades\Schema::hasColumn('users','is_demo'))) self::cleanup();
        if($user){
            // Only an existing authenticated demo session from the old version
            // can establish this legacy marker. It never enables expiry.
            if(!$user->is_demo && !$user->legacy_demo_day &&
               $request->session()->get('demoDay')===self::DEMO_DATE){
                $user->forceFill(['legacy_demo_day'=>self::DEMO_DATE])->save();
            }
            if(self::isSimulated($user)){
                $request->session()->put('demoDay',self::date($user)->toDateString());
            } else {
                $request->session()->forget('demoDay');
            }
            if($user->is_demo){
                if(!User::whereKey($user->id)->where('is_demo',true)->exists()){
                    auth()->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                    return redirect('/login');
                }
                User::whereKey($user->id)->update(['demo_activity'=>now()]);
            }
            $month=self::date($user)->format('Y-m-01');
            $budgetPage=$request->isMethod('GET')
                && $request->route()->getActionName()===Http\Controllers\Budget::class.'@show'
                && $request->query('month',$month)===$month;
            $active=self::sync($user,$budgetPage ? $request : null);
            view()->share('warnings',$active);
            view()->share('unread',DB::table('alerts')->where('user_id',$user->id)->where('seen',false)->count());
        }
        return $next($request);
    }
    public static function cleanup(): int {
        $cutoff=now()->subRealHours(48);
        $stale=fn()=>User::where('is_demo',true)->where('demo_activity','<=',$cutoff);
        $count=0;
        foreach($stale()->pluck('id') as $id){
            $count+=DB::transaction(function() use($id,$stale){
                $user=$stale()->lockForUpdate()->find($id);
                if(!$user) return 0;
                AccountData::delete($user);
                return 1;
            });
        }
        return $count;
    }
    // Each date is based on the original start, so Jan 31 → Feb 28 → Mar 31.
    public static function nextDate($schedule,Date $due): Date {
        $start=Date::parse($schedule->starts);
        $next=match($schedule->frequency){
            'daily'=>$due->addDay(),
            'weekly'=>$due->addWeek(),
            'monthly'=>$start->addMonthsNoOverflow(12*($due->year-$start->year)+$due->month-$start->month+1),
            'yearly'=>$start->addYearsNoOverflow($due->year-$start->year+1),
        };
        // Cairo can skip midnight. Do not carry a 01:00 start into later days.
        return $next->startOfDay();
    }
    public static function pending(User $user){
        return DB::table('occurrences as o')->join('schedules as s','s.id','=','o.schedule_id')
            ->join('categories as c','c.id','=','s.category_id')
            ->where('s.user_id',$user->id)->where('o.status','pending')
            ->where('o.due','<=',self::date($user)->toDateString())
            ->select(['o.id','o.due','s.amount','s.note','s.category_id','c.name','c.kind','c.user_id as owner']);
    }
    public static function snapshot(Request $request,string $month): ?array {
        $snapshot=$request->attributes->get('budget.snapshot');
        return $snapshot && $snapshot['plan']->month_start===$month ? $snapshot : null;
    }
    private static function recordAlerts(User $user,array $active): array {
        // Keep read flags and the original event text. Bound both SQL parameters
        // and insert attempts when many overdue occurrences are still pending.
        foreach(array_chunk($active,150) as $batch){
            $known=DB::table('alerts')->where('user_id',$user->id)
                ->whereIn('event_key',array_column($batch,'event_key'))->pluck('event_key')->flip();
            $missing=array_filter($batch,fn($event)=>!isset($known[$event['event_key']]));
            if($missing) DB::table('alerts')->insertOrIgnore(array_values($missing));
        }
        return $active;
    }

    // Only dates through today become pending. Future dates are reminders, sorted after those entries.
    private static function advanceSchedules(User $user,Date $today,int $leadDays): array {
        $day=$today->toDateString();
        $horizon=$today->addDays($leadDays)->toDateString();
        $upcoming=[];
        foreach(DB::table('schedules')->where('user_id',$user->id)->where('next_due','<=',$horizon)->get() as $schedule){
            $due=Date::parse($schedule->next_due);
            $batch=[];
            while($due->toDateString()<=$day){
                $batch[]=['schedule_id'=>$schedule->id,'due'=>$due->toDateString()];
                if(count($batch)===300){
                    DB::table('occurrences')->insertOrIgnore($batch);
                    $batch=[];
                }
                $due=self::nextDate($schedule,$due);
            }
            if($batch) DB::table('occurrences')->insertOrIgnore($batch);
            if($due->toDateString()!==$schedule->next_due)
                DB::table('schedules')->where('id',$schedule->id)->update(['next_due'=>$due->toDateString()]);
            while($due->toDateString()<=$horizon){
                $upcoming[]=[$due->toDateString(),$schedule->id,$schedule->amount];
                $due=self::nextDate($schedule,$due);
            }
        }
        sort($upcoming);
        return $upcoming;
    }

    public static function sync(User $user,?Request $budgetPage=null): array {
        return DB::transaction(function() use($user,$budgetPage){
            $user=User::lockForUpdate()->find($user->id);
            if(!$user) return [];
            $today=self::date($user);
            $day=$today->toDateString();
            $prefs=self::preferences($user);
            $active=[];
            $warn=function($kind,$key,$subject=null) use(&$active,$prefs,$user,$day){
                if(!$prefs[$kind]['enabled']) return;
                $event=['user_id'=>$user->id,'kind'=>$kind,'event_key'=>$kind.'-'.$key,'subject'=>$subject,'day'=>$day];
                $active[]=$event;
            };
            // Muting reminders must not pause the schedule itself.
            $upcoming=self::advanceSchedules($user,$today,$prefs['due']['enabled'] ? $prefs['due']['value'] : 0);
            if($prefs['due']['enabled']){
                $pending=self::pending($user)->addSelect('o.schedule_id')->orderBy('o.due')->orderBy('o.id')->get();
                foreach($pending as $occurrence){
                    $warn('due',$occurrence->schedule_id.'-'.$occurrence->due,
                        $occurrence->due.' · '.BudgetCalculator::egp($occurrence->amount));
                }
                foreach($upcoming as [$due,$id,$amount]){
                    $warn('due',$id.'-'.$due,$due.' · '.BudgetCalculator::egp($amount));
                }
            }
            if($prefs['goal']['enabled']){
                $deadline=$today->addDays($prefs['goal']['value'])->toDateString();
                $goals=$user->goals()->whereNull('archived_at')->where('deadline','<=',$deadline)->with('contributions')->get();
                foreach($goals as $goal){
                    if(!$goal->isComplete()) $warn('goal',$goal->id.'-'.$goal->deadline,$goal->name.' · '.$goal->deadline);
                }
            }
            $plan=$user->plans()->where('month_start',$today->format('Y-m-01'))->first();
            if(!$plan) return self::recordAlerts($user,$active);
            $days=$today->daysInMonth-$today->day+1;
            if($budgetPage){
                $plan->load(['entries'=>fn($q)=>$q->with('category')->orderByDesc('entry_date')->orderByDesc('id'),'contributions']);
                $summary=BudgetCalculator::summary($plan,$days);
            } else {
                $summary=BudgetCalculator::groupedSummary($plan,$days);
            }
            $guides=DB::table('guides')->where('monthly_plan_id',$plan->id)->where('day',$day);
            // Never relabel a reconstructed historical figure as an observed guide.
            $original=$guides->value('amount');
            if($original===null){
                $original=$summary['daily'];
                DB::table('guides')->insert(['monthly_plan_id'=>$plan->id,'day'=>$day,'amount'=>$original]);
            }
            $budget=$plan->opening_piastres+$summary['income']-array_sum(array_column($summary['slots'],'amount'));
            if(($budget>0 || $summary['free']<0) && 100*$summary['free']<=max(0,$budget)*$prefs['balance']['value'])
                $warn('balance',$plan->id,BudgetCalculator::egp($summary['free']));
            foreach($summary['slots'] as $key=>$slot){
                if($slot['amount'] && 100*$slot['left']<=$slot['amount']*$prefs['reserve']['value'])
                    $warn('reserve',$plan->id.'-'.$key,$slot['name']);
            }
            $spent=$summary['spending'][$day]??0;
            if($spent*100>$original*$prefs['daily']['value']) $warn('daily',$day,BudgetCalculator::egp($spent).' / '.BudgetCalculator::egp($original));
            if($budgetPage){
                $summary['originalGuide']=$original;
                $budgetPage->attributes->set('budget.snapshot',['plan'=>$plan,'summary'=>$summary]);
            }
            return self::recordAlerts($user,$active);
        });
    }
}
