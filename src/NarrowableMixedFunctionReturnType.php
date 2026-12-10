<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\PhpStan;

use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Identifier;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Type;

/**
 * Reports a closure or arrow function with the native return type mixed whose returned values all have a narrower type
 * that PHP can declare, for NarrowableMixedClosureReturnTypeRule and NarrowableMixedArrowFunctionReturnTypeRule.
 *
 * PhpStorm reports it as "Type can be narrowed to '?array'", for example for the callback of a test double declared
 * with "fn(string $key): mixed => $key === 'a' ? [] : null". Keep mixed with "@noinspection
 * PhpMixedReturnTypeCanBeReducedInspection" in a docblock of the function.
 */
trait NarrowableMixedFunctionReturnType
{
    /**
     * Returns the error for the function if it declares mixed and returns values of a narrower type.
     *
     * @param ArrowFunction|Closure $function
     * @param Type|null $type the type of the returned values, null if unknown
     *
     * @return list<IdentifierRuleError>
     */
    private function getNarrowableErrors(ArrowFunction|Closure $function, ?Type $type): array
    {
        if ($type === null || ! $this->isDeclaredMixed($function)) {
            return [];
        }

        $hint = (new NarrowableMixedReturnTypeCollector())->getTypeHint($type);

        if ($hint === null) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                sprintf(
                    'Return type mixed of the %s can be narrowed to %s. Declare it, PhpStorm reports "Type can be ' .
                    'narrowed to \'%s\'".',
                    $function instanceof ArrowFunction ? 'arrow function' : 'closure',
                    $hint,
                    $hint
                )
            )->line($function->getStartLine())->identifier('infrangible.narrowableMixedClosureReturnType')->build()
        ];
    }

    /**
     * Checks if the function declares the native return type mixed and does not suppress the inspection.
     *
     * @param ArrowFunction|Closure $function
     *
     * @return bool
     */
    private function isDeclaredMixed(ArrowFunction|Closure $function): bool
    {
        $returnType = $function->returnType;
        $docComment = $function->getDocComment();

        return $returnType instanceof Identifier &&
            $returnType->toLowerString() === 'mixed' &&
            ($docComment === null ||
                ! str_contains($docComment->getText(), NarrowableMixedReturnTypeCollector::INSPECTION));
    }
}
