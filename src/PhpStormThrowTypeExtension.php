<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\PhpStan;

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\DynamicFunctionThrowTypeExtension;
use PHPStan\Type\DynamicMethodThrowTypeExtension;
use PHPStan\Type\DynamicStaticMethodThrowTypeExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Makes the throw types of called functions and methods the same as in PhpStorm.
 *
 * PHP's functions and methods get the checked exceptions that the PHP stubs of PhpStorm declare: PhpStorm requires
 * them in the throws tag of the calling method (it reports "PHPDoc comment doesn't contain all the necessary throws
 * tags"), PHPStan does not know some of them, for example DOMException of DOMDocument::saveXML(). The exceptions are
 * listed in phpstorm-throws.php, which tools/generate-phpstorm-throws.py generates from the stubs.
 *
 * Methods of other code only throw the exceptions of their own throws tag, or of the parent method with inheritDoc:
 * PHPStan inherits the throws tag of a parent method, PhpStorm does not (for example the tag of
 * Magento\Framework\Data\Collection::addFieldToFilter() for its override in AbstractDb, which declares none). Without
 * this, PHPStan requires a throws tag that PhpStorm reports as "Exception is never thrown in the function".
 */
class PhpStormThrowTypeExtension implements
    DynamicFunctionThrowTypeExtension,
    DynamicMethodThrowTypeExtension,
    DynamicStaticMethodThrowTypeExtension
{
    /** @var array{functions: array<string, list<string>>, methods: array<string, list<string>>}|null */
    private ?array $throws = null;

    public function __construct(private readonly ReflectionProvider $reflectionProvider)
    {
    }

    public function isFunctionSupported(FunctionReflection $functionReflection): bool
    {
        return isset($this->getThrows()['functions'][ strtolower($functionReflection->getName()) ]);
    }

    public function getThrowTypeFromFunctionCall(
        FunctionReflection $functionReflection,
        FuncCall $funcCall,
        Scope $scope
    ): ?Type {
        return $this->combine(
            $functionReflection->getThrowType(),
            $this->getThrows()['functions'][ strtolower($functionReflection->getName()) ] ?? []
        );
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return isset($this->getThrows()['methods'][ $this->getMethodKey($methodReflection) ]) ||
            $this->inheritsThrowType($methodReflection);
    }

    public function getThrowTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope
    ): ?Type {
        return $this->getMethodThrowType($methodReflection);
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return $this->isMethodSupported($methodReflection);
    }

    /**
     * Also called for "new", with the constructor as method.
     *
     * @param MethodReflection $methodReflection
     * @param StaticCall|New_ $methodCall
     * @param Scope $scope
     *
     * @return Type|null
     */
    public function getThrowTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall|New_ $methodCall,
        Scope $scope
    ): ?Type {
        return $this->getMethodThrowType($methodReflection);
    }

    /**
     * Returns the throw type of the method with the exceptions of the stubs.
     *
     * @param MethodReflection $methodReflection
     *
     * @return Type|null
     */
    private function getMethodThrowType(MethodReflection $methodReflection): ?Type
    {
        if ($this->inheritsThrowType($methodReflection)) {
            return null;
        }

        return $this->combine(
            $methodReflection->getThrowType(),
            $this->getThrows()['methods'][ $this->getMethodKey($methodReflection) ] ?? []
        );
    }

    /**
     * Checks if the throw type of a method that is not part of PHP comes from the throws tag of a parent method only.
     *
     * @param MethodReflection $methodReflection
     *
     * @return bool
     */
    private function inheritsThrowType(MethodReflection $methodReflection): bool
    {
        if ($methodReflection->getDeclaringClass()->isInternal() || $methodReflection->getThrowType() === null) {
            return false;
        }

        $docComment = $methodReflection->getDocComment();

        // PhpStorm takes the throws tags of the parent method with inheritDoc
        return $docComment === null ||
            (! str_contains($docComment, '@throws') && stripos($docComment, 'inheritdoc') === false);
    }

    /**
     * Returns the key of the method in the list: lower-case declaring class and method.
     *
     * @param MethodReflection $methodReflection
     *
     * @return string
     */
    private function getMethodKey(MethodReflection $methodReflection): string
    {
        return strtolower($methodReflection->getDeclaringClass()->getName() . '::' . $methodReflection->getName());
    }

    /**
     * Returns the throw type with the exceptions of the stubs, for the analysed PHP version.
     *
     * An exception class that does not exist in the analysed PHP version counts as Exception: the functions of newer
     * versions have new classes for exceptions that they threw as Exception before, for example random_int() throws
     * Random\RandomException since PHP 8.2 and Exception in PHP 8.1, where PHPStan still declares the new class. Else
     * a throws tag with Exception would not cover the call with PHP 8.1, and one with RandomException names an unknown
     * class.
     *
     * @param Type|null $throwType
     * @param list<string> $exceptionNames
     *
     * @return Type|null
     */
    private function combine(?Type $throwType, array $exceptionNames): ?Type
    {
        $classNames = $throwType === null ? [] : $throwType->getObjectClassNames();

        if ($throwType !== null && count($classNames) === 0) {
            return $throwType;
        }

        $types = array_map(
            fn(string $exceptionName): ObjectType => new ObjectType($this->getExceptionClassName($exceptionName)),
            array_merge($classNames, $exceptionNames)
        );

        return count($types) === 0 ? null : TypeCombinator::union(...$types);
    }

    /**
     * Returns the name of the exception class, or Exception if the class does not exist in the analysed PHP version.
     *
     * PHPStan knows the classes of newer PHP versions from its stubs, but cannot read their parents.
     *
     * @param string $exceptionName
     *
     * @return string
     */
    private function getExceptionClassName(string $exceptionName): string
    {
        if (! $this->reflectionProvider->hasClass($exceptionName)) {
            return \Exception::class;
        }

        try {
            $exceptionClass = $this->reflectionProvider->getClass($exceptionName);

            return $exceptionClass->implementsInterface(\Throwable::class) ?
                $exceptionClass->getName() : \Exception::class;
        } catch (\Throwable) {
            return \Exception::class;
        }
    }

    /**
     * Returns the exceptions of the stubs.
     *
     * @return array{functions: array<string, list<string>>, methods: array<string, list<string>>}
     */
    private function getThrows(): array
    {
        if ($this->throws === null) {
            /** @var array{functions: array<string, list<string>>, methods: array<string, list<string>>} $throws */
            $throws = require __DIR__ . '/phpstorm-throws.php';

            $this->throws = $throws;
        }

        return $this->throws;
    }
}
