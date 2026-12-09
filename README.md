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
