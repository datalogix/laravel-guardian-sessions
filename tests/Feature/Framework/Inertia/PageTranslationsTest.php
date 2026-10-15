<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Framework\Inertia;

use PHPUnit\Framework\Attributes\Group;

#[Group('inertia')]
class PageTranslationsTest extends InertiaTestCase
{
    public function test_the_lines_of_the_page_are_sent_in_the_language_of_the_request(): void
    {
        app()->setLocale('pt_BR');

        $translations = $this->inertiaGet('/login')->json('props.translations');

        $this->assertSame('Entrar', $translations['Sign in']);
        $this->assertSame('Sessões ativas', $translations['Active sessions']);
    }
}
