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
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A method with the native return type mixed whose returned values all have a narrower type that PHP can declare.
 *
 * PhpStorm reports it as "Type can be narrowed to 'int'". The methods are collected by
 * NarrowableMixedReturnTypeCollector; methods that a subclass overrides (collected by OverriddenMethodCollector) are
 * not reported, the subclass may return other types. Keep mixed with "@noinspection
 * PhpMixedReturnTypeCanBeReducedInspection" in the docblock where subclasses outside the analysed code override it.
 *
 * @implements Rule<CollectedDataNode>
 */
class NarrowableMixedReturnTypeRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @param CollectedDataNode $node
     * @param Scope $scope
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $overriddenMethods = OverriddenMethodCollector::getOverriddenMethods(
            $node->get(OverriddenMethodCollector::class)
        );
        $errors = [];

        foreach ($node->get(NarrowableMixedReturnTypeCollector::class) as $file => $fileData) {
            foreach ($fileData as [$methodKey, $methodName, $hint, $line]) {
                if (isset($overriddenMethods[ $methodKey ])) {
                    continue;
                }

                $errors[] = RuleErrorBuilder::message(
                    sprintf(
                        'Return type mixed of %s() can be narrowed to %s. Declare it, PhpStorm reports "Type can be ' .
                        'narrowed to \'%s\'".',
                        $methodName,
                        $hint,
                        $hint
                    )
                )->file($file)->line($line)->identifier('infrangible.narrowableMixedReturnType')->build();
            }
        }

        return $errors;
    }
}
