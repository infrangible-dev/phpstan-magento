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
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\BooleanType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\TypeCombinator;

/**
 * A cast to string where PHP converts the value to a string anyway: the values of "%s" placeholders of sprintf() and
 * printf() with a literal format, the operands of the concatenation (. and .=) and the values of echo and print.
 * PhpStorm reports it as "Unnecessary cast to '(string)$x'".
 *
 * Only values that PHPStan also accepts without the cast are reported: scalar values, null and Stringable objects.
 * Other values (mixed, arrays) keep the cast, which level 9 of PHPStan needs in a concatenation.
 *
 * @implements Rule<Node>
 */
class UnnecessaryStringCastRule implements Rule
{
    /** @var list<string> the functions with a format and its values as arguments */
    private const FORMAT_FUNCTIONS = ['sprintf', 'printf'];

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

        foreach ($this->getStringOperands($node) as $operand) {
            if ($operand instanceof Expr\Cast\String_ && $this->isConvertible($operand->expr, $scope)) {
                $errors[] = RuleErrorBuilder::message(
                    'Casting to string is unnecessary here, PHP converts the value to a string itself. Remove the ' .
                    'cast, PhpStorm reports "Unnecessary cast".'
                )->line($operand->getStartLine())->identifier('infrangible.unnecessaryStringCast')->build();
            }
        }

        return $errors;
    }

    /**
     * Returns the expressions of the node that PHP converts to a string.
     *
     * @param Node $node
     *
     * @return list<Expr>
     */
    private function getStringOperands(Node $node): array
    {
        if ($node instanceof Expr\BinaryOp\Concat) {
            return [$node->left, $node->right];
        }

        if ($node instanceof Expr\AssignOp\Concat) {
            return [$node->expr];
        }

        if ($node instanceof Stmt\Echo_) {
            return array_values($node->exprs);
        }

        if ($node instanceof Expr\Print_) {
            return [$node->expr];
        }

        if ($node instanceof Expr\FuncCall) {
            return $this->getFormatStringValues($node);
        }

        return [];
    }

    /**
     * Returns the values of the "%s" placeholders of a call of sprintf() or printf() with a literal format.
     *
     * @param Expr\FuncCall $call
     *
     * @return list<Expr>
     */
    private function getFormatStringValues(Expr\FuncCall $call): array
    {
        $name = $call->name;

        if (! $name instanceof Name || ! in_array(ltrim($name->toLowerString(), '\\'), self::FORMAT_FUNCTIONS, true)) {
            return [];
        }

        $arguments = [];

        foreach ($call->args as $argument) {
            if (! $argument instanceof Arg || $argument->unpack || $argument->name !== null) {
                return [];
            }

            $arguments[] = $argument->value;
        }

        $format = $arguments[ 0 ] ?? null;

        if (! $format instanceof Scalar\String_) {
            return [];
        }

        $values = [];

        foreach ($this->getStringPlaceholderPositions($format->value) as $position) {
            if (isset($arguments[ $position ])) {
                $values[] = $arguments[ $position ];
            }
        }

        return $values;
    }

    /**
     * Returns the positions of the arguments (1 for the first value) that the format writes with plain "%s".
     *
     * Placeholders with flags, width or precision are left out: their output can depend on the type of the value.
     *
     * @param string $format
     *
     * @return list<int>
     */
    private function getStringPlaceholderPositions(string $format): array
    {
        preg_match_all('/%(?:(\d+)\$)?([-+ 0]|\'.)*(\d+)?(?:\.(\d+))?([bcdeEfFgGhHosuxX%])/', $format, $matches);

        $positions = [];
        $nextPosition = 1;

        foreach ($matches[ 0 ] as $index => $placeholder) {
            $conversion = $matches[ 5 ][ $index ];

            if ($conversion === '%') {
                continue;
            }

            $position = $matches[ 1 ][ $index ] !== '' ? (int)$matches[ 1 ][ $index ] : $nextPosition++;

            if ($conversion === 's' && preg_match('/^%(\d+\$)?s$/', $placeholder) === 1) {
                $positions[] = $position;
            }
        }

        return $positions;
    }

    /**
     * Checks if PHP converts the value to a string without a cast and PHPStan accepts it.
     *
     * @param Expr $expr
     * @param Scope $scope
     *
     * @return bool
     */
    private function isConvertible(Expr $expr, Scope $scope): bool
    {
        $convertible = TypeCombinator::union(
            new StringType(),
            new IntegerType(),
            new FloatType(),
            new BooleanType(),
            new NullType(),
            new ObjectType(\Stringable::class)
        );

        return $convertible->isSuperTypeOf($scope->getType($expr))->yes();
    }
}
