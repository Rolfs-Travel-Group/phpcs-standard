<?php

namespace Rolfsbuss\Tests\Functions;

use Rolfsbuss\Tests\SniffTestCase;

final class MultiLineParametersTest extends SniffTestCase
{
    protected function sniff(): string
    {
        return 'Rolfsbuss.Functions.MultiLineParameters';
    }

    public function testReportsViolations(): void
    {
        $this->assertErrors(
            'MultiLineParameters.inc',
            [
                5 => 1,
                10 => 1,
            ],
        );
    }

    public function testFixesViolations(): void
    {
        $this->assertFixes('MultiLineParameters.inc');
    }
}
