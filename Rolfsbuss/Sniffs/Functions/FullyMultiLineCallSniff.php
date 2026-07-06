<?php

/**
 * "Fully multi-line" variant of the PSR-2/PSR-12 function-call
 * signature sniff.
 *
 * PSR2's FunctionCallSignatureSniff measures "multi-line" at the ARGUMENT
 * boundary, so a call whose sole/last argument is a multi-line array or
 * closure that hugs the parenthesis — abc([\n ... \n]) — is treated as a
 * single-line call and left untouched.
 *
 * This variant only changes the TRIGGER: any newline between the opening
 * and closing parenthesis makes the call multi-line (the plain PEAR
 * definition). Everything else — the one-argument-per-line enforcement, the
 * bare-opening-paren / closing-paren-on-its-own-line checks, the indent
 * fixers — is inherited unchanged from the PSR2 sniff, so `phpcbf` fixes
 * still apply.
 */

namespace Rolfsbuss\Sniffs\Functions;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Standards\PSR2\Sniffs\Methods\FunctionCallSignatureSniff as PSR2FunctionCallSignatureSniff;

class FullyMultiLineCallSniff extends PSR2FunctionCallSignatureSniff
{
    /**
     * Determine if this is a multi-line function call.
     *
     * Reverts the PSR2 argument-boundary heuristic to the simple PEAR rule:
     * the call is multi-line whenever its parentheses span more than one line.
     *
     * @param \PHP_CodeSniffer\Files\File $phpcsFile   The file being scanned.
     * @param int                         $stackPtr    The position of the current token.
     * @param int                         $openBracket The position of the opening bracket.
     * @param array                       $tokens      The stack of tokens that make up the file.
     *
     * @return bool
     */
    public function isMultiLineCall(File $phpcsFile, int $stackPtr, int $openBracket, array $tokens)
    {
        $closeBracket = $tokens[$openBracket]['parenthesis_closer'];

        return $tokens[$openBracket]['line'] !== $tokens[$closeBracket]['line'];
    }
}
