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
use PHPStan\Node\InArrowFunctionNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;

/**
 * An arrow function with the native return type mixed whose returned value has a narrower type that PHP can declare,
 * see NarrowableMixedFunctionReturnType.
 *
 * @implements Rule<InArrowFunctionNode>
 */
class NarrowableMixedArrowFunctionReturnTypeRule implements Rule
{
    use NarrowableMixedFunctionReturnType;

    public function getNodeType(): string
    {
        return InArrowFunctionNode::class;
    }

    /**
     * @param InArrowFunctionNode $node
     * @param Scope $scope
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $function = $node->getOriginalNode();

        return $this->getNarrowableErrors($function, $scope->getType($function->expr));
    }
}
