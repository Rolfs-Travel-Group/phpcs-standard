<?php

/**
 * Interpolated variables are wrapped in braces.
 *
 * `"flight-tickets/{$paxid}.pdf"`, never `"flight-tickets/$paxid.pdf"`. The
 * bare form parses, but the braced form makes the variable's boundary
 * explicit next to `.`, `/`, `->` and `[`, which is where a reader otherwise
 * has to stop and work out where PHP ends the name.
 *
 * Double-quoted strings and heredocs are covered; nowdocs do not interpolate
 * and are not tokenized as heredocs, so they are out of scope by
 * construction.
 *
 * The fixer rewrites the whole token at once, so several bare variables on
 * one line are braced in a single pass. An array offset written in the
 * simple syntax gets its bare key quoted on the way: `"$row[name]"` means
 * `$row['name']`, while `"{$row[name]}"` would look up a constant.
 *
 * Two positions are left alone because braces cannot be added there without
 * changing what the string means: a `$` that follows a `{` already opens the
 * complex syntax, and a `$` that follows another `$` would turn into the
 * `${...}` variable-variable form.
 */

namespace Rolfsbuss\Sniffs\Strings;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

class BracedInterpolationSniff implements Sniff
{
    private const NAME = '[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*';

    /**
     * @return list<int|string>
     */
    public function register(): array
    {
        return [T_DOUBLE_QUOTED_STRING, T_HEREDOC];
    }

    /**
     * @param int $stackPtr
     */
    public function process(File $phpcsFile, $stackPtr): void
    {
        $content = $phpcsFile->getTokens()[$stackPtr]['content'];
        $interpolations = $this->bareInterpolations(
            $content,
            $this->charBeforeToken($phpcsFile, $stackPtr),
        );

        foreach ($interpolations as $interpolation) {
            $fix = $phpcsFile->addFixableError(
                'Interpolated variable %s must be written %s',
                $stackPtr,
                'MissingBraces',
                [$interpolation['text'], $interpolation['replacement']],
            );
            if ($fix === true) {
                $phpcsFile->fixer->replaceToken(
                    $stackPtr,
                    $this->bracedContent($content, $interpolations),
                );
            }
        }
    }

    /**
     * Every brace-less interpolation in the token, in source order.
     *
     * @return list<array{offset: int, text: string, replacement: string}>
     */
    private function bareInterpolations(string $content, string $charBeforeToken): array
    {
        $interpolations = [];
        $length = strlen($content);
        for ($offset = 0; $offset < $length; $offset++) {
            $char = $content[$offset];
            if ($char === '\\') {
                $offset++;
                continue;
            }
            if ($char === '{') {
                $offset = $this->complexInterpolationEnd($content, $offset) ?? $offset;
                continue;
            }
            $interpolation = $this->braceableInterpolationAt($content, $offset, $charBeforeToken);
            if ($interpolation === null) {
                continue;
            }
            $interpolations[] = $interpolation;
            $offset += strlen($interpolation['text']) - 1;
        }
        return $interpolations;
    }

    /**
     * The interpolation starting at `$offset`, or null when nothing there can
     * or needs to be braced.
     *
     * PHP's simple syntax takes the variable plus at most one `->property` or
     * one `[offset]`; anything after that is text, and braces around what it
     * did take say so.
     *
     * @return ?array{offset: int, text: string, replacement: string}
     */
    private function braceableInterpolationAt(string $content, int $offset, string $charBeforeToken): ?array
    {
        $before = $offset === 0 ? $charBeforeToken : $content[$offset - 1];
        if ($before === '{' || $before === '$') {
            return null;
        }
        $rest = substr($content, $offset);
        if (
            preg_match(
                '/^\$' . self::NAME . '/',
                $rest,
                $matches,
            ) !== 1
        ) {
            return null;
        }

        $text = $matches[0];
        $expression = $matches[0];
        $tail = substr(
            $rest,
            strlen($text),
        );
        if (
            preg_match(
                '/^->' . self::NAME . '/',
                $tail,
                $matches,
            ) === 1
        ) {
            $text .= $matches[0];
            $expression .= $matches[0];
        } elseif (preg_match('/^\[([^\[\]]*)\]/', $tail, $matches) === 1) {
            $text .= $matches[0];
            $expression .= '[' . $this->offsetExpression($matches[1]) . ']';
        }

        return [
            'offset' => $offset,
            'text' => $text,
            'replacement' => '{' . $expression . '}',
        ];
    }

    /**
     * A bare word offset is a string key in the simple syntax and a constant
     * in the braced one, so it is quoted as it is braced.
     */
    private function offsetExpression(string $offset): string
    {
        if (
            preg_match(
                '/^' . self::NAME . '$/',
                $offset,
            ) !== 1
        ) {
            return $offset;
        }
        return "'" . $offset . "'";
    }

    /**
     * The `}` closing the complex interpolation that opens at `$offset`, or
     * null when the `{` is literal or the token holds only part of the
     * expression. What is inside is code, already braced, so the scan steps
     * over all of it.
     */
    private function complexInterpolationEnd(string $content, int $offset): ?int
    {
        if (($content[$offset + 1] ?? '') !== '$') {
            return null;
        }
        $depth = 0;
        $length = strlen($content);
        for ($i = $offset; $i < $length; $i++) {
            $char = $content[$i];
            if ($char === '\\') {
                $i++;
                continue;
            }
            if ($char === "'" || $char === '"') {
                $i = $this->quotedRunEnd($content, $i);
                continue;
            }
            $depth += $char === '{' ? 1 : 0;
            if ($char === '}' && --$depth === 0) {
                return $i;
            }
        }
        return null;
    }

    /**
     * The closing quote of the string literal opening at `$offset`, for the
     * quoted array keys inside an interpolated expression.
     */
    private function quotedRunEnd(string $content, int $offset): int
    {
        $quote = $content[$offset];
        $length = strlen($content);
        for ($i = $offset + 1; $i < $length; $i++) {
            if ($content[$i] === '\\') {
                $i++;
                continue;
            }
            if ($content[$i] === $quote) {
                return $i;
            }
        }
        return $length;
    }

    /**
     * @param list<array{offset: int, text: string, replacement: string}> $interpolations
     */
    private function bracedContent(string $content, array $interpolations): string
    {
        foreach (array_reverse($interpolations) as $interpolation) {
            $content = substr_replace(
                $content,
                $interpolation['replacement'],
                $interpolation['offset'],
                strlen($interpolation['text']),
            );
        }
        return $content;
    }

    /**
     * A heredoc body is tokenized one line per token, so the `{` opening a
     * complex interpolation can sit at the end of the line before.
     */
    private function charBeforeToken(File $phpcsFile, int $stackPtr): string
    {
        $tokens = $phpcsFile->getTokens();
        if ($stackPtr === 0 || $tokens[$stackPtr]['code'] !== T_HEREDOC) {
            return '';
        }
        return substr(
            $tokens[$stackPtr - 1]['content'],
            -1,
        );
    }
}
