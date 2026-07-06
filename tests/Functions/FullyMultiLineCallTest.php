<?php

namespace Rolfsbuss\Tests\Functions;

use Rolfsbuss\Tests\SniffTestCase;

final class FullyMultiLineCallTest extends SniffTestCase
{
    protected function sniff(): string
    {
        return 'Rolfsbuss.Functions.FullyMultiLineCall';
    }

    public function testReportsViolations(): void
    {
        $this->assertErrors(
            'FullyMultiLineCall.inc',
            [
                8 => 1,
                10 => 1,
                11 => 1,
                12 => 2,
            ],
        );
    }

    public function testFixesViolations(): void
    {
        $this->assertFixes('FullyMultiLineCall.inc');
    }
}
