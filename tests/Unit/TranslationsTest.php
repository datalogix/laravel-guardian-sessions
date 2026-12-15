<?php

namespace Datalogix\GuardianSessions\Tests\Unit;

use Datalogix\Guardian\Testing\Concerns\ChecksPageTranslations;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    use ChecksPageTranslations;

    protected static function packagePath(): string
    {
        return dirname(__DIR__, 2);
    }

    protected static function knownPageLines(): array
    {
        return ['Log out other sessions'];
    }

    protected static function knownViewLines(): array
    {
        return ['Log out other sessions'];
    }

    protected static function knownPhpLines(): array
    {
        return ['Other sessions were logged out', 'The sessions were logged out.'];
    }
}
