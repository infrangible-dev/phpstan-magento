<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\PhpStan;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A cast to bool or a call of boolval() where PHP converts the value to bool anyway: the condition of if, elseif,
 * while, do-while and of a ternary expression, the operands of the logical operators (&&, ||, and, or, xor) and of !.
 * PhpStorm reports it as "Unnecessary cast to '(bool)$x'" (inspection PhpUnnecessaryBoolCastInspection). The short
 * ternary ($x ?: $y) is left out, it returns the condition itself.
 *
 * @implements Rule<Node>
 */
class UnnecessaryBoolCastRule implements Rule
{
    /** Node types of the logical operators, whose operands are converted to bool. */
    private const LOGICAL_NODE_TYPES = [
        'Expr_BinaryOp_BooleanAnd',
        'Expr_BinaryOp_BooleanOr',
        'Expr_BinaryOp_LogicalAnd',
        'Expr_BinaryOp_LogicalOr',
        'Expr_BinaryOp_LogicalXor'
    ];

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
        $errors = [];

        foreach ($this->getBooleanOperands($node) as $operand) {
            if ($this->isBoolCast($operand)) {
                $errors[] = RuleErrorBuilder::message(
                    'Casting to bool is unnecessary here, PHP converts the value to bool itself. Remove the cast, ' .
                    'PhpStorm reports "Unnecessary cast".'
                )->line($operand->getStartLine())->identifier('infrangible.unnecessaryBoolCast')->build();
            }
        }

        return $errors;
    }

    /**
     * Returns the expressions of the node that PHP converts to bool.
     *
     * @param Node $node
     *
     * @return list<Expr>
     */
    private function getBooleanOperands(Node $node): array
    {
        if ($node instanceof Stmt\If_ || $node instanceof Stmt\ElseIf_ || $node instanceof Stmt\While_ ||
            $node instanceof Stmt\Do_) {

            return [$node->cond];
        }

        if ($node instanceof Expr\Ternary) {
            // the short ternary returns the condition itself
            return $node->if === null ? [] : [$node->cond];
        }

        $type = $node->getType();

        if ($node instanceof Expr\BinaryOp && in_array($type, self::LOGICAL_NODE_TYPES, true)) {
            return [$node->left, $node->right];
        }

        if ($type === 'Expr_BooleanNot' && $node instanceof Expr\BooleanNot) {
            return [$node->expr];
        }

        return [];
    }

    /**
     * Checks if the expression is a cast to bool or a call of boolval() with one argument.
     *
     * @param Expr $expr
     *
     * @return bool
     */
    private function isBoolCast(Expr $expr): bool
    {
        if ($expr->getType() === 'Expr_Cast_Bool') {
            return true;
        }

        if (! $expr instanceof Expr\FuncCall) {
            return false;
        }

        $name = $expr->name;

        if (! $name instanceof Name || ltrim($name->toLowerString(), '\\') !== 'boolval' || count($expr->args) !== 1) {
            return false;
        }

        $argument = $expr->args[ 0 ];

        return $argument instanceof Arg && ! $argument->unpack;
    }
}
