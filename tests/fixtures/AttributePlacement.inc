<?php

#[Attr] class SameLine {}

#[Attr]

class BlankLine {}

#[Attr]
class Fine
{
    #[Attr] public int $sameLine;

    #[Attr]
    public function ok(#[SensitiveParameter] string $a, int $b): void {}

    public function spaced(#[SensitiveParameter]  string $a): void {}

    public function split(
        #[SensitiveParameter] string $a,
        int $b,
    ): void {}

      #[Attr]
    public const INDENTED = 1;
}
