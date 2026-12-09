<?php

namespace Rolfsbuss\Tests\Arrays;

use Rolfsbuss\Tests\SniffTestCase;

final class FullyMultiLineArrayTest extends SniffTestCase
{
    protected function sniff(): string
    {
        return 'Rolfsbuss.Arrays.FullyMultiLineArray';
    }

    public function testReportsViolations(): void
    {
        $this->assertErrors(
            'FullyMultiLineArray.inc',
            [
                8 => 1,
                12 => 1,
                16 => 1,
                21 => 1,
                22 => 1,
            ],
        );
    }

    public function testFixesViolations(): void
    {
        $this->assertFixes('FullyMultiLineArray.inc');
    }

    public function testFixesAlongsideArrayIndentWithoutABlankLine(): void
    {
        $this->assertFixes(
            'FullyMultiLineArrayWithIndent.inc',
            'array-indent.xml',
            [
                'Generic.Arrays.ArrayIndent',
                'Generic.WhiteSpace.ScopeIndent',
            ],
        );
    }
}
