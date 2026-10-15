<div>guardian test page: active-sessions @foreach ($sessions as $session){{ $session['id'] }}:{{ $session['current'] ? 'current' : 'other' }} @endforeach</div>
