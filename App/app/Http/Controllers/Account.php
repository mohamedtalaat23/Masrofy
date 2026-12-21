<?php
namespace App\Http\Controllers;

use App\Models\{User,Category};
use Illuminate\Support\Facades\{Auth,Hash,DB};
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class Account {
    public function login(Request $r){
        $data=$r->validate(['email'=>'required|email','password'=>'required|string']);
        if(!Auth::attempt($data)) return back()->withErrors(['email'=>'Email or password is incorrect.'])->onlyInput('email');
        $r->session()->regenerate();
        return redirect('/');
    }
    public function register(Request $r){
        $d=$r->validate(['name'=>'required|string|max:60','email'=>'required|email|max:255|unique:users',
            'password'=>'required|string|min:8|max:72','password_confirmation'=>'required|string|same:password']);
        $d['password']=Hash::make($d['password']);
        Auth::login(User::create($d));
        $r->session()->regenerate();
        return redirect('/plan');
    }
    public function logout(Request $r){
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/login');
    }

    // Give every demo visitor a separate account and a repeatable ten-day scenario.
    public function demo(Request $r){
        abort_unless(config('app.demo'),404);
        $user=DB::transaction(function(){
            $u=User::create(['name'=>'Nour Hassan','email'=>Str::uuid().'@example.invalid','password'=>Hash::make(Str::random(48))]);
            $last=$u->plans()->create(['month_start'=>'2026-11-01','opening_piastres'=>350000,'reserve_piastres'=>0]);
            $plan=$u->plans()->create(['month_start'=>'2026-12-01','opening_piastres'=>200000,'reserve_piastres'=>30000,'reserve_label'=>'Campus transport']);
            foreach ([['New laptop',5000,1000],['Summer trip',4000,2400]] as [$name,$target,$saved]){
                $goal=$u->goals()->create(['name'=>$name,'target_piastres'=>$target*100]);
                $goal->contributions()->create(['monthly_plan_id'=>$last->id,'amount_piastres'=>$saved*100,
                    'contributed_on'=>'2026-11-28','submission_key'=>Str::uuid()]);
            }
            $ids=Category::pluck('id','name');
            foreach ([[1,'Allowance',500,'Monthly allowance'],[6,'Books',310,'Course books'],[12,'Food',260,'Groceries'],
                [17,'Shopping',185,'Study supplies'],[19,'Entertainment',160,'Movie night'],[21,'Food',85,'Campus lunch']] as [$day,$cat,$amount,$note]){
                $plan->entries()->create(['category_id'=>$ids[$cat],'amount_piastres'=>$amount*100,
                    'entry_date'=>sprintf('2026-12-%02d',$day),'note'=>$note,'submission_key'=>Str::uuid()]);
            }
            return $u;
        });
        Auth::login($user);
        $r->session()->regenerate();
        $r->session()->put('demoDay','2026-12-22');
        return redirect('/');
    }
}
