<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\PhpStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClosureReturnStatementsNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Type\NullType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * A closure with the native return type mixed whose returned values all have a narrower type that PHP can declare,
 * see NarrowableMixedFunctionReturnType.
 *
 * @implements Rule<ClosureReturnStatementsNode>
 */
class NarrowableMixedClosureReturnTypeRule implements Rule
{
    use NarrowableMixedFunctionReturnType;

    public function getNodeType(): string
    {
        return ClosureReturnStatementsNode::class;
    }

    /**
     * @param ClosureReturnStatementsNode $node
     * @param Scope $scope
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        return $this->getNarrowableErrors($node->getClosureExpr(), $this->getClosureReturnType($node));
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
