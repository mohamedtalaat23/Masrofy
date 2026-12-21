<?php
namespace App\Http\Controllers;

use App\BudgetCalculator as Calc;
use App\ExpenseCsv;
use App\Models\{User,Category};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Budget {
    private const MONEY=['required','string','regex:/^\d{1,8}(\.\d{1,2})?$/D'];
    private function today(){
        return session('demoDay') ? now()->parse(session('demoDay')) : today();
    }
    private function fail(string $message,string $field='budget'){
        throw ValidationException::withMessages([$field=>$message]);
    }
    public function show(Request $r,string $page='dashboard'){
        $today=$this->today();
        $months=$r->user()->plans()->orderByDesc('month_start')->get();
        $month=$today->format('Y-m-01');
        if($page==='reports'){
            // Validate the original query before Laravel's trimming can turn " csv " into "csv".
            parse_str($r->server('QUERY_STRING',''),$query);
            $format=$query['format']??'';
            abort_unless(in_array($format,['','csv'],true),422);
            if(isset($query['month'])){
                abort_if(validator($query,['month'=>'required|string|date_format:Y-m-01'])->fails(),422);
                $month=$query['month'];
            }
        }
        $plan=$months->firstWhere('month_start',$month);
        if(!$plan && $page!=='plan'){
            if($page==='reports' && ($format==='csv' || $r->filled('month'))) abort(404);
            return redirect('/plan');
        }
        $money=[Calc::class,'egp'];
        $entries=collect();
        $entry=$summary=null;
        if($plan){
            $entries=$plan->entries()->with('category')->orderByDesc('entry_date')->orderByDesc('id')->get();
            if($page==='reports'){
                $expenses=$entries->where('category.kind','expense');
                if($format==='csv') return ExpenseCsv::download($plan->month_start,$expenses);
            }
            $plan->setRelation('entries',$entries);
            $summary=Calc::summary($plan,$today->daysInMonth-$today->day+1);
            if($page==='entry' && $r->filled('id')) $entry=$entries->firstWhere('id',$r->integer('id')) ?? abort(404);
        }
        if($page==='reports'){
            $previousMonth=CarbonImmutable::parse($month)->subMonthNoOverflow();
            $previous=$months->firstWhere('month_start',$previousMonth->toDateString());
            $comparison=[];
            if($previous){
                // Plan contributions include archived goals. Never compare daily guides or versions.
                $previous->load('entries.category','contributions');
                $prior=Calc::summary($previous,$previousMonth->daysInMonth);
                foreach(['income'=>'Income','expenses'=>'Expenses','saved'=>'Savings','free'=>'Available to spend'] as $key=>$label){
                    $comparison[$key]=['label'=>$label,'selected'=>$summary[$key],'previous'=>$prior[$key]]
                        + Calc::change($summary[$key],$prior[$key]);
                }
            }
            return view('reports',compact('today','months','month','plan','summary','page','money','expenses','previousMonth','comparison'));
        }
        $categories=Category::all();
        $archive=$page==='goals' && $r->boolean('archive');
        $goalQuery=$r->user()->goals()->with(['contributions'=>fn($q)=>$q->latest('id')]);
        $goals=$archive
            ? $goalQuery->whereNotNull('archived_at')->latest('archived_at')->get()
            : $goalQuery->whereNull('archived_at')->orderBy('id')->get();
        $decimal=fn($n)=>number_format($n/100,2,'.','');
        return view($page,compact('today','months','month','plan','categories','goals','archive','entries','entry','summary','page','money','decimal'));
    }

    public function write(Request $r,string $action){
        try {
            return $this->persist($r,$action);
        } catch (ValidationException $error) {
            // Scope Laravel's flashed input and errors only after the transaction rolls back.
            if($action==='entry' && $r->input('source')==='calculator'){
                $r->session()->flash('failedForm','preview');
                $error->redirectTo('/');
            } elseif($action==='save' || $action==='goal'){
                $form=$action==='goal' ? 'create' : 'goal-'.$r->integer('goal');
                if($action==='save' && $r->filled('id')) $form.='-gift-'.$r->integer('id');
                $r->session()->flash('failedForm',$form);
            }
            throw $error;
        }
    }

    // All changes from the same student are serialized, even across browser tabs.
    private function persist(Request $r,string $action){
        return DB::transaction(function() use ($r,$action){
            $user=User::lockForUpdate()->findOrFail($r->user()->id);
            $today=$this->today();
            $month=$today->format('Y-m-01');
            if($r->input('month')!==$month) return redirect('/')->withErrors(['month'=>'The month changed. Please review your plan.']);
            $plan=$user->plans()->where('month_start',$month)->first();
            if($action==='plan'){
                $r->validate(['opening'=>self::MONEY,'reserve'=>self::MONEY,'label'=>'nullable|string|max:40']);
                $reserve=Calc::piastres($r->reserve);
                if($reserve && !$r->label) $this->fail('Give your reserve a name.','label');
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
            if(!$value) $this->fail('Enter an amount greater than zero.','amount');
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
                $change=$r->filled('id') ? $goal->contributions()->where('monthly_plan_id',$plan->id)->findOrFail($r->integer('id')) : null;
                if($change){
                    if($r->input('correction_version')!==Calc::correctionVersion($change,$s['version'])){
                        $this->fail('The contribution or balance changed. Review the current amount before correcting it.','stale');
                    }
                } elseif($plan->contributions()->where('submission_key',$r->key)->exists()){
                    return redirect('/goals');
                }
                $old=$change?->amount_piastres ?? 0;
                $limit=min($s['free'],$goal->target_piastres-$goal->contributions->sum('amount_piastres'))+$old;
                if($value>max($old,$limit)) $this->fail('You can set aside up to EGP '.Calc::egp(max($old,$limit)).' for this entry.','amount');
                // Keep the original create UUID for the lifetime of the contribution.
                if($change) $change->update(['amount_piastres'=>$value]);
                else $goal->contributions()->create(['amount_piastres'=>$value,'submission_key'=>$r->key,
                    'monthly_plan_id'=>$plan->id,'contributed_on'=>$today->toDateString()]);
                return redirect('/goals')->with('ok','Savings and daily budget updated.');
            }
            if($plan->entries()->where('submission_key',$r->key)->exists()) return redirect('/transactions');
            $entry=$r->filled('id') ? $plan->entries()->findOrFail($r->integer('id')) : null;
            $r->validate(['category'=>'required|integer|exists:categories,id','note'=>'nullable|string|max:120',
                'date'=>['required','date_format:Y-m-d','after_or_equal:'.$month,'before_or_equal:'.$today->toDateString()]]);
            $category=Category::findOrFail($r->category);
            $use=$r->boolean('reserve');
            if($use && ($category->kind!=='expense'||!$plan->reserve_piastres)) $this->fail('Only expenses may use an existing reserve.','category');
            $stale=$r->input('version')!==$s['version'];
            $staleMessage='Your plan or balance changed. Review the refreshed figures before saving again.';
            $reviewed=$r->has('reviewed_shortfall');
            if($stale && !$reviewed) $this->fail($staleMessage,'stale');
            $data=['amount_piastres'=>$value,'category_id'=>$category->id,'entry_date'=>$r->date,
                   'note'=>$r->note,'uses_reserve'=>$use,'submission_key'=>$r->key];
            if($entry) $entry->update($data);
            else $plan->entries()->create($data);
            // A stale review always rolls back. Calculate its revised impact under the same lock.
            $after=Calc::summary($plan->fresh(),$s['days']);
            $total=max(0,-$after['free']);
            // Direct POSTs may acknowledge without a review field. Browser reviews must match exactly.
            if($reviewed && $r->input('reviewed_shortfall')!==(string)$total) $stale=true;
            if($total>0 && $after['free']<$s['free'] && ($stale || !$r->boolean('ack'))){
                $message='Total shortfall of EGP '.Calc::egp($total).'.';
                if($after['reserve']) $message.=' Reserve shortfall of EGP '.Calc::egp(min($after['reserve'],$total)).'.';
                if($after['cash']<0) $message.=' Cash shortfall of EGP '.Calc::egp(-$after['cash']).'.';
                if($stale) $this->fail($staleMessage.' '.$message,'stale');
                $r->session()->flash('reviewedShortfall',$total);
                $this->fail($message.' Review and confirm to save.','shortfall');
            }
            if($stale) $this->fail($staleMessage,'stale');
            return redirect('/transactions')->with('ok',$entry?'Changes saved.':'Transaction recorded.');
        });
    }
}
