<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Framework\Inertia;

test('the lines of the page are sent in the language of the request', function () {
    app()->setLocale('pt_BR');

    $translations = $this->inertiaGet('/login')->json('props.translations');

    expect($translations['Log in'])->toBe('Entrar');
    expect($translations['Active sessions'])->toBe('Sessões ativas');
});
