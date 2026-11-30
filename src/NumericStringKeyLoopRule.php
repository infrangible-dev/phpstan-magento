<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\PhpStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A loop over the keys of an array literal with keys that PHP converts, like "foreach (['30' => 30] as $value => $days)"
 * or "foreach ([true => 'a', false => 'b'] as $flag => $text)".
 *
 * PHP turns numeric string keys like '30' or '-5' and the keys true and false into integers, so the key variable is an
 * int and PHPStan requires a cast to use it as string or bool. PhpStorm types it from the literal as string or bool and
 * reports the cast as redundant ("Type cast is redundant"). Loop over a list of pairs instead, like
 * "foreach ([['30', 30]] as [$value, $days])".
 *
 * @implements Rule<Foreach_>
 */
class NumericStringKeyLoopRule implements Rule
{
    public function getNodeType(): string
    {
        return Foreach_::class;
    }

    /**
     * @param Foreach_ $node
     * @param Scope $scope
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $expr = $node->expr;

        if ($node->keyVar === null || ! $expr instanceof Expr\Array_) {
            return [];
        }

        $items = $expr->items;

        // the keys of the items of the literal; NodeFinder skips the null items of php-parser 4, and the class of the
        // items differs between php-parser 4 and 5
        $numericKey = (new NodeFinder())->findFirst(
            $expr,
            static fn(Node $item): bool => property_exists($item, 'key') && in_array($item, $items, true) &&
                self::isConvertedKey($item->key)
        );

        if ($numericKey === null) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'A loop over the keys of an array literal with numeric string or bool keys: PHP turns them into ' .
                'integers, PhpStorm types them as string or bool and reports a cast of the key as redundant. Loop ' .
                'over a list of pairs.'
            )->identifier('infrangible.numericStringKeyLoop')->build()
        ];
    }

    /**
     * Checks whether PHP turns the key into an integer: a numeric string like '30', or true or false.
     *
     * @param mixed $key
     *
     * @return bool
     */
    private static function isConvertedKey(mixed $key): bool
    {
        if ($key instanceof String_) {
            return preg_match('/^(0|-?[1-9]\d*)$/', $key->value) === 1 && (string)(int)$key->value === $key->value;
        }

        return $key instanceof Expr\ConstFetch && in_array($key->name->toLowerString(), ['true', 'false'], true);
    }
}
