@php
    $id=($scope??'') ? $scope.'-'.$field : ($field==='category'?'kind':$field);
    $invalid=($scope??null)===session('failedForm') && $errors->has($field);
    $description=trim(($hint??'').($invalid?' error-'.$id:''));
@endphp
id="{{ $id }}" @if($invalid) aria-invalid="true" @endif @if($description) aria-describedby="{{ $description }}" @endif
