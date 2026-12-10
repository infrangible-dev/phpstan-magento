# PHPStan for Magento modules

PHPStan configuration and rules of the [Infrangible](https://www.infrangible.dev) Magento 2 modules. They make PHPStan
report what PhpStorm reports, so that a module that passes PHPStan in CI also has no findings in PhpStorm, and they
let PHPStan analyse the classes that Magento generates.

- `magento.neon`: the configuration of the modules: level 9, the classes that Magento generates, the differences
  between the Magento versions and `rules.neon`
- `rules.neon`: the rules for the conventions of PhpStorm and the `@throws` tags as PhpStorm expects them, also usable
  without Magento

Supports Magento 2.4.6 to 2.4.9 (PHPStan 1.12, which Magento comes with) and PHPStan 2, with PHP 8.1 or newer.

## Usage

Require the package in `require-dev` of the module:

```json
"require-dev": {
    "infrangible/phpstan-magento": "~1.0.0"
}
```

Composer does not install `require-dev` of a required package, so the package has to be installed in the Magento
installation in which the module is checked: the checks of
[infrangible-dev/workflows](https://github.com/infrangible-dev/workflows) do it with the version of the module's
`require-dev`, the Anodosys development environment merges `require-dev` of the module into the installation.

`phpstan.neon` of the module includes `magento.neon` from the Magento installation next to the module (`/var/www/module`
and `/var/www/magento` in the development environment, `module` and `magento` in the checks of the workflows) and adds
its paths:

```neon
includes:
    - ../magento/vendor/infrangible/phpstan-magento/magento.neon
parameters:
    paths:
        - src
```

The Magento installation is taken from the environment variable `MAGENTO_ROOT`, by default `/var/www/magento`. PHPStan
runs from the installation:

```bash
cd /var/www/magento && vendor/bin/phpstan analyse -c /var/www/module/phpstan.neon
```

## Configuration (magento.neon)

- level 9, the `@throws` tags as PhpStorm expects them (missing and too wide tags; unchecked are `Error`,
  `LogicException`, `RuntimeException`, `PHPUnit\Exception` and Magento's `Zend_Db_Select_Exception`) and typed
  properties that are read before they are set (`setUp()` of tests and Magento's `_construct()` count as constructors)
- `bootstrap.php` loads the PHPStan autoloader of Magento and generates factories with Magento's own generator, so that
  `create()` returns the created class, and extension attributes (`OrderExtensionInterface`, ...) with the methods of
  the attributes that the `etc/extension_attributes.xml` files of Magento and the installed modules declare (also
  modules in `app/code` and modules with their code in `src`)
- `versions.php` adds what depends on the Magento version of the installation: the classes of the mail libraries
  that the installation does not have are not reported (Laminas Mail until 2.4.7, Symfony Mailer and Symfony Mime
  since 2.4.8; modules support both with code for each); before 2.4.8,
  `AbstractModel::_init()` and `load()` do not declare their `LocalizedException`, so a tag that 2.4.8 needs is not
  reported as too wide there; before 2.4.9, `Escaper::escapeHtml()` declares `string|array` as result also for a
  string, `stubs/Escaper.stub` declares the types of 2.4.9; with all versions, `stubs/AbstractItem.stub` declares the
  parent item of quote items as nullable (Magento declares it as always set, items without parent return null) and
  `stubs/ConfigurableFinalPriceBox.stub` the `Exception` of `hasSpecialPrice()` of configurable price boxes, which
  Magento declares since 2.4.8
- tests may declare `@throws ReflectionException` for reflection on classes they name themselves (classes in a
  namespace `Test`), which PhpStorm requires and PHPStan knows cannot be thrown; attributes of newer PHPUnit versions
  (`DataProvider`, `AllowMockObjectsWithoutExpectations`) are not reported with older ones

## Rules (rules.neon)

Each rule reports what a PhpStorm inspection reports, with the message of PhpStorm in quotes:

- `DefaultArgumentRule`: a literal as last argument that is the default value of the parameter ("Argument matches the
  parameter's default value")
- `OwnThrowsRule`: checked exceptions have to be in the `@throws` tag of the method itself, also when a parent method
  declares them (PHPStan inherits the tag, PhpStorm does not, for example in constructors of Magento models), and a
  `Throwable` that a called method declares, which PHPStan never reports itself
- `NeverThrownCatchRule`: a catch of a checked exception that no call of the try block declares ("Exception is never
  thrown in the corresponding try block"; not for `Exception` and `Throwable`, and not with
  `@noinspection PhpRedundantCatchClauseInspection` on the method or the try)
- `RedundantCastRule`: a cast of a value that already has the type of the cast ("Type cast is redundant"; types of
  docblocks count, as in PhpStorm, except for calls of methods with a body and without native return type, whose
  returned types PhpStorm also reads: these are reported only if every return statement returns a known value of the
  type (parameters, literals, casts, calls with declared types, `min()` and `max()` of such values), and except for PHP
  functions whose result can be false or null in the stubs of PhpStorm, which PHPStan narrows; where PhpStorm still reports a needed cast, keep it with
  `@noinspection PhpCastIsUnnecessaryInspection`)
- `OnlyImplementationInstanceofRule`: an `instanceof` check of a value whose declared type is an interface or abstract
  class of the module against the only class of the module that implements it, also with PHPUnit's
  `assertInstanceOf()` ("Condition is always 'true' because '$x' is evaluated at this point"; declare the needed
  methods in the interface instead)
- `LoopToArrayMapRule`: a foreach loop directly after `$x = [];` that only assigns one value per element to `$x[]` or
  `$x[$key]` ("Loop can be converted to an 'array_map()' call"), or whose only statement is an `if` without `else`
  that only assigns `$x[$key] = $value` ("Loop can be converted to an 'array_filter()' call")
- `RedundantUnusedParameterSuppressionRule`: `@noinspection PhpUnusedParameterInspection` on a method that overrides
  or implements a method of a parent class or an interface, that a subclass in the analysed code overrides, or that
  uses all its parameters ("Redundant suppression"; PhpStorm reports no unused parameters of such methods)
- `NarrowedPropertyAccessRule`: a property or method of the value of a property that only exists after an
  `instanceof` check of the property ("Potentially polymorphic call"; PhpStorm only narrows variables and properties
  of `$this`, assign the property to a variable first)
- `RedundantVarTagRule`: an inline `@var` tag of an assignment or a `foreach` loop that specifies the type the
  assigned value or the values of the loop already have, also by docblock ("@var tag specifies the type already
  inferred from source code"; not for calls with template types, which can depend on the Magento version, like
  `createBlock()` since 2.4.9)
- `TestDoubleInClosureRule`: a test double of PHPUnit created inside a closure (PhpStorm does not resolve the type of
  `createStub()` of a generated factory there and reports "Expected parameter of type 'XFactory', 'object&Stub|Stub'
  provided"; create it outside, for example in a helper method)
- `VariableClassTestDoubleCallRule`: a method of the tested class called on a test double of PHPUnit whose class is
  given by a variable, like `getMockBuilder($className)` (PhpStorm only knows the test double interface and reports
  "Method 'x' not found in MockObject"; create the test double with a literal class)
- `MagicMethodCallRule`: a method of a `DataObject` that only its magic `__call()` handles, also one declared by a
  `@method` tag, like `Product::getUrlKey()` (Magento derives the key from the method name and returns null for unknown
  keys without a warning; use `getData()` and `setData()` with the column name)
- `ClassStringInstanceofRule`: an `instanceof` check against a parameter whose `@param` tag declares it as
  `class-string`, like `@param class-string<T> $className` with `$instance instanceof $className` (PhpStorm then types
  the checked value as class-string and reports "Return value is expected to be 'object', '\class-string' returned";
  declare `@param string $className` and `@phpstan-param class-string<T> $className`)
- `SameParameterValueRule`: a parameter of a private method that all calls of the method pass the same constant value,
  like `createResource([7])` ("Parameter's value is always '[7]'"; use the value in the method). Methods that are also
  used as callables or named in strings are skipped
- `NumericStringKeyLoopRule`: a loop over the keys of an array literal with numeric string or bool keys, like
  `foreach (['30' => 30] as $value => $days)` (PHP turns the keys into integers, so PHPStan needs `(string)$value`,
  which PhpStorm reports as "Type cast is redundant"; loop over a list of pairs like `[['30', 30]]`)
- `MockObjectWithoutExpectationsRule`: a test class that creates mock objects of PHPUnit without configuring any
  expectation (`expects()` or `with()`) and without the attribute `#[AllowMockObjectsWithoutExpectations]`. PHPUnit 12,
  used in CI with PHP 8.5, reports a notice for every such test, older versions do not; use `createStub()` or add the
  attribute
- `GeneratedExtensionTestDoubleRule`: a method of a test double of a generated extension attributes interface (like
  `ProductOptionExtensionInterface`) configured with `method()`. The unit test bootstrap generates these interfaces
  without the extension attributes of the configuration, so the test passes in an installation and fails in CI ("Trying
  to configure method ... which cannot be configured because it does not exist"); use a plain object with the methods
- `SpreadArrayLiteralArgumentRule`: an unpacked array literal as argument that itself unpacks an array, like
  `new X(...[...$services, $other])` (PhpStorm counts every element of the literal as one argument and reports
  "Required parameters '$a, $b' missing"; pass the arguments explicitly)
- `VariableOnlyUsedInClosureRule`: a variable that is assigned once and then only passed by value to one closure with
  `use` ("Variable is only used inside closure"; assign it in the closure)
- `UnusedParameterRule`: a parameter that the method does not use ("Unused parameter"; not for methods that override
  another one or that a subclass in the analysed code overrides, methods without statements, which are hooks, and
  promoted constructor parameters; methods with a given signature, like the methods of plugins, suppress it with
  `@noinspection PhpUnusedParameterInspection`)
- `MissingParentConstructorCallRule`: a constructor that does not call the constructor of its parent class ("Missing
  parent constructor call"; skipping it on purpose needs `@noinspection PhpMissingParentConstructorInspection` with a
  reason)
- `RepeatedAssertionRule`: `assertTrue()`, `assertFalse()`, `assertNull()` or `assertNotNull()` of a method call like
  `$object->isX()` that was already asserted, without any use of `$object` in between ("Assertion is always 'false'
  because '$this->assertTrue($object->isX())' is already 'true' at this point"; PhpStorm does not see changes through
  other objects, assert the state through the object that changed it)
- `OverwrittenAssignmentRule`: an assignment to a variable whose value is overwritten before it is read ("Unused local
  variable. The value of the variable is overwritten immediately"): the next statement that uses the variable assigns
  it, or the first statement of a loop body that uses it assigns it and the variable is not used after the loop, or
  the branches of an if statement that use it assign it first, its conditions do not read it and it is not used after
  the if statement.
- `UnthrownReflectionExceptionRule` (with `ReflectionThrowsTagCollector` and `ReflectionThrowingCallCollector`):
  `ReflectionException` in the throws tag of a test method that calls nothing which declares it ("Exception
  'ReflectionException' is never thrown in the function"); PHPStan's own check of these tags is off for tests, since it
  narrows reflection of named classes, which PhpStorm does not
- `ReflectionInstanceReturnRule`: an instance created by `ReflectionClass::newInstance()`, `newInstanceArgs()` or
  `newInstanceWithoutConstructor()`, returned by a function with a class as native return type ("Return value is
  expected to be 'X', 'object|string' returned"; declare `object` and the class in the return tag)
- `TemplateTestDoubleReturnRule`: a test double of PHPUnit returned by a method whose return tag is one of its own
  template types ("Return type does not match the declared"; create the test doubles where they are used)
- `MissingReturnTypeRule`: a method without native return type, also in interfaces and traits ("Missing function's
  return type declaration"; not for constructors, destructors, `__clone()` and methods that return a resource).
- `UnnecessaryBoolCastRule`: a cast to `bool` or `boolval()` where PHP converts the value to bool itself: the
  conditions of `if`, `elseif`, `while`, `do-while` and of a ternary expression, the operands of `&&`, `||`, `and`,
  `or`, `xor` and `!` ("Unnecessary cast to '(bool)$x'"; not for the short ternary `?:`, which returns the condition)
- `UnnecessaryStringCastRule`: a cast to `string` where PHP converts the value to a string itself: the values of plain
  `%s` placeholders of `sprintf()` and `printf()` with a literal format, the operands of `.` and `.=`, and the values of
  `echo` and `print` ("Unnecessary cast to '(string)$x'"; only for scalar values, null and `Stringable` objects, which
  PHPStan accepts without the cast)
- `NarrowableMixedReturnTypeRule` (with `NarrowableMixedReturnTypeCollector`): a method with the native return type
  `mixed` whose returned values all have a type that PHP can declare, like `return 1;` ("Type can be narrowed to
  'int'"; not for methods that a subclass in the analysed code overrides, values of unknown type, `$this` and template
  types; a method that can end without return also returns null; keep `mixed` with
  `@noinspection PhpMixedReturnTypeCanBeReducedInspection`)
- `NarrowableMixedClosureReturnTypeRule` and `NarrowableMixedArrowFunctionReturnTypeRule`: the same for closures and
  arrow functions with the native return type
  `mixed`, like `fn(string $key): mixed => $key === 'a' ? [] : null` ("Type can be narrowed to '?array'"; keep
  `mixed` with the same `@noinspection` in a docblock of the closure)

`PhpStormThrowTypeExtension` adds the checked exceptions that the PHP stubs of PhpStorm declare to PHP's functions and
methods, for example `DOMException` of `DOMDocument::saveXML()`, so that missing `@throws` tags are reported as in
PhpStorm ("PHPDoc comment doesn't contain all the necessary @throws tags"). For other code it counts only the
exceptions of the called method's own `@throws` tag (or of its parent with `@inheritDoc`), not those PHPStan inherits
from a parent method, which PhpStorm reports as "Exception is never thrown in the function" (for example
`Collection::addFieldToFilter()` for its override in `AbstractDb`). An exception class that does not exist in the
analysed PHP version counts as `Exception`, for example `Random\RandomException` of `random_int()` with PHP 8.1.

`tools/generate-phpstorm-throws.py <phpstorm-stubs>` generates its list `src/phpstorm-throws.php` (also the functions
with results that can be false or null, and the parent classes of the classes that inherit listed methods) from a
checkout of https://github.com/JetBrains/phpstorm-stubs.

## Development

The rules run with PHPStan 1 (php-parser 4) and PHPStan 2 (php-parser 5), so they compare node types (`getType()`)
instead of using node classes that php-parser 5 deprecates. The checks of every push:

- PHPStan analyses the rules with themselves at level 9 (`phpstan.neon`), with PHPStan 1.12 and 2
- `tools/check-code-conventions.sh` of the workflows checks the rules and the shared PHP files (`bootstrap.php`,
  `versions.php`), which PHPStan does not analyse without a Magento installation: documented parameters, imports,
  readonly classes, no inline `@var` tags, no undefined variables and no calls with checked exceptions that PhpStorm
  would report
- Rector (syntax of PHP 8.1) and PHPCPD (duplicated code)

```bash
composer install
vendor/bin/phpstan analyse
```

A push to `main` with a new `version` in `composer.json` and its section in `CHANGELOG.md` releases the version when
the checks pass; the modules move to it with `phpstanPackageVersion` in `tools/sync-module-config.sh` of the workflows.

## License

MIT, see [LICENSE](LICENSE).
