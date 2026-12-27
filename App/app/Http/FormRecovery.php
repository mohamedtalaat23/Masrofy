<?php
namespace App\Http;

use Closure;
use Illuminate\Http\{RedirectResponse,Request};
use Illuminate\Support\{MessageBag,ViewErrorBag};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

// Laravel's previous URL and flashed fields are shared by all tabs in a session.
final class FormRecovery {
    private const FIELDS = [
        'formTarget','_old_input','errors','failedForm','changeReview','reviewedShortfall','reviewEntryKey',
    ];

    public function handle(Request $request,Closure $next): Response {
        $this->restore($request);
        $response=$next($request);
        if(!$response instanceof RedirectResponse || !$request->isMethod('POST')) return $response;
        $session=$request->session();
        $target=$response->exception instanceof ValidationException
            ? ($response->exception->redirectTo ?? $this->target($request))
            : $session->get('formTarget');
        if($target===null) return $response;

        // Two rejected submissions can share a destination, such as two new expenses.
        // Only the second redirect needs a distinct URL. No draft goes in the URL.
        if($session->get('deferredForm.formTarget')===$target){
            $target.=str_contains($target,'?') ? '&recovery=2' : '?recovery=2';
        }
        $response->setTargetUrl(url($target));
        $session->flash('formTarget',$target);
        return $response;
    }

    private function target(Request $request): ?string {
        $id=BudgetInput::id($request);
        $goal=BudgetInput::id($request,'goal');
        $occurrence=BudgetInput::id($request,'occurrence');
        $token=$request->input('token');
        return match($request->path()){
            'entry','delete' => match(true){
                $request->input('source')==='calculator' => '/',
                $id!==null => '/entry?id='.$id,
                $occurrence!==null => '/entry?occurrence='.$occurrence,
                default => '/entry',
            },
            'edit-goal','delete-goal' => '/manage-goal?goal='.$goal,
            'remove-contribution' => '/manage-goal?goal='.$goal.'&gift='.$id,
            'goal','save','archive','restore' => '/goals',
            'tools/limit' => '/limits',
            'tools/schedule','tools/skip','tools/stop' => '/recurring',
            'tools/create-category','tools/rename','tools/retire','tools/reactivate' => '/categories',
            'tools/preferences' => '/alerts',
            'settings/profile','settings/password','settings/delete','settings/export' => '/settings',
            'login','register','forgot-password','plan' => '/'.$request->path(),
            'reset-password' => is_string($token) && preg_match('/^[a-zA-Z0-9_-]{1,255}$/D',$token)
                ? '/reset-password/'.$token : '/forgot-password',
            default => null,
        };
    }

    private function restore(Request $request): void {
        $session=$request->session();
        $target=$session->get('formTarget');
        $deferred=$session->get('deferredForm');
        if($target===null && !$deferred) return;
        $path=$request->isMethod('GET') ? $request->getRequestUri() : '';
        if($target===$path){
            if($deferred && $deferred['formTarget']!==$path) $session->keep('deferredForm');
            return;
        }
        // Another tab may navigate or submit before the first redirect arrives.
        // Keep just one extra set of flashed fields, even when the redirects cross.
        if($target!==null){
            $session->flash('deferredForm',$session->only(self::FIELDS));
            $session->forget(self::FIELDS);
            view()->share('errors',new ViewErrorBag());
        }
        if($deferred && $deferred['formTarget']===$path){
            foreach($deferred as $field=>$value) $session->now($field,$value);
            view()->share('errors',$session->get('errors'));
        }
    }

    public static function stale(string $target,string $message): RedirectResponse {
        return redirect($target)->withErrors(['stale'=>$message])->with('formTarget',$target);
    }

    // A second session can update a record between a rejected POST and its redirect.
    public static function checkVersion(Request $request,string $field,?string $current,string $message,bool $keepDraft=false): void {
        $old=$request->old($field);
        if($old===null || $old===$current) return;
        // Keep the form scope so a corrected contribution still opens its own history.
        if(!$keepDraft) $request->session()->forget('_old_input');
        $request->session()->forget(['changeReview','reviewedShortfall','reviewEntryKey']);
        view()->share('errors',(new ViewErrorBag())->put('default',new MessageBag(['stale'=>[$message]])));
    }
}
