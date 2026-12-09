<?php

/**
 * "Fully multi-line" array rule, the array twin of
 * Rolfsbuss.Functions.FullyMultiLineCall.
 *
 * Trigger: the opening and closing bracket of an array literal sit on
 * different lines. Then the array must be fully expanded:
 *   - the first element starts on a new line after the opener,
 *   - every top-level element starts on its own line,
 *   - the closing bracket is the first token on its line.
 *
 * Indentation is NOT judged here; Generic.Arrays.ArrayIndent does that
 * and cleans up after this sniff's newline fixes in phpcbf's next pass.
 * Nested arrays, calls, closures, match and fn bodies are skipped
 * as opaque blobs; each nested array gets its own visit.
 */

namespace Rolfsbuss\Sniffs\Arrays;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

class FullyMultiLineArraySniff implements Sniff
{
    /**
     * @return array<int|string>
     */
    public function register()
    {
        return [T_ARRAY, T_OPEN_SHORT_ARRAY];
    }

    /**
     * @param int $stackPtr
     * @return void
     */
    public function process(File $phpcsFile, $stackPtr)
    {
        $tokens = $phpcsFile->getTokens();

        if ($tokens[$stackPtr]['code'] === T_ARRAY) {
            if (isset($tokens[$stackPtr]['parenthesis_opener'], $tokens[$stackPtr]['parenthesis_closer']) === false) {
                return;
            }
            $opener = $tokens[$stackPtr]['parenthesis_opener'];
            $closer = $tokens[$stackPtr]['parenthesis_closer'];
        } else {
            $opener = $stackPtr;
            $closer = $tokens[$stackPtr]['bracket_closer'];
        }

        if ($tokens[$opener]['line'] === $tokens[$closer]['line']) {
            return;
        }

        $first = $phpcsFile->findNext(
            Tokens::EMPTY_TOKENS,
            $opener + 1,
            $closer,
            true,
        );
        if ($first === false) {
            return;
        }

        $this->checkFirstElement($phpcsFile, $opener, $first);
        $this->checkCloser($phpcsFile, $opener, $closer);
        $this->checkOneElementPerLine($phpcsFile, $opener, $closer);
    }

    private function checkFirstElement(File $phpcsFile, int $opener, int $first): void
    {
        $tokens = $phpcsFile->getTokens();
        if ($tokens[$first]['line'] !== $tokens[$opener]['line']) {
            return;
        }
        $fix = $phpcsFile->addFixableError(
            'Multi-line array: first element must start on a new line after the opening bracket',
            $first,
            'FirstElementNotNewLine',
        );
        if ($fix === true) {
            $this->breakLineBetween($phpcsFile, $opener, $first);
        }
    }

    private function checkCloser(File $phpcsFile, int $opener, int $closer): void
    {
        $tokens = $phpcsFile->getTokens();
        $last = $phpcsFile->findPrevious(
            Tokens::EMPTY_TOKENS,
            $closer - 1,
            $opener,
            true,
        );
        if ($tokens[$last]['line'] !== $tokens[$closer]['line']) {
            return;
        }
        $fix = $phpcsFile->addFixableError(
            'Multi-line array: closing bracket must be on its own line',
            $closer,
            'CloseBracketNotNewLine',
        );
        if ($fix === true) {
            // The newline goes onto the bracket itself: Generic.Arrays.ArrayIndent fixes the same spot by changing
            // the bracket, so the two fixers change one token, phpcbf applies only one of them, and no blank line is
            // left before the bracket.
            $phpcsFile->fixer->beginChangeset();
            for ($j = $last + 1; $j < $closer; $j++) {
                if ($tokens[$j]['code'] === T_WHITESPACE) {
                    $phpcsFile->fixer->replaceToken($j, '');
                }
            }
            $phpcsFile->fixer->addNewlineBefore($closer);
            $phpcsFile->fixer->endChangeset();
        }
    }

    /**
     * Walk the top-level commas of the array; whatever follows a comma on the
     * same line is an element that should have started its own line.
     */
    private function checkOneElementPerLine(File $phpcsFile, int $opener, int $closer): void
    {
        $tokens = $phpcsFile->getTokens();
        for ($i = $opener + 1; $i < $closer; $i++) {
            $skipTo = $this->nestedBlockEnd($tokens, $i);
            if ($skipTo !== null) {
                $i = $skipTo;
                continue;
            }
            if ($tokens[$i]['code'] !== T_COMMA) {
                continue;
            }

            $next = $phpcsFile->findNext(
                Tokens::EMPTY_TOKENS,
                $i + 1,
                $closer,
                true,
            );
            if ($next === false || $tokens[$next]['line'] !== $tokens[$i]['line']) {
                continue;
            }
            $fix = $phpcsFile->addFixableError(
                'Multi-line array: each element must start on its own line',
                $next,
                'ElementNotNewLine',
            );
            if ($fix === true) {
                $this->breakLineBetween($phpcsFile, $i, $next);
            }
        }
    }

    /**
     * If token $i opens a nested block (parenthesised call, nested array,
     * closure / match / fn body, curly block), return the position of its
     * closer so the caller can jump past it; null otherwise.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function nestedBlockEnd(array $tokens, int $i): ?int
    {
        if (isset($tokens[$i]['scope_closer']) && $tokens[$i]['scope_closer'] > $i) {
            return $tokens[$i]['scope_closer'];
        }
        $code = $tokens[$i]['code'];
        if ($code === T_OPEN_PARENTHESIS && isset($tokens[$i]['parenthesis_closer'])) {
            return $tokens[$i]['parenthesis_closer'];
        }
        $bracketOpeners = [T_OPEN_SHORT_ARRAY, T_OPEN_SQUARE_BRACKET, T_OPEN_CURLY_BRACKET];
        if (in_array($code, $bracketOpeners, true) && isset($tokens[$i]['bracket_closer'])) {
            return $tokens[$i]['bracket_closer'];
        }

        return null;
    }

    /**
     * Put a line break between two tokens, replacing any whitespace in between.
     * Indentation of the new line is left to Generic.Arrays.ArrayIndent.
     */
    private function breakLineBetween(File $phpcsFile, int $before, int $after): void
    {
        $tokens = $phpcsFile->getTokens();
        $phpcsFile->fixer->beginChangeset();
        for ($j = $before + 1; $j < $after; $j++) {
            if ($tokens[$j]['code'] === T_WHITESPACE) {
                $phpcsFile->fixer->replaceToken($j, '');
            }
        }
        $phpcsFile->fixer->addNewline($before);
        $phpcsFile->fixer->endChangeset();
    }
}
