# Rolfsbuss PHP_CodeSniffer standard

Sniffs for [PHP_CodeSniffer](https://github.com/PHPCSStandards/PHP_CodeSniffer) 4 that fill gaps PSR-12 and PER-2.0
leave open: fully multi-line calls and arrays, one element per line when an element is an expression, PER-2.0 attribute
placement, PascalCase namespaces and braced string interpolation. Every sniff except PascalCaseNamespace is
phpcbf-fixable.

The sniffs grew in Rolfs' internal codebase, where they run on every pull request.

## Install

```sh
composer require --dev rolfs-travel-group/phpcs-standard
```

[`dealerdirect/phpcodesniffer-composer-installer`](https://github.com/PHPCSStandards/composer-installer) registers the
standard with phpcs. Composer asks you to allow the plugin the first time.

## Use

Take the whole standard, and leave out what you don't want:

```xml
<rule ref="PSR12"/>
<rule ref="Rolfsbuss">
    <exclude name="Rolfsbuss.Formatting.ExpressionElementPerLine"/>
</rule>
```

Or pick single sniffs:

```xml
<rule ref="Rolfsbuss.Strings.BracedInterpolation"/>
<rule ref="Rolfsbuss.Attributes.AttributePlacement"/>
```

Some sniffs leave work to others, and phpcbf finishes it on its next pass:

- ExpressionElementPerLine only breaks the line after the opener; FullyMultiLineCall and FullyMultiLineArray then put
  every element on its own line.
- FullyMultiLineArray and ExpressionElementPerLine leave indentation to `Generic.Arrays.ArrayIndent` and
  `Generic.WhiteSpace.ScopeIndent` (part of PSR-12).
- MultiLineParameters splits the list; AttributePlacement then moves the parameters' attributes above them.

## Sniffs

### Rolfsbuss.Functions.FullyMultiLineCall

*Added 2026-07-07.*

A function call is either on one line or fully expanded. PSR-12's `PSR2.Methods.FunctionCallSignature` decides
"multi-line" by its arguments, so a call whose only argument is a multi-line array or closure hugging the parentheses
passes as a one-line call. This sniff extends that sniff and changes only the trigger: any line break between the
parentheses makes the call multi-line, and then every argument starts its own line and `)` starts its own line.

```php
// reported
foo([
    'a' => 1,
]);

// fixed
foo(
    [
        'a' => 1,
    ]
);
```

It reports everything `PSR2.Methods.FunctionCallSignature` does, so turn that one off when you use both:

```xml
<rule ref="PSR2.Methods.FunctionCallSignature">
    <severity>0</severity>
</rule>
```

### Rolfsbuss.Namespaces.PascalCaseNamespace

*Added 2026-09-08.*

Every namespace segment is PascalCase. PSR-1, PSR-12 and PER-2.0 only require StudlyCaps for class names, so
`namespace App\models` passes them all.

Existing lowercase namespaces can be grandfathered with a baseline file: one namespace per line, `#` starts a comment.
The longest listed prefix of a namespace is skipped and only the segments after it are judged, so with `App\Jobs\pweb`
listed, `App\Jobs\pweb\Foo` passes and `App\Jobs\pweb\foo` is reported for `foo` alone. A relative path is resolved
against the directory phpcs runs in.

```xml
<rule ref="Rolfsbuss.Namespaces.PascalCaseNamespace">
    <properties>
        <property name="baselineFile" value="phpcs-namespace-baseline.txt"/>
    </properties>
</rule>
```

Not fixable: renaming a namespace means moving files and updating imports.

### Rolfsbuss.Arrays.FullyMultiLineArray

*Added 2026-09-11.*

The array twin of FullyMultiLineCall. An array literal, `[]` or `array()`, is either on one line or fully expanded: once
the brackets are on different lines, the first element starts on a new line, every element starts its own line and the
closing bracket starts its own line. Nested arrays, calls and closures are judged on their own.

```php
// reported
$a = [1,
    2, 3];

// fixed, together with Generic.Arrays.ArrayIndent and Generic.WhiteSpace.ScopeIndent
$a = [
    1,
    2,
    3
];
```

### Rolfsbuss.Strings.BracedInterpolation

*Added 2026-09-19.*

A variable in a double-quoted string or heredoc is wrapped in braces: `"trips/{$id}.pdf"`, not `"trips/$id.pdf"`. The
braces show where the variable ends next to `.`, `/`, `->` and `[`. In the simple syntax a bare array key is a string,
so the fixer quotes it: `"$row[name]"` becomes `"{$row['name']}"`. It braces only what PHP takes as the variable:
`"$user->name->first"` becomes `"{$user->name}->first"`.

```php
// reported
$path = "trips/$id/$file[name]";

// fixed
$path = "trips/{$id}/{$file['name']}";
```

### Rolfsbuss.Attributes.AttributePlacement

*Added 2026-12-04.*

Attributes sit where [PER-2.0 §12.2](https://www.php-fig.org/per/coding-style/#122-attribute-placement) puts them:

- On a class, interface, trait, enum, enum case, function, method, constant or property, the attributes start their own
  line, indented like the declaration, with no blank line before it.
- On a parameter in a one-line parameter list, the attribute stays on the parameter's line, one space before it.
- On a parameter in a split parameter list, the attributes start their own line above the parameter.

Slevomat's `AttributeAndTargetSpacing` has one setting for every target, so it can't express this. Closures, arrow
functions and anonymous classes are left alone, and so is the layout of several attributes on one target.

```php
// reported
#[Entity] class User
{
    #[Column]   public int $id;
}

// fixed
#[Entity]
class User
{
    #[Column]
    public int $id;
}
```

### Rolfsbuss.Functions.MultiLineParameters

*Added 2026-12-04.*

A function or method with an attribute on a parameter, or with a promoted constructor property (`public`,
`protected`, `private`, `readonly`, or a set-visibility such as `private(set)`), has one parameter per line. On one
line those prefixes run together with the next parameter. PER-2.0 allows both forms; this sniff picks the split one.
The fixer indents the parameters four spaces deeper than the declaration and adds a trailing comma.

```php
// reported
public function __construct(private Clock $clock, int $retries) {}

// fixed (PSR-12 then puts the empty body's `}` on its own line)
public function __construct(
    private Clock $clock,
    int $retries,
) {}
```

### Rolfsbuss.Formatting.ExpressionElementPerLine

*Added 2026-12-05.*

A one-line array or call that has an element which is an expression is split, one element per line, even when it fits
on the line. A reader has to parse an expression to find where the next element starts.

A *term* is fine on a shared line: a literal, a variable, a constant or class constant, an array literal, a property,
static property or offset fetch, a call without arguments, a first-class callable (`trim(...)`), `new X` without
arguments, and chains of these (`$this->repo->find()->id`). Named-argument labels, `...` and `&` are looked through.
Everything else is an expression: a call with arguments, any operator (also casts, `!`, `??` and `?:`), a closure or
arrow function, `match`, `clone`.

```php
// reported
$json = json_encode(array_map($mapper, $rows), JSON_THROW_ON_ERROR);

// fixed (FullyMultiLineCall and the indent sniffs finish it); the inner call has only terms, so it stays on one line
$json = json_encode(
    array_map($mapper, $rows),
    JSON_THROW_ON_ERROR,
);
```

## Develop

```sh
composer install
vendor/bin/phpunit   # each sniff against its fixture in tests/fixtures/
vendor/bin/phpcs     # this package's own code, with PSR-12 and this standard
```

A test runs phpcs and phpcbf on one sniff and a fixture: the errors per line must match, and phpcbf must produce the
fixture's `.fixed` file exactly.

## License

[MIT](LICENSE)
