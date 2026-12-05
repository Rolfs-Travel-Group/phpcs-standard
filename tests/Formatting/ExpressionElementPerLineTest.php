<?php

namespace Rolfsbuss\Tests\Formatting;

use Rolfsbuss\Tests\SniffTestCase;

final class ExpressionElementPerLineTest extends SniffTestCase
{
    protected function sniff(): string
    {
        return 'Rolfsbuss.Formatting.ExpressionElementPerLine';
    }

    public function testReportsViolations(): void
    {
        $this->assertErrors(
            'ExpressionElementPerLine.inc',
            [
                4 => 1,
                5 => 1,
                12 => 1,
            ],
        );
    }

    public function testFixesViolations(): void
    {
        $this->assertFixes('ExpressionElementPerLine.inc');
    }
}
