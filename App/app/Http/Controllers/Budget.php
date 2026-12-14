<?php
namespace App\Http\Controllers;

use App\BudgetCalculator as Calc;
use App\Models\{User,Category};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Budget {
    private const MONEY=['required','string','regex:/^\d{1,8}(\.\d{1,2})?$/D'];
    private function today(){
        return session('demoDay') ? now()->parse(session('demoDay')) : today();
    }
    private function fail(string $message){
        throw ValidationException::withMessages(['budget'=>$message]);
    }
    public function show(Request $r,string $page='dashboard'){
        $today=$this->today();
        $months=$r->user()->plans()->orderByDesc('month_start')->get();
        $month=$today->format('Y-m-01');
        if($page==='reports' && $r->filled('month')){
            $month=$r->validate(['month'=>'date_format:Y-m-01'])['month'];
        }
        $plan=$months->firstWhere('month_start',$month);
        if(!$plan && $page!=='plan'){
            if($page==='reports' && $r->filled('month')) abort(404);
            return redirect('/plan');
        }
        $categories=Category::all();
        $archive=$page==='goals' && $r->boolean('archive');
        $goalQuery=$r->user()->goals()->with(['contributions'=>fn($q)=>$q->latest('id')]);
        $goals=$archive
            ? $goalQuery->whereNotNull('archived_at')->latest('archived_at')->get()
            : $goalQuery->whereNull('archived_at')->orderBy('id')->get();
        $entries=collect();
        $entry=$summary=null;
        if($plan){
            $entries=$plan->entries()->with('category')->orderByDesc('entry_date')->orderByDesc('id')->get();
            $plan->setRelation('entries',$entries);
            $summary=Calc::summary($plan,$today->daysInMonth-$today->day+1);
            if($page==='entry' && $r->filled('id')) $entry=$entries->firstWhere('id',$r->integer('id')) ?? abort(404);
        }
        $money=[Calc::class,'egp'];
        $decimal=fn($n)=>number_format($n/100,2,'.','');
        return view($page,compact('today','months','month','plan','categories','goals','archive','entries','entry','summary','page','money','decimal'));
    }

    // All changes from the same student are serialized, even across browser tabs.
    public function write(Request $r,string $action){
        return DB::transaction(function() use ($r,$action){
            $user=User::lockForUpdate()->findOrFail($r->user()->id);
            $today=$this->today();
            $month=$today->format('Y-m-01');
            if($r->input('month')!==$month) return redirect('/')->withErrors(['month'=>'The month changed. Please review your plan.']);
            $plan=$user->plans()->where('month_start',$month)->first();
            if($action==='plan'){
                $r->validate(['opening'=>self::MONEY,'reserve'=>self::MONEY,'label'=>'nullable|string|max:40']);
                $reserve=Calc::piastres($r->reserve);
                if($reserve && !$r->label) $this->fail('Give your reserve a name.');
                $user->plans()->updateOrCreate(['month_start'=>$month],['opening_piastres'=>Calc::piastres($r->opening),
                    'reserve_piastres'=>$reserve,'reserve_label'=>$r->label]);
                return redirect('/')->with('ok','Monthly plan saved.');
            }
            abort_unless($plan,404);
            if($action==='archive' || $action==='restore'){
                $goal=$user->goals()->findOrFail($r->integer('goal'));
                if($action==='archive' && !$goal->isComplete()){
                    $this->fail('Reach the target before archiving this goal.');
                }
                // Only visibility changes. Contributions still count in every monthly report.
                $goal->archived_at=$action==='archive' ? ($goal->archived_at ?? now()) : null;
                $goal->save();
                return redirect('/goals')->with('ok',$goal->name.($action==='archive'?' moved to the archive.':' restored to your goals.'));
            }
            if($action==='delete'){
                $plan->entries()->findOrFail($r->integer('id'))->delete();
                return redirect('/transactions')->with('ok','Entry removed.');
            }
            $r->validate(['amount'=>self::MONEY]);
            $value=Calc::piastres($r->amount);
            if(!$value) $this->fail('Enter an amount greater than zero.');
            if($action==='goal'){
                $r->validate(['name'=>'required|string|max:50']);
                $user->goals()->create(['name'=>$r->name,'target_piastres'=>$value]);
                return redirect('/goals')->with('ok','Goal created.');
            }
            $r->validate(['key'=>'required|uuid']);
            $s=Calc::summary($plan,$today->daysInMonth-$today->day+1);
            if($action==='save'){
                $goal=$user->goals()->findOrFail($r->integer('goal'));
                if($goal->archived_at) $this->fail('Restore the archived goal before changing its contributions.');
                if($plan->contributions()->where('submission_key',$r->key)->exists()) return redirect('/goals');
                $change=$r->filled('id') ? $goal->contributions()->where('monthly_plan_id',$plan->id)->findOrFail($r->integer('id')) : null;
                $old=$change?->amount_piastres ?? 0;
                $limit=min($s['free'],$goal->target_piastres-$goal->contributions->sum('amount_piastres'))+$old;
                if($value>max($old,$limit)) $this->fail('You can set aside up to EGP '.Calc::egp(max($old,$limit)).' for this entry.');
                $data=['amount_piastres'=>$value,'submission_key'=>$r->key];
                if($change) $change->update($data);
                else $goal->contributions()->create($data+['monthly_plan_id'=>$plan->id,'contributed_on'=>$today->toDateString()]);
                return redirect('/goals')->with('ok','Savings and daily budget updated.');
            }
            if($plan->entries()->where('submission_key',$r->key)->exists()) return redirect('/transactions');
            $entry=$r->filled('id') ? $plan->entries()->findOrFail($r->integer('id')) : null;
            $r->validate(['category'=>'required|integer|exists:categories,id','note'=>'nullable|string|max:120',
                'date'=>['required','date_format:Y-m-d','after_or_equal:'.$month,'before_or_equal:'.$today->toDateString()]]);
            $category=Category::findOrFail($r->category);
            $use=$r->boolean('reserve');
            if($use && ($category->kind!=='expense'||!$plan->reserve_piastres)) $this->fail('Only expenses may use an existing reserve.');
            if($r->input('version')!==$s['version']) $this->fail('Your balance changed. Review the updated amounts before saving.');
            $data=['amount_piastres'=>$value,'category_id'=>$category->id,'entry_date'=>$r->date,
                   'note'=>$r->note,'uses_reserve'=>$use,'submission_key'=>$r->key];
            if($entry) $entry->update($data);
            else $plan->entries()->create($data);
            // Throwing inside the transaction rolls the write back until acknowledged.
            $after=Calc::summary($plan->fresh(),$s['days']);
            if($after['free']<0 && $after['free']<$s['free'] && !$r->boolean('ack')){
                $this->fail('This change leaves a shortfall of EGP '.Calc::egp(-$after['free']).'. Review the warning and confirm.');
            }
            return redirect('/transactions')->with('ok',$entry?'Changes saved.':'Transaction recorded.');
        });
    }
}
