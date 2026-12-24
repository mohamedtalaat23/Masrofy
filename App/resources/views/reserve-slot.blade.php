<div class="tool-row extra-slot">
<label>Reserve name<input name="slots[{{ $key }}][name]" maxlength="40" required value="{{ $slot['name']??'' }}"></label>
<label>Amount (EGP)<input name="slots[{{ $key }}][amount]" type="number" min=".01" max="99999999.99" step=".01" required value="{{ $slot['amount']??'' }}"></label>
<button type="button" data-remove-slot class="plain text-danger">Remove reserve</button>
</div>
