<?php

namespace Tests\Unit;

use App\Support\PersonName;
use PHPUnit\Framework\TestCase;

class PersonNameTest extends TestCase
{
    public function test_splits_filipino_names(): void
    {
        $this->assertSame(['Juan', null, 'dela Cruz', null, false], PersonName::split('Juan dela Cruz'));
        $this->assertSame(['Maria', 'Cristina', 'de los Santos', null, false], PersonName::split('Maria Cristina de los Santos'));
        $this->assertSame(['Jose', 'Protasio', 'Rizal', 'Jr.', false], PersonName::split('Jose Protasio Rizal Jr'));
        $this->assertSame(['Ana', 'Marie', 'Reyes', 'III', false], PersonName::split('Reyes, Ana Marie III'));
    }

    public function test_flags_guesses_for_review(): void
    {
        $this->assertTrue(PersonName::split('Maria Cristina Santos Reyes')[4]);
        $this->assertTrue(PersonName::split('Cher')[4]);
    }

    public function test_formats(): void
    {
        $n = ['Juan Miguel', 'dela Paz', 'dela Cruz', 'Jr.'];
        $this->assertSame('Juan Miguel dela Paz dela Cruz Jr.', PersonName::format(...$n));
        $this->assertSame('dela Cruz, Juan Miguel P. Jr.', PersonName::format(...[...$n, 'last_first_mi']));
        $this->assertSame('DELA CRUZ, JUAN MIGUEL DELA PAZ JR.', PersonName::format(...[...$n, 'last_first_caps']));
        $this->assertSame('Juan Miguel P. dela Cruz Jr.', PersonName::format(...[...$n, 'first_mi_last']));
        $this->assertSame('Ana Reyes', PersonName::format('Ana', null, 'Reyes', null));
    }
}
