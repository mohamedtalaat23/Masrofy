<?php
namespace App\Html;

use App\{BudgetCalculator as Calc,Planning,StudentDay};
use App\Http\BudgetInput;
use App\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

// Only these display values are made available to the HTML files.
// Authentication, ownership, validation and writes stay in the controllers.
final class PageData
{
    public function make(string $page, array $d): array
    {
        $scope = session('failedForm');
        $errors = [];
        foreach ($d['errors']->getMessages() as $field => $messages) {
            $errors[$field] = [
                'target' => $page==='recurring' && $field==='category' ? 'category' : HtmlEngine::fieldId($scope, $field),
                'linked' => !in_array($field, ['budget','key','month','stale']) && !($scope === 'preview' && $field === 'date') && !($page==='limits' && $field==='category'),
                'message' => implode(' ', $messages),
            ];
        }
        $common = [
            'guest' => in_array($page, ['auth','recovery','verify-error','request-error']),
            'historical' => false,
            'pageClass' => $page === 'reports' ? 'report-page' : $page.'-page',
            'ok' => session('ok'), 'errors' => $errors, 'hasDraft' => session()->hasOldInput(),
        ];
        if ($common['guest']) return $this->guest($page, $d) + $common;

        $today = $d['today'];
        $user = auth()->user();
        $unread = $d['unread'] ?? 0;
        $section = match ($page) {
            'entry','recurring','categories'=>'transactions',
            'limits'=>'plan', 'manage-goal'=>'goals', default=>$page,
        };
        $nav = [];
        foreach (['dashboard'=>['grid','Overview'],'transactions'=>['arrow-left-right','Transactions'],
                  'plan'=>['calendar3','Plan'],'goals'=>['bullseye','Goals'],'reports'=>['bar-chart','Reports']] as $key=>[$icon,$label]) {
            $nav[] = ['href'=>$key==='dashboard'?'/':'/'.$key, 'label'=>$label, 'icon'=>$icon,
                'active'=>$key===$section];
        }
        $summary = $d['summary'] ?? [];
        $free = $summary['free'] ?? 0;
        $slots = [];
        foreach ($summary['slots'] ?? [] as $slot) {
            $slots[] = ['name'=>$slot['name'], 'hasAmount'=>$slot['amount']>0, 'left'=>Calc::egp($slot['left'])];
        }
        $common += [
            'navigation'=>$nav, 'initial'=>mb_strtoupper(mb_substr($user->name,0,1)), 'settings'=>$page==='settings',
            'demo'=>session('demoDay'), 'unread'=>$unread>99?'99+':$unread, 'onAlerts'=>$page==='alerts',
            'today'=>$today->toDateString(), 'fullDate'=>$today->format('l, j F Y'),
            'month'=>$d['month']??null, 'monthLabel'=>$today->format('F Y'),
            'version'=>$summary['version']??'new', 'days'=>$summary['days']??0, 'slots'=>$slots,
            'dashboardPage'=>$page==='dashboard', 'goalsPage'=>$page==='goals',
            'zero'=>$free===0, 'negative'=>$free<0, 'shortfallAmount'=>Calc::egp(-$free), 'freeRaw'=>$free,
            'recover'=>$page==='dashboard' && $scope==='preview',
            'shortfall'=>isset($errors['shortfall']), 'deleteShortfall'=>isset($errors['delete_shortfall']),
            'reviewed'=>session('reviewedShortfall'), 'review'=>session('changeReview'),
        ];
        foreach (['daily','expenses','cash','reserve','free','saved'] as $field) {
            $common[$field] = Calc::egp($summary[$field]??0);
        }
        $values = match ($page) {
            'dashboard' => $this->dashboard($d, $common),
            'transactions' => $this->transactions($d),
            'entry' => $this->entry($d),
            'plan' => $this->plan($d),
            'goals' => $this->goals($d),
            'manage-goal' => $this->manage($d),
            'reports' => $this->reports($d),
            'alerts' => $this->alerts($d),
            'categories' => $this->categories($d),
            'recurring' => $this->recurring($d),
            'limits' => ['title'=>'Category spending limits','limits'=>$this->limits($d['limits'])],
            'verify-email' => ['title'=>'Verify your email','email'=>$user->email],
            'settings' => ['title'=>'Account settings','name'=>old('name',$user->name),'email'=>old('email',$user->email),
                'verifiedEmail'=>$user->hasVerifiedEmail()],
        };
        return $values + ['heading'=>$values['title']] + $common;
    }

    private function guest(string $page, array $d): array
    {
        if ($page==='verify-error') return ['title'=>'Verify your email'];
        if ($page==='request-error') {
            return ['title'=>$d['status']===419?'This form has expired.':'This record is unavailable.',
                'submitted'=>$d['submitted']];
        }
        if ($page==='recovery') {
            $reset = isset($d['token']);
            return [
                'title'=>'Password recovery', 'reset'=>$reset, 'token'=>$d['token']??null,
                'email'=>old('email',$d['email']??''), 'expires'=>config('auth.passwords.users.expire'),
                'heading'=>$reset?'Choose a new password':'Forgot password?',
                'action'=>$reset?'/reset-password':'/forgot-password', 'submit'=>$reset?'Reset password':'Send reset link',
            ];
        }
        $register = isset($d['register']);
        return [
            'register'=>$register, 'action'=>$register?'/register':'/login', 'demoEnabled'=>config('app.demo'),
            'title'=>$register?'Create account':'Sign in', 'welcome'=>$register?'Create your account':'Welcome back',
            'intro'=>$register?'Start a monthly plan in Egyptian pounds.':'Sign in to your Masrofy account.',
            'name'=>old('name'), 'email'=>old('email'), 'autocomplete'=>$register?'new-password':'current-password',
        ];
    }

    private function options($categories, $selected=null): array
    {
        return $categories->map(fn ($c)=>[
            'name'=>$c->name,'id'=>$c->id,'kind'=>ucfirst($c->kind),
            'customName'=>(bool)$c->user_id,'selected'=>$selected==$c->id,
        ])->all();
    }

    private function rows($entries, bool $canEdit, bool $filterable=false): array
    {
        $rows = [];
        foreach ($entries as $row) {
            $c = $row->category;
            $income = $c->kind==='income';
            $rows[] = [
                'id'=>$row->id,'canEdit'=>$canEdit,'filterable'=>$filterable,'categoryId'=>$row->category_id,'category'=>$c->name,
                'isoDate'=>$row->entry_date,'rawAmount'=>$row->amount_piastres,'kind'=>$c->kind,
                'icon'=>Category::ICONS[$c->name]??'tag','note'=>$row->note,
                'label'=>$row->note!==null && $row->note!==''?$row->note:$c->name,
                'customLabel'=>$row->note!==null || $c->user_id, 'customName'=>(bool)$c->user_id,
                'date'=>date('j M',strtotime($row->entry_date)), 'reserveSuffix'=>$row->uses_reserve?' · Reserve':'',
                'sign'=>$income?'+':'−','color'=>$income?'positive':'','amount'=>Calc::egp($row->amount_piastres),
            ];
        }
        return $rows;
    }

    private function transactions(array $d): array
    {
        $month=$d['month'];
        $historical=$month!==$d['today']->format('Y-m-01');
        return ['title'=>'Transactions','monthLabel'=>CarbonImmutable::parse($month)->format('F Y'), 'historical'=>$historical,
            'months'=>$d['months']->map(fn($plan)=>['value'=>$plan->month_start,
                'label'=>CarbonImmutable::parse($plan->month_start)->format('F Y'),'selected'=>$plan->month_start===$month])->all(),
            'categories'=>$this->options($d['categories']->unique('id')),'rows'=>$this->rows($d['entries'],!$historical,true)];
    }

    private function limits(array $limits): array
    {
        return array_map(fn($limit)=>$limit+[
            'icon'=>Category::ICONS[$limit['name']]??'tag',
            'amountInput'=>session('failedForm')==='limit-'.$limit['id'] && is_string(old('amount'))?old('amount'):Calc::decimal($limit['limit']),
            'hasLimit'=>$limit['limit']>0,'spentLabel'=>Calc::egp($limit['spent']),
            'limitLabel'=>Calc::egp($limit['limit']),'remainingLabel'=>Calc::egp(abs($limit['remaining'])),
            'overLimit'=>$limit['remaining']<0,'percent'=>$limit['limit']?min(100,intdiv(100*$limit['spent'],$limit['limit'])):0,
        ],$limits);
    }

    private function submissionKey(bool $retry): string
    {
        $old = $retry ? old('key') : null;
        return is_string($old) && Str::isUuid($old) ? $old : (string)Str::uuid();
    }

    private function dashboard(array $d, array $common): array
    {
        $summary = $d['summary'];
        $recover = $common['recover'];
        $expenses = $d['categories']->where('kind','expense');
        $category = $recover ? old('category') : null;
        $stats = [];
        foreach (['income'=>['arrow-down-left','Income'],'expenses'=>['arrow-up-right','Expenses'],
                  'saved'=>['piggy-bank','Saved this month']] as $key=>[$icon,$label]) {
            $stats[] = compact('icon','label') + ['amount'=>Calc::egp($summary[$key])];
        }
        $warnings = [];
        foreach (collect($d['warnings']??[])->groupBy('kind') as $kind=>$events) {
            $first = $events->first();
            $warnings[] = ['count'=>$events->count()>1 ? $events->count() : null] + $this->notice($kind,$first['subject']);
        }
        $wide = max(strlen($common['free']),strlen($common['cash']),strlen($common['reserve']))>7;
        $spending=$d['todaySpending'];
        $forecast=$d['forecast'];
        $limits=array_values(array_filter($this->limits($d['limits']),fn($limit)=>$limit['hasLimit']));
        return [
            'title'=>'Overview','heading'=>'Hello, '.explode(' ',auth()->user()->name)[0],
            'warnings'=>$warnings, 'cssClass'=>$wide?'hero wide-figures':'hero',
            'dayLabel'=>Str::plural('day',$summary['days']), 'stats'=>$stats, 'cashRaw'=>$summary['cash'],
            'rows'=>$this->rows($d['entries']->take(4),false),
            'groups'=>$this->expenseGroups($d['entries']->where('category.kind','expense'), $summary['expenses']),
            'goals'=>$d['goals']->take(3)->map(fn($goal)=>$this->progress($goal))->all(),
            'categories'=>$this->options($expenses,$category),
            'categoryError'=>$recover && !$expenses->contains('id',$category),
            'limits'=>$limits,'todayOriginal'=>Calc::egp($spending['guide']),'todaySpent'=>Calc::egp($spending['spent']),
            'todayTotal'=>Calc::egp($spending['total']),
            'todayLeft'=>Calc::egp($spending['left']),'todayOver'=>Calc::egp($spending['over']),'overspent'=>$spending['over']>0,
            'todayEstimated'=>$spending['estimated'],
            'forecastIncome'=>Calc::egp($forecast['income']),'forecastExpense'=>Calc::egp($forecast['expense']),
            'forecastCash'=>Calc::egp($forecast['cash']),'forecastFree'=>Calc::egp($forecast['free']),
            'forecastDaily'=>Calc::egp($forecast['dailyCommitted']),'forecastCount'=>$forecast['count'],
            'amount'=>$recover?old('amount'):'','note'=>$recover?old('note'):'',
            'shortfall'=>$recover && $common['shortfall'],
            'entryKey'=>session('reviewEntryKey') ?? (string)Str::uuid(),
        ];
    }

    private function entry(array $d): array
    {
        $entry = $d['entry'];
        $due = $d['occurrence'];
        $category = old('category',$entry?->category_id??$due?->category_id);
        $groups = [];
        foreach (['expense','income'] as $kind) {
            $groups[] = ['label'=>ucfirst($kind),'groupKind'=>$kind,
                'categories'=>$this->options($d['categories']->where('kind',$kind),$category)];
        }
        $slots = array_filter($d['summary']['slots'],fn($slot)=>$slot['amount']>0);
        $chosen = old('reserve_key',$entry?->reserve_key??'main');
        $useReserve = old('reserve',$entry?->uses_reserve);
        if (!is_string($chosen) || !isset($slots[$chosen])) {
            // A default selection is not permission to charge a different reserve.
            $chosen = array_key_first($slots);
            $useReserve = false;
        }
        $options = [];
        $reserveHint = '';
        foreach ($slots as $key=>$slot) {
            $credit = $entry?->uses_reserve && ($entry->reserve_key??'main')===$key?$entry->amount_piastres:0;
            $amount = max(0,$slot['amount']-$slot['used']+$credit);
            $headroom = Calc::egp($amount);
            $hint = $amount > 0
                ? "EGP $headroom remains. Any amount above this will reduce your available spending money."
                : 'EGP 0 left. The reserve is used up. Checking this box still tags the expense, but the full amount reduces your available spending money.';
            if ($key===$chosen) $reserveHint = $hint;
            $options[] = ['key'=>$key,'name'=>$slot['name'],'selected'=>$key===$chosen,'headroom'=>$headroom,'hint'=>$hint];
        }
        return [
            'title'=>'Transaction', 'heading'=>$entry?'Edit transaction':'Add transaction',
            'entryKey'=>session('reviewEntryKey') ?? (string)Str::uuid(),
            'occurrence'=>(bool)$due, 'occurrenceId'=>$due?->id, 'due'=>$due?->due, 'scheduledCategory'=>$due?->category_id,
            'editing'=>(bool)$entry,'id'=>$entry?->id,'entryVersion'=>$entry?->editVersion(),
            'amount'=>old('amount',$entry?Calc::decimal($entry->amount_piastres):($due?Calc::decimal($due->amount):'')),
            'date'=>old('date',$entry?->entry_date??$d['today']->toDateString()),
            'note'=>old('note',$entry?->note??$due?->note),'groups'=>$groups,
            // A choice archived in another tab must never silently become the first expense.
            'categoryError'=>($category!==null || $d['errors']->has('category')) && !$d['categories']->contains('id',$category),
            'options'=>$options,'chosen'=>$chosen,'useReserve'=>$useReserve,
            'single'=>count($slots)===1,'multiple'=>count($slots)>1,'reserveName'=>$slots[$chosen]['name']??'',
            'used'=>$entry?->uses_reserve, 'reserveHint'=>$reserveHint,
            'submit'=>$entry?'Save changes':($due?'Confirm transaction':'Save transaction'),
        ];
    }

    private function plan(array $d): array
    {
        $plan = $d['plan'];
        $carry = $d['carry'];
        $eligible = $carry['eligible']??false;
        $text = static function ($field,$default) {
            $value = old($field,$default);
            return is_string($value) || $value===null ? ($value??'') : $default;
        };
        $previous = [];
        foreach ($plan?->extra_reserves??$carry['slots']??[] as $key=>$slot) {
            if ($key!=='main') $previous[$key] = ['key'=>$key,'name'=>$slot['name'],'amount'=>Calc::decimal($slot['amount'])];
        }
        $submitted = old('slots',[]);
        $maxExtraReserves = BudgetInput::MAX_EXTRA_RESERVES;
        $extras = $previous;
        if (old('slots_present')==='1' && is_array($submitted)) {
            $extras = [];
            foreach (array_slice($submitted,0,$maxExtraReserves,true) as $key=>$slot) {
                if (!preg_match('/^r[a-z0-9-]{1,38}$/D',$key)) {
                    $extras = $previous;
                    break;
                }
                $extras[$key] = ['key'=>$key];
                foreach (['name','amount'] as $field) {
                    $value = is_array($slot)?($slot[$field]??null):null;
                    $extras[$key][$field] = is_string($value)?$value:($previous[$key][$field]??'');
                }
            }
        }
        return [
            'title'=>'Monthly plan','heading'=>$plan?'Monthly plan':'Set up your month',
            'hasPlan'=>(bool)$plan,'carry'=>(bool)$carry,'eligible'=>$eligible,'needsOpening'=>!$eligible,
            'carryMonth'=>$carry['month']??null,'carryCash'=>Calc::egp($carry['cash']??0),'priorVersion'=>$carry['version']??null,
            'carrySelected'=>old('rollover')==='carry','manualSelected'=>old('rollover')==='manual',
            'opening'=>$text('opening',$plan?Calc::decimal($plan->opening_piastres):''),
            'reserveInput'=>$text('reserve',Calc::decimal($plan?->reserve_piastres??$carry['slots']['main']['amount']??0)),
            'label'=>$text('label',$plan?->reserve_label??$carry['slots']['main']['name']??''),
            'maxExtraReserves'=>$maxExtraReserves,'extras'=>$extras,'blankSlot'=>[['key'=>'ROWKEY','name'=>'','amount'=>'']],
        ];
    }

    private function progress($goal): array
    {
        $saved = $goal->contributions->sum('amount_piastres');
        $target = $goal->target_piastres;
        $percent = intdiv($saved*100,$target);
        $name = strtolower($goal->name);
        return [
            'goalId'=>$goal->id, 'goalName'=>$goal->name,'savedTotal'=>Calc::egp($saved),'target'=>Calc::egp($target),
            'percent'=>$percent,'remaining'=>$target-$saved,
            'icon'=>str_contains($name,'laptop')?'laptop':(str_contains($name,'trip')?'airplane':'bullseye'),
            'progressLabel'=>$percent===100?'Complete':Calc::egp($target-$saved).' left',
        ];
    }

    private function goals(array $d): array
    {
        $archive = $d['archive'];
        $failed = session('failedForm','');
        $goals = [];
        foreach ($d['goals'] as $goal) {
            $item = $this->progress($goal);
            $form = 'goal-'.$goal->id;
            $gifts = [];
            foreach ($goal->contributions as $gift) {
                $edit = !$archive && $gift->monthly_plan_id===$d['plan']->id;
                $retry = $failed===$form.'-gift-'.$gift->id && !$d['errors']->has('stale');
                $gifts[] = [
                    'giftId'=>$gift->id,'date'=>date('j M Y',strtotime($gift->contributed_on)),
                    'amount'=>Calc::egp($gift->amount_piastres),'editable'=>$edit,
                    'correctionVersion'=>$edit?Calc::correctionVersion($gift,$d['summary']['version']):null,
                    'correction'=>$retry?old('amount'):Calc::decimal($gift->amount_piastres),
                ];
            }
            $item['showDeadline'] = $goal->deadline && !$goal->isComplete();
            if ($item['showDeadline']) {
                $pace = Planning::goalPace($d['today'],$goal->deadline,$item['remaining']);
                $days = $pace['days'];
                $item += [
                    'deadline'=>$goal->deadline, 'deadlineLabel'=>$days<1?'Overdue':($days===1?'Due today':'Save by'),
                    'inTime'=>$days>0, 'weekLabel'=>$days<7?'remaining':'/ week',
                    'perDay'=>$days>0?Calc::egp($pace['perDay']):null,
                    'perWeek'=>$days>0?Calc::egp($pace['perWeek']):null,
                ];
            }
            $goals[] = $item + [
                'canArchive'=>$archive || $goal->isComplete(), 'contribution'=>$failed===$form?old('amount'):'',
                'goalVersion'=>$goal->version(),
                'historyOpen'=>str_starts_with($failed,$form.'-gift-'),'gifts'=>$gifts,'count'=>count($gifts),
            ];
        }
        return [
            'title'=>$archive?'Archived goals':'Savings goals','goals'=>$goals,'archive'=>$archive,
            'archiveAction'=>$archive?'/restore':'/archive','archiveIcon'=>$archive?'arrow-counterclockwise':'archive',
            'archiveLabel'=>$archive?'Restore goal':'Archive goal','available'=>Calc::egp(max(0,$d['summary']['free'])),
            'goalKey'=>$this->submissionKey($failed==='create'),
            'name'=>$failed==='create'?old('name'):'','amount'=>$failed==='create'?old('amount'):'',
            'deadline'=>$failed==='create'?old('deadline'):'',
        ];
    }

    private function manage(array $d): array
    {
        $goal = $d['goal'];
        $gift = $d['gift'];
        $refund = $gift?$gift->amount_piastres:$d['current']->sum('amount_piastres');
        return $this->progress($goal) + [
            'title'=>'Manage savings','heading'=>$gift?'Delete contribution':'Manage goal',
            'gift'=>(bool)$gift,'giftId'=>$gift?->id,'date'=>$gift?date('j M Y',strtotime($gift->contributed_on)):null,
            'goalVersion'=>$goal->version(),'name'=>old('name',$goal->name),
            'amount'=>old('amount',Calc::decimal($goal->target_piastres)),'deadline'=>old('deadline',$goal->deadline),
            'earlier'=>!$gift && $goal->contributions->count()>$d['current']->count(),
            'refund'=>Calc::egp($refund),'afterDelete'=>Calc::egp($d['summary']['free']+$refund),
            'deleteHeading'=>$gift?'Review deletion':'Delete goal','deleteLabel'=>$gift?'Delete contribution':'Delete goal',
            'deleteAction'=>$gift?'/remove-contribution':'/delete-goal',
        ];
    }

    // Both views use the same sorted categories and precision, from already loaded entries.
    private function expenseGroups($expenses, int $total): array
    {
        $groups = [];
        foreach ($expenses->groupBy('category.name')->sortByDesc(fn($group)=>$group->sum('amount_piastres')) as $name=>$group) {
            $subtotal = $group->sum('amount_piastres');
            $share = 100*$subtotal/$total;
            $groups[] = [
                'name'=>$name,'customName'=>(bool)$group->first()->category->user_id,'subtotal'=>Calc::egp($subtotal),
                'icon'=>Category::ICONS[$name]??'tag','share'=>$share,'shareLabel'=>$share<0.1?'<0.1':($share>99.9 && $subtotal<$total?'>99.9':round($share,1)),
            ];
        }
        return $groups;
    }

    private function reports(array $d): array
    {
        $month = $d['month'];
        $label = date('F Y',strtotime($month));
        $summary = $d['summary'];
        $expenses = $d['expenses'];
        $groups = $this->expenseGroups($expenses, $summary['expenses']);
        $breakdown = $metrics = $details = [];
        foreach (['Opening cash'=>$d['plan']->opening_piastres,'Income'=>$summary['income'],'Expenses'=>-$summary['expenses'],
                  'Savings'=>-$summary['saved'],'Monthly balance'=>$summary['cash'],'Reserve remaining'=>-$summary['reserve'],
                  'Available to spend'=>$summary['free']] as $name=>$value) {
            $breakdown[] = ['name'=>$name,'amount'=>Calc::egp($value),
                'cssClass'=>in_array($name,['Monthly balance','Available to spend'])?'line total':'line'];
        }
        foreach ($d['comparison'] as $key=>$metric) {
            $delta = $metric['difference'];
            $percent = $metric['percent'];
            $favorable = $key==='expenses'?$delta<0:$delta>0;
            $metrics[] = [
                'key'=>$key,'label'=>$metric['label'],'selected'=>Calc::egp($metric['selected']),
                'previous'=>Calc::egp($metric['previous']),'prefix'=>$delta>0?'+':'','difference'=>Calc::egp($delta),
                'direction'=>$delta>0?'Up':($delta<0?'Down':'No change'),'cssClass'=>$favorable?'trend favorable':'trend',
                'undefinedPercent'=>$percent===null,'percent'=>is_numeric($percent)?($percent>0?'+':'').$percent.'%':$percent,
            ];
        }
        foreach ($expenses as $row) {
            $details[] = [
                'date'=>$row->entry_date,'category'=>$row->category->name,'customName'=>(bool)$row->category->user_id,
                'note'=>$row->note,'usesReserve'=>$row->uses_reserve,'amount'=>Calc::egp($row->amount_piastres),
                'reserveName'=>$summary['slots'][$row->reserve_key??'main']['name']??'',
            ];
        }
        return [
            'title'=>'Reports','heading'=>$label.' — Monthly report (EGP)','monthLabel'=>$label,
            'months'=>$d['months']->map(fn($m)=>['value'=>$m->month_start,'label'=>date('F Y',strtotime($m->month_start)),
                'selected'=>$m->month_start===$month])->all(),
            'groups'=>$groups,'breakdown'=>$breakdown,'current'=>$month===$d['today']->format('Y-m-01'),
            'previousMonth'=>$d['previousMonth']->format('F Y'),'comparison'=>(bool)$metrics,'metrics'=>$metrics,
            'columns'=>array_map(fn($label)=>compact('label'),['Metric','Selected month','Previous month','Change','% change']),
            'hasExpenses'=>(bool)$details,'expensesList'=>$details,'analytics'=>$d['analytics'] + ['icons'=>Category::ICONS],
        ];
    }

    private function notice(string $kind, $subject): array
    {
        return [
            'link'=>['balance'=>'/plan','reserve'=>'/plan','goal'=>'/goals','due'=>'/recurring','daily'=>'/transactions'][$kind],
            'label'=>StudentDay::DEFAULTS[$kind][0],'subject'=>$subject,'hasSubject'=>$subject!==null,'count'=>null,
            'currency'=>in_array($kind,['due','daily','balance']),
        ];
    }

    private function alerts(array $d): array
    {
        $alerts = $levels = [];
        foreach ($d['alerts'] as $alert) {
            $alerts[] = $this->notice($alert->kind,$alert->subject) + ['day'=>$alert->day, 'seen'=>$alert->seen];
        }
        $retry = session()->hasOldInput('levels');
        foreach (StudentDay::DEFAULTS as $key=>[$label,$default,$max,$unit]) {
            $preference = $d['preferences'][$key];
            if ($retry) {
                $preference['value'] = old("levels.$key");
                $preference['enabled'] = old("enabled.$key") === '1';
            }
            $levels[] = compact('key','label','max','unit') + $preference;
        }
        return ['title'=>'Notifications','alerts'=>$alerts,'levels'=>$levels,
            'newer'=>$d['alerts']->previousPageUrl(),'older'=>$d['alerts']->nextPageUrl()];
    }

    private function categories(array $d): array
    {
        $custom = [];
        foreach ($d['custom'] as $c) {
            $linked = $d['linked']->contains($c->id);
            $custom[] = [
                'kind'=>ucfirst($c->kind),'id'=>$c->id,'name'=>$c->name,'retired'=>$c->retired,'linked'=>$linked,
                'categoryVersion'=>$c->version(),
                'renameName'=>session('failedForm')==='rename-'.$c->id ? old('name',$c->name) : $c->name,
                'alternatives'=>$linked?$this->options($d['categories']->where('kind',$c->kind)->where('id','!=',$c->id)):[],
            ];
        }
        // Only creation sends a kind. A failed rename also submits a name.
        $creating = in_array(old('kind'),['expense','income'],true);
        return ['title'=>'Categories','custom'=>$custom,
            'draftName'=>$creating?old('name'):'','draftIncome'=>old('kind')==='income'];
    }

    private function recurring(array $d): array
    {
        $today = $d['today']->toDateString();
        $pending = $schedules = $frequencies = [];
        foreach ($d['pending'] as $due) {
            $pending[] = [
                'id'=>$due->id,'status'=>$due->due<$today?'Overdue':'Due today','due'=>$due->due,
                'customName'=>$due->owner || $due->note!==null,'label'=>$due->note??$due->name,
                'sign'=>$due->kind==='income'?'+':'−','amount'=>Calc::egp($due->amount),
            ];
        }
        foreach ($d['schedules'] as $schedule) {
            $schedules[] = [
                'id'=>$schedule->id,'customName'=>$schedule->owner || $schedule->note!==null,
                'label'=>$schedule->note??$schedule->name,'amount'=>Calc::egp($schedule->amount),
                'sign'=>$schedule->kind==='income'?'+':'−',
                'frequency'=>ucfirst($schedule->frequency),'nextDue'=>$schedule->next_due,
            ];
        }
        foreach (['daily','weekly','monthly','yearly'] as $freq) {
            $frequencies[] = ['value'=>$freq,'label'=>ucfirst($freq),'selected'=>old('frequency','monthly')===$freq];
        }
        $category = old('category');
        return [
            'title'=>'Recurring transactions','pending'=>$pending,'schedules'=>$schedules,'frequencies'=>$frequencies,
            'categoryError'=>($category!==null || $d['errors']->has('category')) && !$d['categories']->contains('id',$category),
            'categories'=>$this->options($d['categories'],$category),
            'scheduleKey'=>$this->submissionKey(true),
            'amount'=>old('amount'),'starts'=>old('starts',$today),'note'=>old('note'),
        ];
    }
}
