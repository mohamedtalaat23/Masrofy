<?php
namespace App\Http\Controllers;

use App\{Analytics,Planning,StudentDay};
use App\BudgetCalculator as Calc;
use App\ExpenseCsv;
use App\Models\{User,Category};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Budget {
    public const MAX_EXTRA_RESERVES=40;
    private const MONEY=['required','string','regex:/^\d{1,8}(\.\d{1,2})?$/D'];
    private function fail(string $message,string $field='budget'){
        throw ValidationException::withMessages([$field=>$message]);
    }
    private function rollover(User $user,string $month): ?array {
        $last=CarbonImmutable::parse($month)->subMonthNoOverflow();
        $prior=$user->plans()->where('month_start',$last->toDateString())->with('entries.category','contributions')->first();
        if(!$prior) return null;
        $summary=Calc::summary($prior,1);
        return ['month'=>$last->format('F Y'),'cash'=>$summary['cash'],'version'=>$summary['version'],
            'slots'=>$summary['slots'],'eligible'=>$summary['cash']>=0 && $summary['cash']<=9999999999];
    }
    private function deadline(Request $r): ?string {
        $r->validate(['deadline'=>'nullable|date_format:Y-m-d|after:1900-01-01']);
        return $r->input('deadline');
    }

    private function extraReserves(Request $r,$plan,int $primary): array {
        $names=$primary?[mb_strtolower($r->label)]:[];
        $extra=[];
        $r->validate(['slots'=>'sometimes|array|max:'.self::MAX_EXTRA_RESERVES]);
        foreach($r->input('slots',[]) as $key=>$row){
            if(!is_array($row) || !preg_match('/^r[a-z0-9-]{1,38}$/D',$key) ||
                array_diff(array_keys($row),['name','amount']) ||
                (isset($row['name']) && !is_string($row['name'])) ||
                (isset($row['amount']) && !is_string($row['amount']))){
                $this->fail('Each reserve needs a name and a positive amount.');
            }
            if(empty($row['name']) && empty($row['amount'])) continue;
            if(validator($row,['name'=>'required|string|max:40','amount'=>self::MONEY])->fails() ||
                !($amount=Calc::piastres($row['amount']))) $this->fail('Each reserve needs a name and a positive amount.');
            $name=mb_strtolower($row['name']);
            if(in_array($name,$names,true)) $this->fail('Give each reserve a different name.');
            $names[]=$name;
            $extra[$key]=['name'=>$row['name'],'amount'=>$amount];
        }
        foreach($plan?->entries??[] as $entry){
            if($entry->uses_reserve && !($entry->reserve_key ? isset($extra[$entry->reserve_key]) : $primary))
                $this->fail('Reassign linked expenses before removing a reserve.');
        }
        return $extra;
    }
    private function shortfallMessage(array $after): string {
        $total=-$after['free'];
        $message='Total shortfall of EGP '.Calc::egp($total).'.';
        if($after['reserve']) $message.=' Reserve shortfall of EGP '.Calc::egp(min($after['reserve'],$total)).'.';
        if($after['cash']<0) $message.=' Cash shortfall of EGP '.Calc::egp(-$after['cash']).'.';
        return $message;
    }

    // A review is valid only for this proposal and its exact impact.
    private function reviewToken(Request $r,string $action,?array $before,array $after,array $proposal): string {
        return hash_hmac('sha256',serialize([$r->user()->id,$r->input('month'),$action,
            $before['version']??null,$proposal,$after['cash'],$after['reserve']]),config('app.key'));
    }
    private function reviewChange(Request $r,string $action,?array $before,array $after,array $proposal){
        if($after['free']>=min(0,$before['free']??0)) return;
        $review=$this->reviewToken($r,$action,$before,$after,$proposal);
        if($r->boolean('ack') && $r->input('review')===$review) return;
        $r->session()->flash('changeReview',$review);
        $deleting=$action==='delete';
        $this->fail(($deleting?'Deleting this transaction':'Saving this plan').' would leave you short. '.
            $this->shortfallMessage($after).' Review and confirm to continue.',
            $deleting?'delete_shortfall':'shortfall');
    }
    public function show(Request $r,string $page='dashboard'){
        $today=StudentDay::date($r->user());
        $months=$r->user()->plans()->orderByDesc('month_start')->get();
        $month=$today->format('Y-m-01');
        if(in_array($page,['reports','transactions'])){
            // Validate the original query before Laravel's trimming can turn " csv " into "csv".
            parse_str($r->server('QUERY_STRING',''),$query);
            $format=$query['format']??'';
            abort_unless(in_array($format,$page==='reports'?['','csv']:[''],true),422);
            if(isset($query['month'])){
                abort_if(validator($query,['month'=>'required|string|date_format:Y-m-01'])->fails(),422);
                $month=$query['month'];
            }
        }
        $plan=$months->firstWhere('month_start',$month);
        if(in_array($page,['transactions','reports'],true) && !$plan && !$r->has('month')
            && $format==='' && $months->isNotEmpty()){
            $plan=$months->first();
            $month=$plan->month_start;
        }
        if(!$plan && $page!=='plan'){
            if(in_array($page,['reports','transactions']) && ($format==='csv' || $r->filled('month'))) abort(404);
            return redirect('/plan');
        }
        $money=[Calc::class,'egp'];
        $entries=collect();
        $entry=$summary=null;
        if($plan){
            $snapshot=StudentDay::snapshot($r,$month);
            if($snapshot){
                $plan=$snapshot['plan'];
                $entries=$plan->entries;
            } else {
                $entries=$plan->entries()->with('category')->orderByDesc('entry_date')->orderByDesc('id')->get();
            }
            if($page==='reports'){
                $expenses=$entries->where('category.kind','expense');
                if($format==='csv') return ExpenseCsv::download($plan->month_start,$expenses);
            }
            $plan->setRelation('entries',$entries);
            $summary=$snapshot['summary']??Calc::summary($plan,$today->daysInMonth-$today->day+1);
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
            $analytics=Analytics::report($r->user(),$plan,$today,$summary);
            return view('reports',compact('analytics','today','months','month','plan','summary','page','money','expenses','previousMonth','comparison'));
        }
        $decimal=fn($n)=>number_format($n/100,2,'.','');
        if($page==='limits'){
            $limits=Planning::limits($r->user(),$plan);
            return view('limits',compact('today','month','plan','summary','page','limits'));
        }
        if($page==='plan'){
            $carry=$plan ? null : $this->rollover($r->user(),$month);
            return view('plan',compact('today','month','plan','summary','page','money','decimal','carry'));
        }
        if($page==='manage-goal'){
            $goal=$r->user()->goals()->whereNull('archived_at')->with('contributions')->findOrFail($r->integer('goal'));
            $current=$goal->contributions->where('monthly_plan_id',$plan->id);
            $gift=$r->filled('gift') ? ($current->firstWhere('id',$r->integer('gift')) ?? abort(404)) : null;
            return view('manage-goal',compact('today','month','plan','summary','page','money','decimal','goal','current','gift'));
        }
        $categories=Category::available($r->user()->id)->get();
        $occurrence=null;
        if($page==='transactions'){
            $categories=$categories->merge($entries->pluck('category')->filter(fn($category)=>$category->retired));
        }
        if($entry && !$categories->contains('id',$entry->category_id)) $categories->push($entry->category);
        if($page==='entry' && !$entry && $r->filled('occurrence')){
            $occurrence=StudentDay::pending($r->user())->where('o.id',$r->integer('occurrence'))->first()??abort(404);
        }
        $archive=$page==='goals' && $r->boolean('archive');
        $goals=collect();
        if($page==='goals' || $page==='dashboard'){
            $goalQuery=$r->user()->goals()->with(['contributions'=>fn($q)=>$q->latest('id')]);
            if($page==='dashboard') $goalQuery->limit(3);
            $goals=$archive
                ? $goalQuery->whereNotNull('archived_at')->latest('archived_at')->get()
                : $goalQuery->whereNull('archived_at')->orderBy('id')->get();
        }
        $extra=[];
        if($page==='dashboard'){
            $extra=['limits'=>Planning::limits($r->user(),$plan),'todaySpending'=>Planning::today($plan,$today,$summary),
                'forecast'=>Planning::forecast($r->user(),$today,$summary)];
        }
        return view($page,compact('occurrence','today','months','month','plan','categories','goals','archive','entries','entry','summary','page','money','decimal')+$extra);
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
            $today=StudentDay::date($user);
            $month=$today->format('Y-m-01');
            if($r->input('month')!==$month) return redirect('/')->withErrors(['month'=>'The month changed. Please review your plan.']);
            $plan=$user->plans()->where('month_start',$month)->first();
            $days=$today->daysInMonth-$today->day+1;
            if(!$plan && $action!=='plan') abort(404);
            $entry=null;
            if($action==='delete' || ($action==='entry' && $r->filled('id'))){
                $entry=$plan->entries()->findOrFail($r->integer('id'));
                if($r->input('entry_version')!==$entry->editVersion()){
                    return redirect('/entry?id='.$entry->id)->withErrors(['stale'=>
                        'This transaction changed in another tab. Review the latest details below. Your changes were not applied.']);
                }
            }
            if($action==='plan' || $action==='delete'){
                $plan?->load('entries.category','contributions');
                $before=$plan ? Calc::summary($plan,$days) : null;
                if($r->input('version')!==($before['version']??'new')){
                    return redirect($action==='plan'?'/plan':'/entry?id='.$entry->id)
                        ->withErrors(['stale'=>'Your plan or balance changed. Review the refreshed figures before trying again.']);
                }
            }
            if($action==='plan'){
                if(!$plan){
                    $carry=$this->rollover($user,$month);
                    if($carry && $carry['eligible']){
                        $r->validate(['rollover'=>'required|in:carry,manual']);
                        if($r->input('rollover')==='carry'){
                            if($r->input('prior_version')!==$carry['version']){
                                return redirect('/plan')->withErrors(['stale'=>'Last month changed. Review the new closing balance.']);
                            }
                            $r->merge(['opening'=>number_format($carry['cash']/100,2,'.','')]);
                        }
                    } elseif($r->input('rollover')==='carry'){
                        return redirect('/plan')->withErrors(['stale'=>'Rollover is unavailable. Enter your starting cash.']);
                    }
                }
                $r->validate(['opening'=>self::MONEY,'reserve'=>self::MONEY,'label'=>'nullable|string|max:40']);
                $reserve=Calc::piastres($r->reserve);
                if($reserve && !$r->label) $this->fail('Give your reserve a name.','label');
                $extras=$this->extraReserves($r,$plan,$reserve);
                $values=['extra_reserves'=>$extras?:null,'opening_piastres'=>Calc::piastres($r->opening),
                    'reserve_piastres'=>$reserve,'reserve_label'=>$r->label];
                $plan??=$user->plans()->make(['month_start'=>$month]);
                $plan->fill($values);
                $this->reviewChange($r,$action,$before,Calc::summary($plan,$days),$values);
                $plan->save();
                return redirect('/')->with('ok','Monthly plan saved.');
            }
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
                $plan->setRelation('entries',$plan->entries->except($entry->id));
                $this->reviewChange($r,$action,$before,Calc::summary($plan,$days),[$entry->id,$entry->editVersion()]);
                // Live rows already retain the creation key, including legacy rows.
                // Keep just that key when deleting, in the same locked transaction.
                DB::table('write_receipts')->insert(['monthly_plan_id'=>$plan->id,'action'=>'entry',
                    'submission_key'=>strtolower($entry->submission_key)]);
                $entry->delete();
                return redirect('/transactions')->with('ok','Entry removed.');
            }
            if(in_array($action,['edit-goal','delete-goal','remove-contribution'],true)){
                $goal=$user->goals()->whereNull('archived_at')->with('contributions')->findOrFail($r->integer('goal'));
                if($r->input('goal_version')!==$goal->version()){
                    return redirect('/manage-goal?goal='.$goal->id)->withErrors(['stale'=>'The goal or savings changed. Review the latest details.']);
                }
                if($action==='edit-goal'){
                    $r->validate(['name'=>'required|string|max:50','amount'=>self::MONEY]);
                    $target=Calc::piastres($r->amount);
                    $saved=$goal->contributions->sum('amount_piastres');
                    if(!$target || $target<$saved) $this->fail('Enter a positive target of at least EGP '.Calc::egp(max(1,$saved)).'.','amount');
                    $goal->update(['name'=>$r->name,'target_piastres'=>$target,'deadline'=>$this->deadline($r)]);
                    return redirect('/goals')->with('ok','Goal updated.');
                }
                $current=$goal->contributions()->where('monthly_plan_id',$plan->id);
                $gift=$action==='remove-contribution' ? $current->findOrFail($r->integer('id')) : null;
                $plan->load('entries.category','contributions');
                if($r->input('version')!==Calc::summary($plan,$days)['version']){
                    $path='/manage-goal?goal='.$goal->id.($gift?'&gift='.$gift->id:'');
                    return redirect($path)->withErrors(['stale'=>'Your balance changed. Review the new amount before deleting.']);
                }
                $r->validate(['confirm'=>'accepted']);
                if($gift){
                    $gift->delete();
                    return redirect('/goals')->with('ok','Contribution removed. EGP '.Calc::egp($gift->amount_piastres).' returned to this month’s budget.');
                }
                // Closed plans still count their contributions, even after the goal is removed.
                $current->delete();
                $goal->delete();
                return redirect('/goals')->with('ok','Goal deleted. Earlier monthly reports are unchanged.');
            }
            $r->validate(['amount'=>self::MONEY,'key'=>'required|uuid']);
            $value=Calc::piastres($r->amount);
            if(!$value) $this->fail('Enter an amount greater than zero.','amount');
            $key=strtolower($r->key);
            $receipt=['monthly_plan_id'=>$plan->id,'action'=>$action,'submission_key'=>$key];
            if($action==='goal'){
                if(DB::table('write_receipts')->where($receipt)->exists()) return redirect('/goals');
                $r->validate(['name'=>'required|string|max:50']);
                $user->goals()->create(['name'=>$r->name,'target_piastres'=>$value,'deadline'=>$this->deadline($r)]);
                DB::table('write_receipts')->insert($receipt);
                return redirect('/goals')->with('ok','Goal created.');
            }
            if($action==='entry' && !$entry && ($plan->entries()->where('submission_key',$key)->exists()
                || DB::table('write_receipts')->where($receipt)->exists())){
                return redirect('/transactions');
            }
            $plan->load('entries.category','contributions');
            $s=Calc::summary($plan,$days);
            if($action==='save'){
                $goal=$user->goals()->findOrFail($r->integer('goal'));
                if($goal->archived_at) $this->fail('Restore the archived goal before changing its contributions.');
                $change=$r->filled('id') ? $goal->contributions()->where('monthly_plan_id',$plan->id)->findOrFail($r->integer('id')) : null;
                if($change){
                    if($r->input('correction_version')!==Calc::correctionVersion($change,$s['version'])){
                        $this->fail('The contribution or balance changed. Review the current amount before correcting it.','stale');
                    }
                } elseif($plan->contributions()->withTrashed()->where('submission_key',$key)->exists()){
                    return redirect('/goals');
                } elseif($r->input('version')!==$s['version'] || $r->input('goal_version')!==$goal->version()){
                    $this->fail('The goal or savings changed. Review the latest details.','stale');
                }
                $old=$change?->amount_piastres ?? 0;
                $limit=min($s['free'],$goal->target_piastres-$goal->contributions->sum('amount_piastres'))+$old;
                if($value>max($old,$limit)) $this->fail('You can set aside up to EGP '.Calc::egp(max($old,$limit)).' for this entry.','amount');
                // Keep the original create UUID for the lifetime of the contribution.
                if($change) $change->update(['amount_piastres'=>$value]);
                else $goal->contributions()->create(['amount_piastres'=>$value,'submission_key'=>$key,
                    'monthly_plan_id'=>$plan->id,'contributed_on'=>$today->toDateString()]);
                return redirect('/goals')->with('ok','Savings and daily budget updated.');
            }
            $r->validate(['category'=>'required|integer|exists:categories,id','note'=>'nullable|string|max:120',
                'date'=>['required','date_format:Y-m-d','after_or_equal:'.$month,'before_or_equal:'.$today->toDateString()]]);
            $category=Category::available($user->id)->find($r->integer('category'));
            if(!$category && $entry && $entry->category_id===$r->integer('category')) $category=$entry->category;
            if(!$category) $this->fail('Select an active category.','category');
            $occurrence=null;
            if($r->filled('occurrence')){
                abort_if($entry,422);
                $occurrence=StudentDay::pending($user)->where('o.id',$r->integer('occurrence'))->first();
                if(!$occurrence) return redirect('/recurring')->withErrors(['stale'=>'This entry is no longer pending.']);
                if($r->integer('scheduled_category')!==$occurrence->category_id)
                    return redirect('/entry?occurrence='.$occurrence->id)->withErrors(['stale'=>'The category changed. Review the entry.']);
            }
            $use=$r->boolean('reserve');
            $slot=$r->input('reserve_key')??'main';
            if($use && ($category->kind!=='expense'||!is_string($slot)||empty($s['slots'][$slot]['amount']))) $this->fail('Only expenses may use an existing reserve.','category');
            $stale=$r->input('version')!==$s['version'];
            $staleMessage='Your plan or balance changed. Review the refreshed figures before saving again.';
            $reviewed=$r->has('reviewed_shortfall');
            if($stale && !$reviewed) $this->fail($staleMessage,'stale');
            $data=['amount_piastres'=>$value,'category_id'=>$category->id,'entry_date'=>$r->date,
                   'note'=>$r->note,'uses_reserve'=>$use,'reserve_key'=>$use && $slot!=='main'?$slot:null];
            if($entry){
                $entry->edit_version=(string)Str::uuid();
                $entry->update($data);
            } else {
                $plan->entries()->create($data+['submission_key'=>$key]);
            }
            // A stale review always rolls back. Calculate its revised impact under the same lock.
            $after=Calc::summary($plan->fresh(['entries.category','contributions']),$s['days']);
            $total=max(0,-$after['free']);
            // An unconfirmed write rolls back. Bind the review to the fresh key
            // that the recovery form will actually submit, including on edits.
            $reviewKey=$reviewed ? $key : (string)Str::uuid();
            $review=$this->reviewToken($r,'entry',$s,$after,[
                $reviewKey,$entry?->id,$r->input('entry_version'),$occurrence?->id,$data
            ]);
            if($reviewed && ($r->input('reviewed_shortfall')!==(string)$total || $r->input('review')!==$review)) $stale=true;
            if($total>0 && $after['free']<$s['free'] && ($stale || !$reviewed || !$r->boolean('ack'))){
                $message=$this->shortfallMessage($after);
                if($stale) $this->fail($staleMessage.' '.$message,'stale');
                $r->session()->flash('reviewedShortfall',$total);
                $r->session()->flash('reviewEntryKey',$reviewKey);
                $r->session()->flash('changeReview',$review);
                $this->fail($message.' Review and confirm to save.','shortfall');
            }
            if($stale) $this->fail($staleMessage,'stale');
            if($occurrence) DB::table('occurrences')->where('id',$occurrence->id)->update(['status'=>'confirmed']);
            return redirect('/transactions')->with('ok',$entry?'Changes saved.':'Transaction recorded.');
        });
    }
}
