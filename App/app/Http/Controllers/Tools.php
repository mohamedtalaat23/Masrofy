<?php
namespace App\Http\Controllers;
use App\{StudentDay,BudgetCalculator};
use App\Http\{BudgetInput,FormRecovery};
use App\Models\{User,Category};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Tools {
    private const STALE_CATEGORY='This category changed. Review the latest categories and try again.';
    public function show(Request $r,string $page){
        $user=$r->user();
        $today=StudentDay::date($user);
        $categories=Category::available($user->id)->get();
        $data=compact('page','today','categories');
        if($page==='recurring'){
            $data['pending']=StudentDay::pending($user)->orderBy('due')->get();
            $data['schedules']=DB::table('schedules as s')->join('categories as c','c.id','=','s.category_id')
                ->where('s.user_id',$user->id)->whereNotNull('s.next_due')->orderBy('s.next_due')
                ->get(['s.id','s.next_due','s.frequency','s.note','s.amount','c.name','c.kind','c.user_id as owner']);
        } elseif($page==='alerts'){
            $data['preferences']=StudentDay::preferences($user);
            $data['alerts']=DB::table('alerts')->where('user_id',$user->id)->latest('id')->paginate(20);
        } else {
            $data['custom']=Category::where('user_id',$user->id)->orderBy('retired')->orderBy('name')->get();
            if($r->old('category_version')!==null){
                $category=$data['custom']->firstWhere('id',$r->old('id'));
                FormRecovery::checkVersion($r,'category_version',$category?->version(),self::STALE_CATEGORY);
            }
            $data['linked']=DB::table('schedules as s')->where('s.user_id',$user->id)
                ->where(fn($q)=>$q->whereNotNull('s.next_due')->orWhereExists(fn($o)=>$o->from('occurrences')->whereColumn('schedule_id','s.id')->where('status','pending')))
                ->pluck('category_id');
        }
        return view($page,$data);
    }
    public function write(Request $r,string $task){
        return DB::transaction(function() use($r,$task){
            $user=User::lockForUpdate()->findOrFail($r->user()->id);
            $today=StudentDay::date($user)->toDateString();
            $available=fn()=>Category::available($user->id);
            $owned=fn()=>DB::table('schedules')->where('user_id',$user->id);
            $fail=fn($message)=>throw ValidationException::withMessages(['budget'=>$message]);
            if($task==='limit'){
                $r->validate(['month'=>'required|date_format:Y-m-01','category'=>'required|integer']);
                try {
                    $r->validate(['amount'=>BudgetInput::MONEY]);
                } catch(ValidationException $error){
                    $r->session()->flash('failedForm','limit-'.$r->integer('category'));
                    throw $error;
                }
                if($r->month!==StudentDay::date($user)->format('Y-m-01')) $fail('The month changed. Review your category limits.');
                $plan=$user->plans()->where('month_start',$r->month)->firstOrFail();
                $category=Category::where(fn($q)=>$q->whereNull('user_id')->orWhere('user_id',$user->id))
                    ->where('kind','expense')->findOrFail($r->integer('category'));
                $amount=BudgetCalculator::piastres($r->amount);
                if($amount && $category->retired) $fail('Restore this category before setting a limit.');
                $key=['monthly_plan_id'=>$plan->id,'category_id'=>$category->id];
                $limit=DB::table('category_limits')->where($key);
                $current=(int)$limit->value('amount_piastres');
                // An exact retry is harmless. Older forms did not send the displayed limit.
                if($amount!==$current){
                    if($r->has('prior_limit') && !in_array($r->input('prior_limit'),[$current,(string)$current],true)){
                        return FormRecovery::stale('/limits','This category limit changed. Review the latest amount and try again.');
                    }
                    if(!$amount) $limit->delete();
                    elseif($current) $limit->update(['amount_piastres'=>$amount]);
                    else DB::table('category_limits')->insert($key+['amount_piastres'=>$amount]);
                }
                return redirect('/limits')->with('ok','Category limit updated.');
            }
            if($task==='preferences'){
                $prefs=[];
                foreach(StudentDay::DEFAULTS as $key=>[$name,$default,$max]){
                    $r->validate(["levels.$key"=>"required|integer|min:0|max:$max"]);
                    $prefs[$key]=['enabled'=>$r->boolean("enabled.$key"),'value'=>(int)$r->input("levels.$key")];
                }
                $user->forceFill(['alert_preferences'=>$prefs])->save();
                return redirect('/alerts')->with('ok','Alert settings saved.');
            }
            if($task==='read'){
                DB::table('alerts')->where('user_id',$user->id)->update(['seen'=>true]);
                return redirect('/alerts');
            }
            if($task==='schedule'){
                $r->validate(['key'=>'required|uuid']);
                $key=strtolower($r->key);
                // Check before validating dates and categories: a submitted schedule
                // may have advanced, changed category, or stopped since the first POST.
                if($owned()->where('submission_key',$key)->exists()){
                    return redirect('/recurring')->with('ok','Schedule added.');
                }
                $r->validate(['amount'=>BudgetInput::MONEY,
                    'starts'=>['required','date_format:Y-m-d','after_or_equal:'.$today,'before:9998-01-01'],
                    'frequency'=>'required|in:daily,weekly,monthly,yearly','note'=>'nullable|string|max:120','category'=>'required|integer']);
                $amount=BudgetCalculator::piastres($r->amount);
                if(!$amount) $fail('Enter an amount greater than zero.');
                $cat=$available()->find($r->integer('category'));
                if(!$cat) throw ValidationException::withMessages(['category'=>'Choose an active category for this schedule.']);
                DB::table('schedules')->insert(['user_id'=>$user->id,'category_id'=>$cat->id,'amount'=>$amount,
                    'note'=>$r->note,'starts'=>$r->starts,'next_due'=>$r->starts,'frequency'=>$r->frequency,'submission_key'=>$key]);
                return redirect('/recurring')->with('ok','Schedule added.');
            }
            $id=BudgetInput::id($r);
            if($task!=='create-category' && $id===null) abort(404);
            if($task==='stop'){
                $schedule=$owned()->find($id)??abort(404);
                $owned()->where('id',$schedule->id)->update(['next_due'=>null]);
                return redirect('/recurring')->with('ok','Schedule stopped. Pending entries are still available.');
            }
            if($task==='skip'){
                $status=DB::table('occurrences')->where('id',$id)->where('due','<=',$today)
                    ->whereIn('schedule_id',$owned()->select('id'))->value('status')??abort(404);
                if($status!=='pending') return FormRecovery::stale('/recurring','This entry is no longer pending.');
                DB::table('occurrences')->where('id',$id)->update(['status'=>'skipped']);
                return redirect('/recurring')->with('ok','Entry skipped.');
            }
            $category=$task==='create-category' ? new Category :
                Category::where('user_id',$user->id)->findOrFail($id);
            if($category->exists && ($r->input('category_version')!==$category->version()
                || (bool)$category->retired!==($task==='reactivate'))){
                return FormRecovery::stale('/categories',self::STALE_CATEGORY);
            }
            if($task==='retire'){
                $affected=$owned()->where('category_id',$category->id)
                    ->where(fn($q)=>$q->whereNotNull('next_due')->orWhereExists(fn($o)=>$o->from('occurrences')->whereColumn('schedule_id','schedules.id')->where('status','pending')));
                if($affected->exists()){
                    $replacementId=BudgetInput::id($r,'replacement');
                    $replacement=$available()->where('kind',$category->kind)->where('id','!=',$category->id)->find($replacementId);
                    if(!$replacement) $fail('Choose an active replacement of the same type before archiving.');
                    $affected->update(['category_id'=>$replacement->id]);
                }
                $category->retired=true;
            } else {
                if($task==='create-category'){
                    $r->validate(['kind'=>'required|in:income,expense']);
                    $category->user_id=$user->id;
                    $category->kind=$r->kind;
                }
                try {
                    if($task!=='reactivate'){
                        $r->validate(['name'=>'required|string|max:40']);
                        $category->name=$r->name;
                    }
                    if(Category::where(fn($q)=>$q->whereNull('user_id')->orWhere('user_id',$user->id))
                        ->where('kind',$category->kind)->whereRaw('lower(name)=lower(?)',[$category->name])->where('id','!=',$category->id??0)->exists()){
                        $field=$task==='rename'?'name':'budget';
                        throw ValidationException::withMessages([$field=>'This category already exists. Check archived categories too.']);
                    }
                } catch(ValidationException $error){
                    if($task==='rename') $r->session()->flash('failedForm','rename-'.$category->id);
                    throw $error;
                }
                if($task==='reactivate') $category->retired=false;
            }
            $category->save();
            return redirect('/categories')->with('ok','Categories updated.');
        });
    }
}
