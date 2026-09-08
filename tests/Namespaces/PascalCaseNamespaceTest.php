<?php

namespace Rolfsbuss\Tests\Namespaces;

use Rolfsbuss\Tests\SniffTestCase;

final class PascalCaseNamespaceTest extends SniffTestCase
{
    protected function sniff(): string
    {
        return 'Rolfsbuss.Namespaces.PascalCaseNamespace';
    }

    public function testReportsViolations(): void
    {
        $this->assertErrors(
            'PascalCaseNamespace.inc',
            [
                5 => 1,
                7 => 1,
                9 => 1,
                11 => 1,
            ],
        );
    }

    public function testSkipsTheBaselinedPrefix(): void
    {
        $this->assertErrors(
            'PascalCaseNamespace.inc',
            [
                5 => 1,
                7 => 1,
                11 => 1,
            ],
            'pascalcase-baseline.xml',
        );
    }
}
