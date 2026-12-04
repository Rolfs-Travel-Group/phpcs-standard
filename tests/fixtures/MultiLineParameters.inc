<?php

class Promoted
{
    public function __construct(private int $a, int $b) {}
}

class WithAttribute
{
    public function sensitive(#[SensitiveParameter] string $secret): void {}

    public function plain(int $a, int $b): void {}

    public function split(
        #[SensitiveParameter]
        string $secret,
    ): void {}
}

function readonlyPromoted() {}

$closure = function (#[SensitiveParameter] $x) {};
