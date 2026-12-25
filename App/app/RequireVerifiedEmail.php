<?php
namespace App;

final class RequireVerifiedEmail {
    public function handle($request, $next) {
        $user=$request->user();
        if($user->verification_required && !$user->hasVerifiedEmail()){
            return redirect('/verify-email');
        }
        return $next($request);
    }
}
