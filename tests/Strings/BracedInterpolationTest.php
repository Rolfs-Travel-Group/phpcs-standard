<?php

namespace Rolfsbuss\Tests\Strings;

use Rolfsbuss\Tests\SniffTestCase;

final class BracedInterpolationTest extends SniffTestCase
{
    protected function sniff(): string
    {
        return 'Rolfsbuss.Strings.BracedInterpolation';
    }

    public function testReportsViolations(): void
    {
        $this->assertErrors(
            'BracedInterpolation.inc',
            [
                3 => 1,
                5 => 2,
                6 => 2,
                7 => 1,
                12 => 1,
            ],
        );
    }

    public function testFixesViolations(): void
    {
        $this->assertFixes('BracedInterpolation.inc');
    }
}
