<?php

/**
 * Attributes sit where PER-2.0 §12.2 puts them.
 *
 * - Classes, interfaces, traits, enums, enum cases, functions, methods, constants and properties: the attributes
 *   start their own line and the structure starts the line after them, with no blank line between.
 * - A parameter in a parameter list on one line: the attribute stays on the parameter's line, one space before it.
 * - A parameter in a parameter list split over several lines: the attributes start their own line, and the
 *   parameter starts the line after them at the same indentation. Promoted constructor properties are parameters.
 *
 * Closures, arrow functions and anonymous classes are not named by §12.2 and are left alone. So are a comment
 * between an attribute and its target, and how several attributes before one target are laid out (§12.3).
 * All violations are phpcbf-fixable.
 */

namespace Rolfsbuss\Sniffs\Attributes;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

class AttributePlacementSniff implements Sniff
{
    /**
     * @return list<int|string>
     */
    public function register(): array
    {
        return [T_ATTRIBUTE];
    }

    /**
     * @param int $stackPtr
     */
    public function process(File $phpcsFile, $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $previous = $phpcsFile->findPrevious(
            T_WHITESPACE,
            $stackPtr - 1,
            null,
            true,
        );
        if ($previous !== false && $tokens[$previous]['code'] === T_ATTRIBUTE_END) {
            return; // not the first attribute before its target: the first one judges the whole run
        }

        $lastCloser = $this->lastCloserOfRun($phpcsFile, $stackPtr);
        $target = $phpcsFile->findNext(
            T_WHITESPACE,
            $lastCloser + 1,
            null,
            true,
        );
        if ($target === false || isset(Tokens::$commentTokens[$tokens[$target]['code']])) {
            return;
        }

        $parameterList = $this->parameterListOpener($phpcsFile, $stackPtr);
        if ($parameterList !== null) {
            $closer = $tokens[$parameterList]['parenthesis_closer'];
            if ($tokens[$parameterList]['line'] === $tokens[$closer]['line']) {
                $this->sameLineAsTarget($phpcsFile, $lastCloser, $target);
            } else {
                $this->ownLineAboveTarget(
                    $phpcsFile,
                    $stackPtr,
                    $lastCloser,
                    $target,
                    'Parameter',
                );
            }

            return;
        }

        if ($this->isNamedStructure($phpcsFile, $stackPtr, $target)) {
            $this->ownLineAboveTarget(
                $phpcsFile,
                $stackPtr,
                $lastCloser,
                $target,
                'Declaration',
            );
        }
    }

    /** The closing `]` of the last attribute in the run that starts at $opener. */
    private function lastCloserOfRun(File $phpcsFile, int $opener): int
    {
        $tokens = $phpcsFile->getTokens();
        $closer = $tokens[$opener]['attribute_closer'];
        while (true) {
            $next = $phpcsFile->findNext(
                T_WHITESPACE,
                $closer + 1,
                null,
                true,
            );
            if ($next === false || $tokens[$next]['code'] !== T_ATTRIBUTE) {
                return $closer;
            }
            $closer = $tokens[$next]['attribute_closer'];
        }
    }

    /** The `(` of the function, method, closure or arrow function parameter list the attribute is in, if any. */
    private function parameterListOpener(File $phpcsFile, int $stackPtr): ?int
    {
        $tokens = $phpcsFile->getTokens();
        $nested = $tokens[$stackPtr]['nested_parenthesis'] ?? [];
        if ($nested === []) {
            return null;
        }
        $opener = array_key_last($nested);
        $owner = $tokens[$opener]['parenthesis_owner'] ?? null;
        if ($owner === null || !in_array($tokens[$owner]['code'], [T_FUNCTION, T_CLOSURE, T_FN], true)) {
            return null;
        }

        return $opener;
    }

    /** A class-like, enum case, function, method, constant or property: not a closure, arrow function or `new class`. */
    private function isNamedStructure(File $phpcsFile, int $stackPtr, int $target): bool
    {
        $tokens = $phpcsFile->getTokens();
        $before = $phpcsFile->findPrevious(
            T_WHITESPACE,
            $stackPtr - 1,
            null,
            true,
        );
        if ($before !== false && $tokens[$before]['code'] === T_NEW) {
            return false;
        }
        $structure = $target;
        while (in_array($tokens[$structure]['code'], [T_STATIC, T_WHITESPACE], true)) {
            $structure++;
        }

        return !in_array($tokens[$structure]['code'], [T_CLOSURE, T_FN, T_ANON_CLASS], true);
    }

    /** A parameter in a one-line list: `#[Attribute] Type $name`, one space between. */
    private function sameLineAsTarget(File $phpcsFile, int $lastCloser, int $target): void
    {
        $tokens = $phpcsFile->getTokens();
        if ($target === $lastCloser + 2 && $tokens[$lastCloser + 1]['content'] === ' ') {
            return;
        }
        $fix = $phpcsFile->addFixableError(
            'In a parameter list on one line, an attribute is followed by exactly one space and the parameter (PER-2.0 §12.2)',
            $lastCloser,
            'ParameterInline',
        );
        if ($fix) {
            $this->replaceBetween(
                $phpcsFile,
                $lastCloser,
                $target,
                ' ',
            );
        }
    }

    /** The attributes start their own line; the target starts the next line at the same indentation. */
    private function ownLineAboveTarget(File $phpcsFile, int $opener, int $lastCloser, int $target, string $kind): void
    {
        $where = $kind === 'Parameter' ? 'in a parameter list split over several lines' : 'before a declaration';

        $firstOnLine = $phpcsFile->findFirstOnLine(T_WHITESPACE, $opener, true);
        if ($firstOnLine !== $opener) {
            $fix = $phpcsFile->addFixableError(
                'An attribute %s starts its own line (PER-2.0 §12.2)',
                $opener,
                $kind . 'AttributeNotOnOwnLine',
                [$where],
            );
            if ($fix) {
                $previous = $phpcsFile->findPrevious(
                    T_WHITESPACE,
                    $opener - 1,
                    null,
                    true,
                );
                $this->replaceBetween(
                    $phpcsFile,
                    $previous,
                    $opener,
                    $phpcsFile->eolChar . $this->indentOf($phpcsFile, $previous),
                );
            }

            return; // the target is judged on the next pass, from the attribute's new line
        }

        $this->targetOnNextLine(
            $phpcsFile,
            $opener,
            $lastCloser,
            $target,
            $kind,
            $where,
        );
    }

    /** The attributes start their line: the target starts the next one, indented as they are. */
    private function targetOnNextLine(
        File $phpcsFile,
        int $opener,
        int $lastCloser,
        int $target,
        string $kind,
        string $where,
    ): void {
        $tokens = $phpcsFile->getTokens();
        $indent = $this->indentOf($phpcsFile, $opener);
        $closerLine = $tokens[$lastCloser]['line'];
        $targetLine = $tokens[$target]['line'];
        if ($targetLine === $closerLine) {
            $fix = $phpcsFile->addFixableError(
                'An attribute %s goes on its own line above what it describes (PER-2.0 §12.2)',
                $opener,
                $kind . 'SameLine',
                [$where],
            );
            if ($fix) {
                $this->replaceBetween(
                    $phpcsFile,
                    $lastCloser,
                    $target,
                    $phpcsFile->eolChar . $indent,
                );
            }

            return;
        }

        if ($targetLine !== $closerLine + 1) {
            $fix = $phpcsFile->addFixableError(
                'No blank line between an attribute and what it describes (PER-2.0 §12.2)',
                $opener,
                $kind . 'BlankLine',
            );
            if ($fix) {
                $this->replaceBetween(
                    $phpcsFile,
                    $lastCloser,
                    $target,
                    $phpcsFile->eolChar . $indent,
                );
            }

            return;
        }

        $targetIndent = $this->indentOf($phpcsFile, $target);
        if ($targetIndent !== $indent) {
            $fix = $phpcsFile->addFixableError(
                'An attribute is indented the same as what it describes (PER-2.0 §12.2)',
                $opener,
                $kind . 'Indent',
            );
            if ($fix) {
                // The target's indentation is PSR-12's to judge; the attribute follows it.
                if ($indent === '') {
                    $phpcsFile->fixer->addContentBefore($opener, $targetIndent);
                } else {
                    $phpcsFile->fixer->replaceToken(
                        $opener - 1,
                        $targetIndent,
                    );
                }
            }
        }
    }

    /** The whitespace that starts the line $stackPtr is on. */
    private function indentOf(File $phpcsFile, int $stackPtr): string
    {
        $tokens = $phpcsFile->getTokens();
        $first = $stackPtr;
        while ($first > 0 && $tokens[$first - 1]['line'] === $tokens[$stackPtr]['line']) {
            $first--;
        }
        if ($tokens[$first]['code'] !== T_WHITESPACE || $first === $stackPtr) {
            return '';
        }

        return $tokens[$first]['content'];
    }

    /** Replaces everything strictly between $from and $to (whitespace only) with $content. */
    private function replaceBetween(File $phpcsFile, int $from, int $to, string $content): void
    {
        $phpcsFile->fixer->beginChangeset();
        if ($to === $from + 1) {
            $phpcsFile->fixer->addContent($from, $content);
        } else {
            $phpcsFile->fixer->replaceToken(
                $from + 1,
                $content,
            );
            for ($i = $from + 2; $i < $to; $i++) {
                $phpcsFile->fixer->replaceToken($i, '');
            }
        }
        $phpcsFile->fixer->endChangeset();
    }
}
