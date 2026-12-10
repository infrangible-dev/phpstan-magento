<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\PhpStan;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClosureReturnStatementsNode;
use PHPStan\Node\InArrowFunctionNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\NullType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * A closure or arrow function with the native return type mixed whose returned values all have a narrower type that
 * PHP can declare, like NarrowableMixedReturnTypeRule for methods.
 *
 * PhpStorm reports it as "Type can be narrowed to '?array'", for example for the callback of a test double declared
 * with "fn(string $key): mixed => $key === 'a' ? [] : null". Keep mixed with "@noinspection
 * PhpMixedReturnTypeCanBeReducedInspection" in a docblock of the closure.
 *
 * @implements Rule<Node>
 */
class NarrowableMixedClosureReturnTypeRule implements Rule
{
    private NarrowableMixedReturnTypeCollector $typeHints;

    public function __construct()
    {
        $this->typeHints = new NarrowableMixedReturnTypeCollector();
    }

    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @param Node $node
     * @param Scope $scope
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof InArrowFunctionNode) {
            $function = $node->getOriginalNode();
            $type = $scope->getType($function->expr);
        } elseif ($node instanceof ClosureReturnStatementsNode) {
            $function = $node->getClosureExpr();
            $type = $this->getClosureReturnType($node);
        } else {
            return [];
        }

        if (! $this->isDeclaredMixed($function) || $type === null) {
            return [];
        }

        $hint = $this->typeHints->getTypeHint($type);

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

    /**
     * Returns the type of the values that the closure returns, null for a generator or a closure without return.
     *
     * @param ClosureReturnStatementsNode $node
     *
     * @return Type|null
     */
    private function getClosureReturnType(ClosureReturnStatementsNode $node): ?Type
    {
        if ($node->isGenerator()) {
            return null;
        }

        $types = [];

        foreach ($node->getReturnStatements() as $returnStatement) {
            $expression = $returnStatement->getReturnNode()->expr;

            $types[] = $expression === null ? new NullType() :
                $returnStatement->getScope()->getType($expression);
        }

        if (count($types) === 0) {
            return null;
        }

        // the closure can end without return statement and then returns null
        if (! $node->getStatementResult()->isAlwaysTerminating()) {
            $types[] = new NullType();
        }

        return TypeCombinator::union(...$types);
    }
}
