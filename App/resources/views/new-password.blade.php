<label>New password<input @include('field',['field'=>'password']) name="password" type="password" required minlength="8" maxlength="72" placeholder="At least 8 characters" autocomplete="new-password"></label>
<label>Confirm new password<input @include('field',['field'=>'password_confirmation']) name="password_confirmation" type="password" required autocomplete="new-password"></label>
