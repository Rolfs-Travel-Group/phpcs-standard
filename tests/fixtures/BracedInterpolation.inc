<?php

$a = "trips/$tripId.pdf";
$b = "trips/{$tripId}.pdf";
$c = "$first $last";
$d = "$row[name] and $row[0]";
$e = "$user->name->first";
$f = "price: \$amount";
$g = "$$name";
$h = 'single $quoted';
$i = <<<TXT
    Hello $name, see {$link}.
    TXT;
$j = <<<'TXT'
    Nowdoc $name
    TXT;
