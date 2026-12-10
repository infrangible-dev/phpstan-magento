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
use PHPStan\Collectors\Collector;
use PHPStan\Node\MethodReturnStatementsNode;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\GeneralizePrecision;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;

/**
 * Collects the methods with the native return type mixed whose returned values all have a type that PHP can declare,
 * for NarrowableMixedReturnTypeRule.
 *
 * PhpStorm reports them as "Type can be narrowed to 'int'" (inspection PhpMixedReturnTypeCanBeReducedInspection), for
 * example a method declared with ": mixed" that always returns 1. The types of the returned values are generalized
 * like PhpStorm does (1 is int, 'a' is string) and include the types of docblocks; a value of unknown or mixed type, a
 * template type or static keeps mixed. Methods that can end without return statement also return null. Methods that a
 * subclass overrides are left out by the rule, the subclass may return other types.
 *
 * @implements Collector<MethodReturnStatementsNode, array{string, string, string, int}>
 */
class NarrowableMixedReturnTypeCollector implements Collector
{
    public const INSPECTION = 'PhpMixedReturnTypeCanBeReducedInspection';

    public function getNodeType(): string
    {
        return MethodReturnStatementsNode::class;
    }

    /**
     * @param MethodReturnStatementsNode $node
     * @param Scope $scope
     *
     * @return array{string, string, string, int}|null the key of the method (see OverriddenMethodCollector), its name,
     *     the narrowed type and the line of the method
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        if (! $this->isDeclaredMixed($node) || $node->isGenerator() || $this->isSuppressed($node)) {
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

        // the method can end without return statement and then returns null
        if (! $node->getStatementResult()->isAlwaysTerminating()) {
            $types[] = new NullType();
        }

        $hint = $this->getTypeHint(TypeCombinator::union(...$types));

        if ($hint === null) {
            return null;
        }

        $methodName = $node->getMethodName();

        return [
            OverriddenMethodCollector::getKey($node->getClassReflection()->getName(), $methodName),
            $methodName,
            $hint,
            $node->getStartLine()
        ];
    }

    /**
     * Checks if the method declares the native return type mixed.
     *
     * @param MethodReturnStatementsNode $node
     *
     * @return bool
     */
    private function isDeclaredMixed(MethodReturnStatementsNode $node): bool
    {
        if (! $node->hasNativeReturnTypehint()) {
            return false;
        }

        foreach ($node->getMethodReflection()->getVariants() as $variant) {
            $nativeReturnType = $variant->getNativeReturnType();

            return $nativeReturnType instanceof MixedType && $nativeReturnType->isExplicitMixed();
        }

        return false;
    }

    /**
     * Checks if the docblock of the method suppresses the inspection.
     *
     * @param MethodReturnStatementsNode $node
     *
     * @return bool
     */
    private function isSuppressed(MethodReturnStatementsNode $node): bool
    {
        $docComment = $node->getDocComment();

        return $docComment !== null && str_contains($docComment->getText(), self::INSPECTION);
    }

    /**
     * Returns the native type that PHP 8.1 can declare for the type, null if there is none narrower than mixed.
     *
     * Also used by NarrowableMixedClosureReturnTypeRule.
     *
     * @param Type $type
     *
     * @return string|null
     */
    public function getTypeHint(Type $type): ?string
    {
        $members = [];
        $nullable = false;

        foreach ($type instanceof UnionType ? $type->getTypes() : [$type] as $memberType) {
            if ($memberType->isNull()->yes()) {
                $nullable = true;

                continue;
            }

            $member = $this->getMemberHint($memberType);

            if ($member === null) {
                return null;
            }

            $members[ $member ] = true;
        }

        // null alone is no type in PHP 8.1
        if (count($members) === 0) {
            return null;
        }

        $members = array_keys($members);

        if ($nullable) {
            if (count($members) === 1) {
                return '?' . $members[ 0 ];
            }

            $members[] = 'null';
        }

        return implode('|', $members);
    }

    /**
     * Returns the native type of a type that is no union, null if PHP has none for it.
     *
     * @param Type $type
     *
     * @return string|null
     */
    private function getMemberHint(Type $type): ?string
    {
        if ($type instanceof TemplateType || $type instanceof StaticType) {
            return null;
        }

        $type = $type->generalize(GeneralizePrecision::lessSpecific());

        if ($type->isInteger()->yes()) {
            return 'int';
        }

        if ($type->isFloat()->yes()) {
            return 'float';
        }

        if ($type->isString()->yes()) {
            return 'string';
        }

        if ($type->isBoolean()->yes()) {
            return 'bool';
        }

        if ($type->isArray()->yes()) {
            return 'array';
        }

        $classNames = $type->getObjectClassNames();

        if (count($classNames) === 1 && $type->isObject()->yes()) {
            return '\\' . $classNames[ 0 ];
        }

        return null;
    }
}
