@if($errors->any())
<div class="alert alert-danger" role="alert" tabindex="-1">
@foreach($errors->getMessages() as $field=>$messages)
@php
    $scope=session('failedForm');
    $target=$scope ? $scope.'-'.$field : ($field==='category'?'kind':$field);
    $linked=!in_array($field,['budget','key','month','stale']) && !($scope==='preview' && $field==='date');
@endphp
@if($linked)
<div><a data-error id="error-{{ $target }}" href="#{{ $target }}">{{ implode(' ',$messages) }}</a></div>
@else
<div>{{ implode(' ',$messages) }}</div>
@endif
@endforeach
</div>
@endif
