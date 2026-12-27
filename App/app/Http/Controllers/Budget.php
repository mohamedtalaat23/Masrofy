<?php
namespace App\Http\Controllers;

use App\{Analytics,Planning,StudentDay};
use App\BudgetCalculator as Calc;
use App\ExpenseCsv;
use App\Http\{BudgetInput,FormRecovery};
use App\Models\{Category,MonthlyPlan,SavingsGoal,Transaction,User};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\{RedirectResponse,Request};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Budget {
    private const STALE_MONTH='The month changed. Please review your plan.';
    private const STALE_ENTRY='This transaction changed in another tab. Review the latest details below. Your changes were not applied.';
    private const STALE_PLAN='Your plan or balance changed. Review the refreshed figures before trying again.';
    private const STALE_GOAL='The goal or savings changed. Review the latest details.';
    private const STALE_CORRECTION='The contribution or balance changed. Review the current amount before correcting it.';
    private const STALE_SCHEDULE='The category changed. Review the entry.';
    private function fail(string $message,string $field='budget'): never {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function createSubmission(HasMany $relation,array $values): void {
        try {
            $relation->create($values);
        } catch (UniqueConstraintViolationException) {
            // Same-plan retries are handled first. The database keys span all plans.
            $this->fail('This submission could not be saved. Review the form and try again.','key');
        }
    }
    private function rollover(User $user,string $month): ?array {
        $last=CarbonImmutable::parse($month)->subMonthNoOverflow();
        $prior=$user->plans()->where('month_start',$last->toDateString())->first();
        if(!$prior) return null;
        $summary=Calc::groupedSummary($prior,1);
        return ['month'=>$last->format('F Y'),'cash'=>$summary['cash'],'version'=>$summary['version'],
            'slots'=>$summary['slots'],'eligible'=>$summary['cash']>=0 && $summary['cash']<=9999999999];
    }
    private function deadline(Request $r): ?string {
        $r->validate(['deadline'=>'nullable|date_format:Y-m-d|after:1900-01-01']);
        return $r->input('deadline');
    }

    private function extraReserves(Request $r,?MonthlyPlan $plan,int $primary): array {
        $names=$primary?[mb_strtolower($r->label)]:[];
        $extra=[];
        $r->validate(['slots'=>'sometimes|array|max:'.BudgetInput::MAX_EXTRA_RESERVES]);
        foreach($r->input('slots',[]) as $key=>$row){
            if(!is_array($row) || !preg_match('/^r[a-z0-9-]{1,38}$/D',$key) ||
                array_diff(array_keys($row),['name','amount']) ||
                (isset($row['name']) && !is_string($row['name'])) ||
                (isset($row['amount']) && !is_string($row['amount']))){
                $this->fail('Each reserve needs a name and a positive amount.');
            }
            if(blank($row['name']??null) && blank($row['amount']??null)) continue;
            if(validator($row,['name'=>'required|string|max:40','amount'=>BudgetInput::MONEY])->fails() ||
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
        // Two successive months without a plan both have version "new".
        FormRecovery::checkVersion($r,'month',$month,self::STALE_MONTH);
        $historyPage=in_array($page,['reports','transactions'],true);
        $format='';
        if($historyPage){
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
        if($historyPage && !$plan && !$r->has('month') && $format==='' && $months->isNotEmpty()){
            $plan=$months->first();
            $month=$plan->month_start;
        }
        if(!$plan && $page!=='plan'){
            if($historyPage && ($format==='csv' || $r->filled('month'))) abort(404);
            // The setup redirect should not consume the previous request's notice.
            $r->session()->keep(['errors','ok']);
            return redirect('/plan');
        }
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
            if($page==='entry' && $r->filled('id')){
                $entry=$entries->firstWhere('id',BudgetInput::id($r)) ?? abort(404);
                FormRecovery::checkVersion($r,'entry_version',$entry->editVersion(),self::STALE_ENTRY);
            }
            if(($page==='entry' || $page==='dashboard') && $r->old('version')!==null && $r->session()->has('changeReview')){
                // A changed balance invalidates the shortfall. The proposed purchase can still be reviewed.
                FormRecovery::checkVersion($r,'version',$summary['version'],self::STALE_PLAN,
                    keepDraft:$r->session()->has('reviewEntryKey'));
            }
        }
        if($page==='reports'){
            $previousMonth=CarbonImmutable::parse($month)->subMonthNoOverflow();
            $previous=$months->firstWhere('month_start',$previousMonth->toDateString());
            $comparison=[];
            if($previous){
                // Plan contributions include archived goals. Never compare daily guides or versions.
                $prior=Calc::groupedSummary($previous,$previousMonth->daysInMonth);
                foreach(['income'=>'Income','expenses'=>'Expenses','saved'=>'Savings','free'=>'Available to spend'] as $key=>$label){
                    $comparison[$key]=['label'=>$label,'selected'=>$summary[$key],'previous'=>$prior[$key]]
                        + Calc::change($summary[$key],$prior[$key]);
                }
            }
            $analytics=Analytics::report($r->user(),$plan,$today,$summary);
            return view('reports',compact('analytics','today','months','month','plan','summary','page','expenses','previousMonth','comparison'));
        }
        if($page==='limits'){
            $limits=Planning::limits($r->user(),$plan);
            if($r->old('prior_limit')!==null){
                $category=collect($limits)->firstWhere('id',$r->old('category'));
                FormRecovery::checkVersion($r,'prior_limit',(string)($category['limit']??0),
                    'This category limit changed. Review the latest amount and try again.');
            }
            return view('limits',compact('today','month','plan','summary','page','limits'));
        }
        if($page==='plan'){
            FormRecovery::checkVersion($r,'version',$summary['version']??'new',self::STALE_PLAN);
            $carry=$plan ? null : $this->rollover($r->user(),$month);
            return view('plan',compact('today','month','plan','summary','page','carry'));
        }
        if($page==='manage-goal'){
            $goal=$r->user()->goals()->whereNull('archived_at')->with('contributions')->findOrFail(BudgetInput::id($r,'goal'));
            FormRecovery::checkVersion($r,'goal_version',$goal->version(),self::STALE_GOAL);
            $current=$goal->contributions->where('monthly_plan_id',$plan->id);
            $gift=$r->filled('gift') ? ($current->firstWhere('id',BudgetInput::id($r,'gift')) ?? abort(404)) : null;
            return view('manage-goal',compact('today','month','plan','summary','page','goal','current','gift'));
        }
        $categories=Category::available($r->user()->id)->get();
        $occurrence=null;
        if($page==='transactions'){
            $categories=$categories->merge($entries->pluck('category')->filter(fn($category)=>$category->retired));
        }
        if($entry && !$categories->contains('id',$entry->category_id)) $categories->push($entry->category);
        if($page==='entry' && !$entry && $r->filled('occurrence')){
            $occurrence=StudentDay::pending($r->user())->where('o.id',BudgetInput::id($r,'occurrence'))->first()??abort(404);
            FormRecovery::checkVersion($r,'scheduled_category',(string)$occurrence->category_id,self::STALE_SCHEDULE);
        }
        $archive=$page==='goals' && $r->boolean('archive');
        $goals=collect();
        if($page==='goals' || $page==='dashboard'){
            $goalQuery=$r->user()->goals()->with(['contributions'=>fn($q)=>$q->latest('id')]);
            if($page==='dashboard') $goalQuery->limit(3);
            $goals=$archive
                ? $goalQuery->whereNotNull('archived_at')->latest('archived_at')->get()
                : $goalQuery->whereNull('archived_at')->orderBy('id')->get();
            if($page==='goals' && $r->old('goal')!==null){
                $this->checkContributionDraft($r,$goals->firstWhere('id',$r->old('goal')),$summary['version']);
            }
        }
        $extra=[];
        if($page==='dashboard'){
            $extra=['limits'=>Planning::limits($r->user(),$plan),'todaySpending'=>Planning::today($plan,$today,$summary),
                'forecast'=>Planning::forecast($r->user(),$today,$summary)];
        }
        return view($page,compact('occurrence','today','months','month','plan','categories','goals','archive','entries','entry','summary','page')+$extra);
    }

    private function checkContributionDraft(Request $r,?SavingsGoal $goal,string $planVersion): void {
        if($r->old('correction_version')!==null){
            // Older correction forms have this version but no separate goal version.
            $gift=$goal?->contributions->firstWhere('id',$r->old('id'));
            $version=$gift ? Calc::correctionVersion($gift,$planVersion) : null;
            FormRecovery::checkVersion($r,'correction_version',$version,self::STALE_CORRECTION);
        } else {
            // A deposit rejected as stale at submission gets a refreshed preview.
            if($r->session()->get('errors')?->has('stale')) return;
            FormRecovery::checkVersion($r,'version',$planVersion,self::STALE_GOAL);
        }
        FormRecovery::checkVersion($r,'goal_version',$goal?->version(),self::STALE_GOAL);
    }

    public function write(Request $r,string $action): RedirectResponse {
        try {
            return DB::transaction(fn()=>$this->persist($r,$action));
        } catch (ValidationException $error) {
            // Scope Laravel's flashed input and errors only after the transaction rolls back.
            if($action==='entry' && $r->input('source')==='calculator'){
                $r->session()->flash('failedForm','preview');
            } elseif($action==='save' || $action==='goal'){
                $form=$action==='goal' ? 'create' : 'goal-'.BudgetInput::id($r,'goal');
                if($action==='save' && $r->filled('id')) $form.='-gift-'.BudgetInput::id($r);
                $r->session()->flash('failedForm',$form);
            }
            throw $error;
        }
    }

    // All changes from the same student are serialized, even across browser tabs.
    private function persist(Request $r,string $action): RedirectResponse {
        $user=User::lockForUpdate()->findOrFail($r->user()->id);
        $today=StudentDay::date($user);
        $month=$today->format('Y-m-01');
        if($r->input('month')!==$month) return redirect('/')->withErrors(['month'=>self::STALE_MONTH]);
        $plan=$user->plans()->where('month_start',$month)->first();
        $days=$today->daysInMonth-$today->day+1;
        if(!$plan && $action!=='plan') abort(404);

        $entry=null;
        // An edit with a missing identifier must never become a new payment.
        if($action==='delete' || ($action==='entry' && ($r->filled('id') || $r->has('entry_version')))){
            $entry=$plan->entries()->findOrFail(BudgetInput::id($r));
            if($r->input('entry_version')!==$entry->editVersion()){
                return FormRecovery::stale('/entry?id='.$entry->id,self::STALE_ENTRY);
            }
        }
        if($action==='plan' || $action==='delete'){
            $before=$plan ? $this->loadSummary($plan,$days) : null;
            if($r->input('version')!==($before['version']??'new')){
                return FormRecovery::stale($action==='plan'?'/plan':'/entry?id='.$entry->id,self::STALE_PLAN);
            }
            if($action==='plan') return $this->savePlan($r,$user,$plan,$days,$before);

            $plan->setRelation('entries',$plan->entries->except($entry->id));
            $this->reviewChange($r,$action,$before,Calc::summary($plan,$days),[$entry->id,$entry->editVersion()]);
            // Live rows already retain the creation key, including legacy rows.
            // Keep just that key when deleting, in the same locked transaction.
            DB::table('write_receipts')->insert(['monthly_plan_id'=>$plan->id,'action'=>'entry',
                'submission_key'=>strtolower($entry->submission_key)]);
            $entry->delete();
            return redirect('/transactions')->with('ok','Entry removed.');
        }
        if(in_array($action,['archive','restore','edit-goal','delete-goal','remove-contribution'],true)){
            return $this->manageGoal($r,$action,$user,$plan,$days);
        }
        if($action==='goal'){
            [$target,$key]=$this->validatedAmountAndKey($r);
            $receipt=['monthly_plan_id'=>$plan->id,'action'=>'goal','submission_key'=>$key];
            if(DB::table('write_receipts')->where($receipt)->exists()) return redirect('/goals');
            $r->validate(['name'=>'required|string|max:50']);
            $user->goals()->create(['name'=>$r->name,'target_piastres'=>$target,'deadline'=>$this->deadline($r)]);
            DB::table('write_receipts')->insert($receipt);
            return redirect('/goals')->with('ok','Goal created.');
        }
        if($action==='save') return $this->saveContribution($r,$user,$plan,$today,$days);
        return $this->saveEntry($r,$user,$plan,$entry,$today,$days);
    }

    private function loadSummary(MonthlyPlan $plan,int $days): array {
        $plan->load('entries.category','contributions');
        return Calc::summary($plan,$days);
    }

    private function validatedAmountAndKey(Request $r): array {
        $r->validate(['amount'=>BudgetInput::MONEY,'key'=>'required|uuid']);
        $amount=Calc::piastres($r->amount);
        if(!$amount) $this->fail('Enter an amount greater than zero.','amount');
        return [$amount,strtolower($r->key)];
    }

    private function savePlan(Request $r,User $user,?MonthlyPlan $plan,int $days,?array $before): RedirectResponse {
        $month=$r->input('month');
        if(!$plan){
            $carry=$this->rollover($user,$month);
            if($carry && $carry['eligible']){
                $r->validate(['rollover'=>'required|in:carry,manual']);
                if($r->input('rollover')==='carry'){
                    if($r->input('prior_version')!==$carry['version']){
                        return FormRecovery::stale('/plan','Last month changed. Review the new closing balance.');
                    }
                    $r->merge(['opening'=>Calc::decimal($carry['cash'])]);
                }
            } elseif($r->input('rollover')==='carry'){
                return FormRecovery::stale('/plan','Rollover is unavailable. Enter your starting cash.');
            }
        }
        $r->validate(['opening'=>BudgetInput::MONEY,'reserve'=>BudgetInput::MONEY,'label'=>'nullable|string|max:40']);
        $reserve=Calc::piastres($r->reserve);
        if($reserve && !$r->filled('label')) $this->fail('Give your reserve a name.','label');
        $extras=$this->extraReserves($r,$plan,$reserve);
        $values=['extra_reserves'=>$extras?:null,'opening_piastres'=>Calc::piastres($r->opening),
            'reserve_piastres'=>$reserve,'reserve_label'=>$r->label];
        $plan??=$user->plans()->make(['month_start'=>$month]);
        $plan->fill($values);
        $this->reviewChange($r,'plan',$before,Calc::summary($plan,$days),$values);
        $plan->save();
        return redirect('/')->with('ok','Monthly plan saved.');
    }

    private function manageGoal(Request $r,string $action,User $user,MonthlyPlan $plan,int $days): RedirectResponse {
        if($action==='archive' || $action==='restore'){
            $goal=$user->goals()->findOrFail(BudgetInput::id($r,'goal'));
            if($action==='archive' && !$goal->isComplete()){
                $this->fail('Reach the target before archiving this goal.');
            }
            // Only visibility changes. Contributions still count in every monthly report.
            $goal->archived_at=$action==='archive' ? ($goal->archived_at ?? now()) : null;
            $goal->save();
            return redirect('/goals')->with('ok',$goal->name.($action==='archive'?' moved to the archive.':' restored to your goals.'));
        }

        $goal=$user->goals()->whereNull('archived_at')->with('contributions')->findOrFail(BudgetInput::id($r,'goal'));
        if($r->input('goal_version')!==$goal->version()){
            return FormRecovery::stale('/manage-goal?goal='.$goal->id,self::STALE_GOAL);
        }
        if($action==='edit-goal'){
            $r->validate(['name'=>'required|string|max:50','amount'=>BudgetInput::MONEY]);
            $target=Calc::piastres($r->amount);
            $saved=$goal->contributions->sum('amount_piastres');
            if(!$target || $target<$saved) $this->fail('Enter a positive target of at least EGP '.Calc::egp(max(1,$saved)).'.','amount');
            $goal->update(['name'=>$r->name,'target_piastres'=>$target,'deadline'=>$this->deadline($r)]);
            return redirect('/goals')->with('ok','Goal updated.');
        }
        $current=$goal->contributions()->where('monthly_plan_id',$plan->id);
        $gift=$action==='remove-contribution' ? $current->findOrFail(BudgetInput::id($r)) : null;
        if($r->input('version')!==$this->loadSummary($plan,$days)['version']){
            $path='/manage-goal?goal='.$goal->id.($gift?'&gift='.$gift->id:'');
            return FormRecovery::stale($path,'Your balance changed. Review the new amount before deleting.');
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

    private function saveContribution(Request $r,User $user,MonthlyPlan $plan,CarbonImmutable $today,int $days): RedirectResponse {
        $goal=$user->goals()->findOrFail(BudgetInput::id($r,'goal'));
        if($goal->archived_at){
            throw ValidationException::withMessages(['budget'=>'Restore the archived goal before changing its contributions.'])
                ->redirectTo('/goals?archive=1');
        }
        $change=($r->filled('id') || $r->has('correction_version'))
            ? $goal->contributions()->where('monthly_plan_id',$plan->id)->findOrFail(BudgetInput::id($r)) : null;
        [$amount,$key]=$this->validatedAmountAndKey($r);
        $summary=$this->loadSummary($plan,$days);
        if($change){
            if($r->input('correction_version')!==Calc::correctionVersion($change,$summary['version'])){
                $this->fail(self::STALE_CORRECTION,'stale');
            }
            if($r->has('goal_version') && $r->input('goal_version')!==$goal->version()){
                $this->fail(self::STALE_GOAL,'stale');
            }
        } elseif($plan->contributions()->withTrashed()->where('submission_key',$key)->exists()){
            return redirect('/goals');
        } elseif($r->input('version')!==$summary['version'] || $r->input('goal_version')!==$goal->version()){
            $this->fail(self::STALE_GOAL,'stale');
        }
        // Corrections free up the old contribution and can always reduce it, even in a shortfall.
        $previous=$change?->amount_piastres ?? 0;
        $remaining=$goal->target_piastres-$goal->contributions->sum('amount_piastres');
        $limit=$previous+max(0,min($summary['free'],$remaining));
        if($amount>$limit) $this->fail('You can set aside up to EGP '.Calc::egp($limit).' for this entry.','amount');
        // Keep the original create UUID for the lifetime of the contribution.
        if($change) $change->update(['amount_piastres'=>$amount]);
        else $this->createSubmission($goal->contributions(),['amount_piastres'=>$amount,'submission_key'=>$key,
            'monthly_plan_id'=>$plan->id,'contributed_on'=>$today->toDateString()]);
        return redirect('/goals')->with('ok','Savings and daily budget updated.');
    }

    private function saveEntry(
        Request $r,User $user,MonthlyPlan $plan,?Transaction $entry,CarbonImmutable $today,int $days
    ): RedirectResponse {
        // Reject a broken occurrence reference before validation can redirect to an ordinary entry.
        $occurrenceId=null;
        if($r->filled('occurrence') || $r->has('scheduled_category')){
            abort_if($entry,422);
            $occurrenceId=BudgetInput::id($r,'occurrence') ?? abort(404);
        }
        [$amount,$key]=$this->validatedAmountAndKey($r);
        $receipt=['monthly_plan_id'=>$plan->id,'action'=>'entry','submission_key'=>$key];
        if(!$entry && ($plan->entries()->where('submission_key',$key)->exists()
            || DB::table('write_receipts')->where($receipt)->exists())){
            return redirect('/transactions');
        }
        $before=$this->loadSummary($plan,$days);
        $r->validate(['category'=>'required|integer|exists:categories,id','note'=>'nullable|string|max:120',
            'date'=>['required','date_format:Y-m-d','after_or_equal:'.$plan->month_start,'before_or_equal:'.$today->toDateString()]]);
        $category=Category::available($user->id)->find($r->integer('category'));
        if(!$category && $entry && $entry->category_id===$r->integer('category')) $category=$entry->category;
        if(!$category) $this->fail('Select an active category.','category');
        $occurrence=null;
        if($occurrenceId!==null){
            $occurrence=StudentDay::pending($user)->where('o.id',$occurrenceId)->first();
            if(!$occurrence) return FormRecovery::stale('/recurring','This entry is no longer pending.');
            if(BudgetInput::id($r,'scheduled_category')!==$occurrence->category_id)
                return FormRecovery::stale('/entry?occurrence='.$occurrence->id,self::STALE_SCHEDULE);
        }
        $useReserve=$r->boolean('reserve');
        $slot=$r->input('reserve_key')??'main';
        if($useReserve && $category->kind!=='expense') $this->fail('Only expenses may use an existing reserve.','category');
        if($useReserve && (!is_string($slot) || empty($before['slots'][$slot]['amount']))) {
            $this->fail('This reserve is no longer available. Review your reserve choice before saving.');
        }

        $stale=$r->input('version')!==$before['version'];
        $staleMessage='Your plan or balance changed. Review the refreshed figures before saving again.';
        $reviewed=$r->has('reviewed_shortfall');
        if($stale && !$reviewed) $this->fail($staleMessage,'stale');
        $data=['amount_piastres'=>$amount,'category_id'=>$category->id,'entry_date'=>$r->date,
               'note'=>$r->note,'uses_reserve'=>$useReserve,'reserve_key'=>$useReserve && $slot!=='main'?$slot:null];
        if($entry){
            $entry->edit_version=(string)Str::uuid();
            $entry->update($data);
        } else {
            $this->createSubmission($plan->entries(),$data+['submission_key'=>$key]);
        }

        // A stale review always rolls back. Calculate its revised impact under the same lock.
        $after=Calc::summary($plan->fresh(['entries.category','contributions']),$days);
        $total=max(0,-$after['free']);
        // An unconfirmed write rolls back. Bind the review to the fresh key
        // that the recovery form will actually submit, including on edits.
        $reviewKey=$reviewed ? $key : (string)Str::uuid();
        $review=$this->reviewToken($r,'entry',$before,$after,[
            $reviewKey,$entry?->id,$r->input('entry_version'),$occurrence?->id,$data
        ]);
        if($reviewed && ($r->input('reviewed_shortfall')!==(string)$total || $r->input('review')!==$review)) $stale=true;
        if($total>0 && $after['free']<$before['free'] && ($stale || !$reviewed || !$r->boolean('ack'))){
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
    }
}
