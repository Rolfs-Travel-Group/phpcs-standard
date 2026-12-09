<?php

/**
 * An array or a call with an element that is an expression has one element per line, even when it fits on one line.
 * The reader has to parse an expression to find where the next element starts, and
 * one per line puts each element where it can be read on its own.
 *
 * An element is a single term when it is a literal (also a negative number or an interpolated string), a variable,
 * a constant or class constant, an array literal, a property, static property or offset fetch whose offset is itself
 * a term, a call without arguments, a first-class callable (`trim(...)`), or `new X` without arguments, and chains of
 * those (`$this->repo->find()->id`). A named-argument label, a spread `...`, a by-reference `&` and an array key are
 * looked through. Everything else is an expression: a call with arguments, an operator (also a cast, `!`, `??` and
 * the ternary), a closure or arrow function, `match`, `clone`.
 *
 * Only a one-line array or call is judged: one that is already split belongs to FullyMultiLineCall and
 * FullyMultiLineArray. Those two also do most of the fixing: this sniff breaks the line after the opener and before
 * the closer and adds a trailing comma, and on phpcbf's next pass they put every element on its own line and the
 * indent sniffs indent them.
 */

namespace Rolfsbuss\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

class ExpressionElementPerLineSniff implements Sniff
{
    /** The tokens a callee can end with, right before the call's `(`. */
    private const CALLEE_ENDS = [
        T_CLOSE_PARENTHESIS,
        T_CLOSE_SQUARE_BRACKET,
        T_NAME_FULLY_QUALIFIED,
        T_NAME_QUALIFIED,
        T_NAME_RELATIVE,
        T_PARENT,
        T_SELF,
        T_STATIC,
        T_STRING,
        T_VARIABLE,
    ];

    /** The tokens that start a chain: a variable, a name, or `self` / `static` / `parent`. */
    private const CHAIN_STARTS = [
        T_NAME_FULLY_QUALIFIED,
        T_NAME_QUALIFIED,
        T_NAME_RELATIVE,
        T_PARENT,
        T_SELF,
        T_STATIC,
        T_STRING,
        T_VARIABLE,
    ];

    private const LITERALS = [
        T_CLASS_C,
        T_CONSTANT_ENCAPSED_STRING,
        T_DIR,
        T_DNUMBER,
        T_FALSE,
        T_FILE,
        T_FUNC_C,
        T_LINE,
        T_LNUMBER,
        T_METHOD_C,
        T_NS_C,
        T_NULL,
        T_TRAIT_C,
        T_TRUE,
    ];

    /**
     * @return list<int|string>
     */
    public function register(): array
    {
        return [
            T_OPEN_PARENTHESIS,
            T_OPEN_SHORT_ARRAY,
            T_ARRAY,
        ];
    }

    /**
     * @param int $stackPtr
     */
    public function process(File $phpcsFile, $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $bounds = $this->bounds($phpcsFile, $stackPtr);
        if ($bounds === null) {
            return;
        }
        [$opener, $closer] = $bounds;
        if ($tokens[$opener]['line'] !== $tokens[$closer]['line']) {
            return;
        }

        $elements = $this->elements($phpcsFile, $opener, $closer);
        if (count($elements) === 1 && $elements[0][0] === $elements[0][1] && $tokens[$elements[0][0]]['code'] === T_ELLIPSIS) {
            // A first-class callable, `trim(...)`, has no arguments.
            return;
        }
        $expression = null;
        foreach ($elements as [$start, $end]) {
            if (!$this->isTermElement($phpcsFile, $start, $end)) {
                $expression = $start;
                break;
            }
        }
        if ($expression === null) {
            return;
        }

        $kind = $tokens[$stackPtr]['code'] === T_OPEN_PARENTHESIS ? 'A call' : 'An array';
        $fix = $phpcsFile->addFixableError(
            '%s with an element that is an expression has one element per line',
            $opener,
            'Expression',
            [$kind],
        );
        if (!$fix) {
            return;
        }

        $last = $phpcsFile->findPrevious(
            Tokens::EMPTY_TOKENS,
            $closer - 1,
            $opener,
            true,
        );
        $phpcsFile->fixer->beginChangeset();
        $phpcsFile->fixer->addNewline($opener);
        for ($i = $last + 1; $i < $closer; $i++) {
            if ($tokens[$i]['code'] === T_WHITESPACE) {
                $phpcsFile->fixer->replaceToken($i, '');
            }
        }
        // The comma goes onto the closer, not after the last element: when that element is a call or array this
        // sniff splits in the same pass, its closer is already being changed, and phpcbf drops a second change.
        $phpcsFile->fixer->addContentBefore(
            $closer,
            ($tokens[$last]['code'] === T_COMMA ? '' : ',') . "\n",
        );
        $phpcsFile->fixer->endChangeset();
    }

    /**
     * The opener and closer of the array or call `$stackPtr` starts, or null when it starts neither.
     *
     * @return ?array{int, int}
     */
    private function bounds(File $phpcsFile, int $stackPtr): ?array
    {
        $tokens = $phpcsFile->getTokens();
        if (!empty($tokens[$stackPtr]['nested_attributes'])) {
            return null;
        }

        switch ($tokens[$stackPtr]['code']) {
            case T_OPEN_SHORT_ARRAY:
                return [$stackPtr, $tokens[$stackPtr]['bracket_closer']];
            case T_ARRAY:
                $opener = $tokens[$stackPtr]['parenthesis_opener'] ?? null;

                return $opener === null ? null : [$opener, $tokens[$opener]['parenthesis_closer']];
            default:
                return $this->isCall($phpcsFile, $stackPtr)
                    ? [$stackPtr, $tokens[$stackPtr]['parenthesis_closer']]
                    : null;
        }
    }

    private function isCall(File $phpcsFile, int $opener): bool
    {
        $tokens = $phpcsFile->getTokens();
        if (isset($tokens[$opener]['parenthesis_owner']) || !isset($tokens[$opener]['parenthesis_closer'])) {
            return false;
        }

        $callee = $phpcsFile->findPrevious(
            Tokens::EMPTY_TOKENS,
            $opener - 1,
            null,
            true,
        );
        if (!in_array($tokens[$callee]['code'], self::CALLEE_ENDS, true)) {
            return false;
        }
        if ($tokens[$callee]['code'] !== T_CLOSE_PARENTHESIS) {
            return true;
        }

        // `(…)(…)`: a call only when the first parentheses are a call or a closure, not a condition or a grouping.
        $inner = $tokens[$callee]['parenthesis_opener'];
        $owner = $tokens[$inner]['parenthesis_owner'] ?? null;
        if ($owner !== null) {
            return in_array($tokens[$owner]['code'], [T_CLOSURE, T_FN], true);
        }

        return $this->isCall($phpcsFile, $inner);
    }

    /**
     * The top-level elements between the opener and the closer, as first and last non-empty token.
     *
     * @return list<array{int, int}>
     */
    private function elements(File $phpcsFile, int $opener, int $closer): array
    {
        $tokens = $phpcsFile->getTokens();
        $elements = [];
        $start = null;
        $end = null;
        for ($i = $opener + 1; $i < $closer; $i++) {
            $code = $tokens[$i]['code'];
            if ($code === T_COMMA) {
                if ($start !== null) {
                    $elements[] = [$start, $end];
                }
                $start = null;
                continue;
            }
            if (isset(Tokens::EMPTY_TOKENS[$code])) {
                continue;
            }
            $start ??= $i;
            $i = $this->blockEnd($tokens, $i);
            $end = $i;
        }
        if ($start !== null) {
            $elements[] = [$start, $end];
        }

        return $elements;
    }

    /**
     * The closer of the block `$i` opens, or `$i` itself.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function blockEnd(array $tokens, int $i): int
    {
        $token = $tokens[$i];
        if (isset($token['parenthesis_closer']) && $token['code'] === T_OPEN_PARENTHESIS) {
            return $token['parenthesis_closer'];
        }
        if (isset($token['bracket_closer']) && in_array($token['code'], [T_OPEN_SHORT_ARRAY, T_OPEN_SQUARE_BRACKET, T_OPEN_CURLY_BRACKET], true)) {
            return $token['bracket_closer'];
        }
        if ($token['code'] === T_START_HEREDOC || $token['code'] === T_START_NOWDOC) {
            for ($j = $i + 1; isset($tokens[$j]); $j++) {
                if ($tokens[$j]['code'] === T_END_HEREDOC || $tokens[$j]['code'] === T_END_NOWDOC) {
                    return $j;
                }
            }
        }

        return $i;
    }

    private function isTermElement(File $phpcsFile, int $start, int $end): bool
    {
        $tokens = $phpcsFile->getTokens();

        // An array key: both sides are judged.
        for ($i = $start; $i <= $end; $i++) {
            if ($tokens[$i]['code'] === T_DOUBLE_ARROW) {
                $keyEnd = $phpcsFile->findPrevious(
                    Tokens::EMPTY_TOKENS,
                    $i - 1,
                    $start - 1,
                    true,
                );
                $valueStart = $phpcsFile->findNext(
                    Tokens::EMPTY_TOKENS,
                    $i + 1,
                    $end + 1,
                    true,
                );

                return $keyEnd !== false
                    && $valueStart !== false
                    && $this->isTerm($phpcsFile, $start, $keyEnd)
                    && $this->isTermElement($phpcsFile, $valueStart, $end);
            }
            $i = $this->blockEnd($tokens, $i);
        }

        // A named-argument label, a spread or a by-reference marker.
        $code = $tokens[$start]['code'];
        if ($code === T_PARAM_NAME) {
            $colon = $phpcsFile->findNext(
                Tokens::EMPTY_TOKENS,
                $start + 1,
                $end + 1,
                true,
            );
            if ($colon !== false && $tokens[$colon]['code'] === T_COLON) {
                $next = $phpcsFile->findNext(
                    Tokens::EMPTY_TOKENS,
                    $colon + 1,
                    $end + 1,
                    true,
                );

                return $next !== false && $this->isTerm($phpcsFile, $next, $end);
            }
        }
        if ($code === T_ELLIPSIS || $code === T_BITWISE_AND) {
            $next = $phpcsFile->findNext(
                Tokens::EMPTY_TOKENS,
                $start + 1,
                $end + 1,
                true,
            );

            return $next !== false && $this->isTerm($phpcsFile, $next, $end);
        }

        return $this->isTerm($phpcsFile, $start, $end);
    }

    /**
     * `__PROPERTY__`, whose token PHP only has from 8.4; before that it is a T_STRING, which is a term anyway.
     */
    private static function isPropertyMagicConstant(int|string $code): bool
    {
        return defined('T_PROPERTY_C') && $code === constant('T_PROPERTY_C');
    }

    private function isTerm(File $phpcsFile, int $start, int $end): bool
    {
        $tokens = $phpcsFile->getTokens();
        $code = $tokens[$start]['code'];

        if (isset(array_flip(self::LITERALS)[$code]) || self::isPropertyMagicConstant($code)) {
            return $start === $end;
        }
        if ($code === T_MINUS) {
            $next = $phpcsFile->findNext(
                Tokens::EMPTY_TOKENS,
                $start + 1,
                $end + 1,
                true,
            );

            return $next === $end && in_array($tokens[$next]['code'], [T_LNUMBER, T_DNUMBER], true);
        }
        if ($code === T_DOUBLE_QUOTED_STRING) {
            for ($i = $start; $i <= $end; $i++) {
                if ($tokens[$i]['code'] !== T_DOUBLE_QUOTED_STRING) {
                    return false;
                }
            }

            return true;
        }
        if ($code === T_START_HEREDOC || $code === T_START_NOWDOC) {
            return $this->blockEnd($tokens, $start) === $end;
        }
        if ($code === T_OPEN_SHORT_ARRAY) {
            return $tokens[$start]['bracket_closer'] === $end;
        }
        if ($code === T_ARRAY) {
            $opener = $tokens[$start]['parenthesis_opener'] ?? null;

            return $opener !== null && $tokens[$opener]['parenthesis_closer'] === $end;
        }
        if ($code === T_NEW) {
            $name = $phpcsFile->findNext(
                Tokens::EMPTY_TOKENS,
                $start + 1,
                $end + 1,
                true,
            );
            if ($name === false || !in_array($tokens[$name]['code'], self::CHAIN_STARTS, true)) {
                return false;
            }

            return $this->isChain($phpcsFile, $name, $end);
        }
        if (in_array($code, self::CHAIN_STARTS, true)) {
            return $this->isChain($phpcsFile, $start, $end);
        }

        return false;
    }

    /**
     * A name or variable followed only by fetches (`->x`, `?->x`, `::x`, `::$x`, `[term]`) and calls without
     * arguments.
     */
    private function isChain(File $phpcsFile, int $start, int $end): bool
    {
        $tokens = $phpcsFile->getTokens();
        $i = $start;
        while (true) {
            $next = $phpcsFile->findNext(
                Tokens::EMPTY_TOKENS,
                $i + 1,
                $end + 1,
                true,
            );
            if ($next === false) {
                return true;
            }
            switch ($tokens[$next]['code']) {
                case T_OBJECT_OPERATOR:
                case T_NULLSAFE_OBJECT_OPERATOR:
                case T_DOUBLE_COLON:
                    $member = $phpcsFile->findNext(
                        Tokens::EMPTY_TOKENS,
                        $next + 1,
                        $end + 1,
                        true,
                    );
                    if ($member === false || !in_array($tokens[$member]['code'], [T_STRING, T_VARIABLE], true)) {
                        return false;
                    }
                    $i = $member;
                    break;
                case T_OPEN_SQUARE_BRACKET:
                    $close = $tokens[$next]['bracket_closer'];
                    $inside = $phpcsFile->findNext(
                        Tokens::EMPTY_TOKENS,
                        $next + 1,
                        $close,
                        true,
                    );
                    if ($inside !== false) {
                        $insideEnd = $phpcsFile->findPrevious(
                            Tokens::EMPTY_TOKENS,
                            $close - 1,
                            $next,
                            true,
                        );
                        if (!$this->isTerm($phpcsFile, $inside, $insideEnd)) {
                            return false;
                        }
                    }
                    $i = $close;
                    break;
                case T_OPEN_PARENTHESIS:
                    $close = $tokens[$next]['parenthesis_closer'];
                    $inside = $phpcsFile->findNext(
                        Tokens::EMPTY_TOKENS,
                        $next + 1,
                        $close,
                        true,
                    );
                    if ($inside !== false) {
                        $after = $phpcsFile->findNext(
                            Tokens::EMPTY_TOKENS,
                            $inside + 1,
                            $close,
                            true,
                        );
                        if ($tokens[$inside]['code'] !== T_ELLIPSIS || $after !== false) {
                            return false;
                        }
                    }
                    $i = $close;
                    break;
                default:
                    return false;
            }
        }
    }
}
