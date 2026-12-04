<?php

namespace Rolfsbuss\Tests\Attributes;

use Rolfsbuss\Tests\SniffTestCase;

final class AttributePlacementTest extends SniffTestCase
{
    protected function sniff(): string
    {
        return 'Rolfsbuss.Attributes.AttributePlacement';
    }

    public function testReportsViolations(): void
    {
        $this->assertErrors(
            'AttributePlacement.inc',
            [
                3 => 1,
                5 => 1,
                12 => 1,
                17 => 1,
                20 => 1,
                24 => 1,
            ],
        );
    }

    public function testFixesViolations(): void
    {
        $this->assertFixes('AttributePlacement.inc');
    }
}
