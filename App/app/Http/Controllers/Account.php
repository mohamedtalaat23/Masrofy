<?php
namespace App\Http\Controllers;

use App\Models\{User,Category};
use App\{AccountData,StudentDay};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\{Auth,Hash,DB,Mail,Password,URL};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class Account {
    private function passwordRules(): array {
        return ['password'=>['bail','required','string','min:8','max:72',function($field,$value,$fail){
            if(strlen($value)>72 || str_contains($value,"\0")) $fail('Choose a password of at most 72 bytes without null characters.');
        }],'password_confirmation'=>'required|string|same:password'];
    }
    private function currentPassword(User $user): array {
        return ['bail','required','string',function($field,$value,$fail) use($user){
            if(!Hash::check($value,$user->password)) $fail('Check your current password.');
        }];
    }
    public function login(Request $r){
        $data=$r->validate(['email'=>'required|email','password'=>'required|string']);
        if(!Auth::attempt($data)) return redirect('/login')->withErrors(['email'=>'Email or password is incorrect.'])
            ->onlyInput('email')->with('formTarget','/login');
        $r->session()->forget('demoDay');
        $r->session()->regenerate();
        $intended=$r->session()->pull('url.intended');
        if(is_string($intended)){
            $path=parse_url($intended,PHP_URL_PATH);
            $query=parse_url($intended,PHP_URL_QUERY);
            if(is_string($path) && preg_match('~^/verify-email/\d+/[a-f0-9]{40}$~D',$path) && is_string($query)){
                return redirect($path.'?'.$query);
            }
        }
        return redirect('/');
    }
    private function saveProfile(User $user): void {
        try {
            $user->save();
        } catch(UniqueConstraintViolationException $error){
            // Another registration or profile edit may claim the email after validation.
            if(!$user->isDirty('email')) throw $error;
            throw ValidationException::withMessages(['email'=>__('validation.unique',['attribute'=>'email'])]);
        }
    }
    public function register(Request $r){
        $d=$r->validate(['name'=>'required|string|max:60','email'=>'required|email|max:255|unique:users']+$this->passwordRules());
        $d['password']=Hash::make($d['password']);
        $user=new User($d);
        $user->forceFill(['verification_required'=>true]);
        $this->saveProfile($user);
        Auth::login($user);
        $r->session()->forget('demoDay');
        $r->session()->regenerate();
        return $this->sendVerification($r,$user);
    }
    public function logout(Request $r){
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/login');
    }

    public function settings(Request $r){
        return view('settings',['page'=>'settings','today'=>StudentDay::date($r->user())]);
    }
    public function verificationNotice(Request $r){
        if(StudentDay::isSimulated($r->user()) || $r->user()->hasVerifiedEmail()) return redirect('/');
        return view('verify-email',['today'=>StudentDay::date($r->user())]);
    }
    private function mailAvailable(): bool {
        return app()->environment('local','testing') || !in_array(config('mail.default'),['log','array']);
    }
    private function sendVerification(Request $r,User $user){
        if(!$this->mailAvailable()){
            return redirect('/verify-email')->withErrors(['budget'=>'We could not send your verification email. Try again later.']);
        }
        $relative=URL::temporarySignedRoute('verification.verify',now()->addHour(),[
            'id'=>$user->id,'hash'=>sha1($user->email),
        ],absolute:false);
        $url=rtrim(config('app.url'),'/').$relative;
        $ar=$r->cookie('masrofy_lang')==='ar';
        try {
            Mail::raw($ar?"أكّد إيميل حساب مصروفي من اللينك ده خلال ٦٠ دقيقة:\n\n$url":"Verify your Masrofy email within 60 minutes by opening this link:\n\n$url",
                fn($message)=>$message->to($user->email)->subject($ar?'أكّد إيميل مصروفي':'Verify your Masrofy email'));
        } catch(\Symfony\Component\Mailer\Exception\TransportExceptionInterface $error){
            report($error);
            return redirect('/verify-email')->withErrors(['budget'=>'We could not send your verification email. Try again later.']);
        }
        $localLog=app()->environment('local') && config('mail.default')==='log';
        return redirect('/verify-email')->with('ok',$localLog
            ? 'Local demo mode. The verification link goes to the private Laravel mail log.'
            : 'Verification email sent. Check your inbox and spam folder.');
    }
    public function resend(Request $r){
        $user=$r->user();
        abort_if(StudentDay::isSimulated($user),403);
        if($user->hasVerifiedEmail()) return redirect('/settings');
        return $this->sendVerification($r,$user);
    }
    public function verify(Request $r,string $id,string $hash){
        $user=$r->user();
        abort_unless((string)$user->id===$id && !StudentDay::isSimulated($user),403);
        DB::transaction(function() use($user,$hash){
            $fresh=User::lockForUpdate()->findOrFail($user->id);
            abort_unless(hash_equals(sha1($fresh->email),$hash),403);
            if(!$fresh->hasVerifiedEmail()) $fresh->markEmailAsVerified();
        });
        return redirect('/')->with('ok','Email verified.');
    }
    public function profile(Request $r){
        try {
            $changed=DB::transaction(function() use($r){
                $user=User::lockForUpdate()->findOrFail($r->user()->id);
                $rules=['name'=>'required|string|max:60'];
                if(!StudentDay::isSimulated($user)){
                    $rules['email']=['required','email','max:255',Rule::unique('users')->ignore($user)];
                    if($r->email!==$user->email) $rules['current_password']=$this->currentPassword($user);
                }
                $data=$r->validate($rules);
                $changed=isset($data['email']) && $data['email']!==$user->email;
                if($changed){
                    Password::broker()->deleteToken($user);
                    $user->forceFill(['email_verified_at'=>null,'verification_required'=>true]);
                }
                $user->fill(collect($data)->only('name','email')->all());
                $this->saveProfile($user);
                return $changed;
            });
        } catch(ValidationException $error){
            $r->session()->flash('failedForm','profile');
            throw $error;
        }
        if($changed) return $this->sendVerification($r,$r->user()->fresh());
        return redirect('/settings')->with('ok','Profile updated.');
    }
    public function export(Request $r){
        abort_if(StudentDay::isSimulated($r->user()),403);
        try {
            $data=DB::transaction(function() use($r){
                $user=User::lockForUpdate()->findOrFail($r->user()->id);
                $r->validate(['current_password'=>$this->currentPassword($user)]);
                return AccountData::export($user);
            });
        } catch(ValidationException $error){
            $r->session()->flash('failedForm','export');
            throw $error;
        }
        return response()->json($data,200,[
            'Content-Disposition'=>'attachment; filename="masrofy-personal-data.json"',
            'Cache-Control'=>'private, no-store',
        ],JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
    public function deleteAccount(Request $r){
        abort_if(StudentDay::isSimulated($r->user()),403);
        try {
            DB::transaction(function() use($r){
                $user=User::lockForUpdate()->findOrFail($r->user()->id);
                $r->validate(['current_password'=>$this->currentPassword($user),'confirm_delete'=>'accepted']);
                AccountData::delete($user);
            });
        } catch(ValidationException $error){
            $r->session()->flash('failedForm','delete-account');
            throw $error;
        }
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/login')->with('ok','Your account and personal budget data have been deleted.');
    }
    public function password(Request $r){
        abort_if(StudentDay::isSimulated($r->user()),403);
        try {
            DB::transaction(function() use($r){
                $user=User::lockForUpdate()->findOrFail($r->user()->id);
                $r->validate(['current_password'=>$this->currentPassword($user)]+$this->passwordRules());
                $user->update(['password'=>Hash::make($r->password)]);
                Password::broker()->deleteToken($user);
                Auth::setUser($user);
            });
        } catch(ValidationException $error){
            $r->session()->flash('failedForm','security');
            throw $error;
        }
        $r->session()->regenerate();
        return redirect('/settings')->with('ok','Password updated. Sign in again on your other devices.');
    }
    public function forgot(Request $r){
        $credentials=$r->validate(['email'=>'required|email|max:255']);
        if(!$this->mailAvailable()) return redirect('/forgot-password')->withErrors(['budget'=>'Password recovery email is temporarily unavailable. Try again later.']);
        try {
            Password::sendResetLink($credentials,function(User $user,string $token){
                if(StudentDay::isSimulated($user)) return;
                // Use the configured app origin for links sent outside the current request.
                $url=rtrim(config('app.url'),'/').'/reset-password/'.$token.'?email='.rawurlencode($user->email);
                $minutes=config('auth.passwords.users.expire');
                $ar=request()->cookie('masrofy_lang')==='ar';
                Mail::raw($ar?"افتح اللينك ده خلال $minutes دقيقة عشان تغيّر كلمة سر مصروفي.\n\n$url\n\nلو ماطلبتش تغيير كلمة السر، تجاهل الإيميل ده.":"Use this link within $minutes minutes to choose a new Masrofy password.\n\n$url\n\nIf you didn't request a reset, ignore this email.",
                    fn($message)=>$message->to($user->email)->subject($ar?'غيّر كلمة سر مصروفي':'Reset your Masrofy password'));
            });
        } catch(\Symfony\Component\Mailer\Exception\TransportExceptionInterface $error){
            report($error);
        }
        $localLog=app()->environment('local') && config('mail.default')==='log';
        return redirect('/forgot-password')->with('ok',$localLog
            ? 'Local demo mode. For a registered address, the reset link goes to the private Laravel mail log. No email is sent.'
            : 'If this address belongs to an account, a reset link will be sent. Check your inbox and spam folder.');
    }
    public function resetForm(Request $r,string $token){
        $email=$r->query('email');
        return response()->view('recovery',['token'=>$token,'email'=>is_string($email)?$email:''])
            ->header('Referrer-Policy','no-referrer')->header('Cache-Control','no-store');
    }
    public function reset(Request $r){
        $data=$r->validate(['email'=>'required|email|max:255','token'=>'required|string|max:255']+$this->passwordRules());
        $status=DB::transaction(function() use($data){
            User::where('email',$data['email'])->lockForUpdate()->first();
            return Password::reset($data,function(User $user,string $password){
                $user->update(['password'=>Hash::make($password)]);
                event(new PasswordReset($user));
            });
        });
        if($status!==Password::PASSWORD_RESET){
            return redirect('/forgot-password')->withErrors(['email'=>'This link is invalid or expired. Request a new one.']);
        }
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/login')->with('ok','Your password has been reset. Sign in with your new password.');
    }

    // Give every demo visitor a separate account and a repeatable ten-day scenario.
    public function demo(Request $r){
        abort_unless(config('app.demo'),404);
        $user=DB::transaction(function(){
            $u=User::create(['name'=>'Nour Hassan','email'=>Str::uuid().'@example.invalid','password'=>Hash::make(Str::random(48))]);
            $u->forceFill(['is_demo'=>true,'demo_activity'=>now()])->save();
            $last=$u->plans()->create(['month_start'=>'2026-11-01','opening_piastres'=>350000,'reserve_piastres'=>0]);
            $plan=$u->plans()->create(['month_start'=>'2026-12-01','opening_piastres'=>200000,'reserve_piastres'=>30000,'reserve_label'=>'Campus transport']);
            foreach ([['New laptop',5000,1000],['Summer trip',4000,2400]] as [$name,$target,$saved]){
                $goal=$u->goals()->create(['name'=>$name,'target_piastres'=>$target*100]);
                $goal->contributions()->create(['monthly_plan_id'=>$last->id,'amount_piastres'=>$saved*100,
                    'contributed_on'=>'2026-11-28','submission_key'=>Str::uuid()]);
            }
            $ids=Category::whereNull('user_id')->pluck('id','name');
            foreach ([[1,'Allowance',500,'Monthly allowance'],[6,'Books',310,'Course books'],[12,'Food',260,'Groceries'],
                [17,'Shopping',185,'Study supplies'],[19,'Entertainment',160,'Movie night'],[21,'Food',85,'Campus lunch']] as [$day,$cat,$amount,$note]){
                $plan->entries()->create(['category_id'=>$ids[$cat],'amount_piastres'=>$amount*100,
                    'entry_date'=>sprintf('2026-12-%02d',$day),'note'=>$note,'submission_key'=>Str::uuid()]);
            }
            return $u;
        });
        Auth::login($user);
        $r->session()->regenerate();
        $r->session()->put('demoDay',StudentDay::DEMO_DATE);
        return redirect('/');
    }
}
