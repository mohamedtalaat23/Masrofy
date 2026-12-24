<a class="notice" href="{{ ['balance'=>'/plan','reserve'=>'/plan','goal'=>'/goals','due'=>'/recurring','daily'=>'/transactions'][$kind] }}">
<i class="bi bi-bell" aria-hidden="true"></i>
<span>{{ \App\StudentDay::DEFAULTS[$kind][0] }}@if($subject!==null) · <bdi translate="no">{{ $subject }}</bdi>@if(in_array($kind,['due','daily','balance'])) EGP @endif @endif</span>
</a>
