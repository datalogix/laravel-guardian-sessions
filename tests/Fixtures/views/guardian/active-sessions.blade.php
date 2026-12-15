<div>
    <x-guardian::slot place="active-sessions.top" /><x-guardian::slot place="active-sessions.before" />guardian test
    page: active-sessions
    @foreach ($sessions as $session) {{ $session['id'] }}:{{ $session['current'] ? 'current' : 'other' }} @endforeach
    <x-guardian::slot place="active-sessions.after" />
</div>
