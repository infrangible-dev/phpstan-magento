<?php

declare(strict_types=1);

/**
 * Configuration of PHPStan that depends on the Magento version of the installation (environment variable
 * MAGENTO_ROOT, by default the one of the Anodosys development environment), included by magento.neon.
 *
 * Magento 2.4.8 (magento/framework 103.0.8) declares the LocalizedException of AbstractModel::_init() and load(), older
 * versions do not. Modules declare it as 2.4.8 needs it, so with older versions the tag is reported as too wide; the
 * check stays strict with 2.4.8 and newer, which run the same code.
 *
 * Before Magento 2.4.9 (magento/framework 103.0.9), Escaper::escapeHtml() declares string|array as result, also for a
 * string; stubs/Escaper.stub declares the types of 2.4.9.
 *
 * The mail libraries differ: Magento 2.4.7 and older install Laminas Mail, 2.4.8 and newer Symfony Mailer and Symfony
 * Mime. Modules support both with code for each, so the errors about the classes of a library that is not installed
 * are ignored.
 *
 * With all versions, stubs/AbstractItem.stub declares the parent item of a quote item as nullable, Magento declares it
 * as always set, and stubs/ConfigurableFinalPriceBox.stub declares the Exception that hasSpecialPrice() of configurable
 * price boxes throws since Magento 2.4.8.
 *
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

$magentoRoot = rtrim(getenv('MAGENTO_ROOT') ?: '/var/www/magento', '/');
$installed = is_file($magentoRoot . '/vendor/composer/installed.php') ?
    include $magentoRoot . '/vendor/composer/installed.php' : [];
$frameworkVersion = $installed['versions']['magento/framework']['version'] ?? '';
// for example 103.0.6.0-patch15
$frameworkVersion = preg_replace('/^(\d+\.\d+\.\d+).*$/', '$1', $frameworkVersion);

$ignoreErrors = [];

if ($frameworkVersion !== '' && version_compare($frameworkVersion, '103.0.8', '<')) {
    $ignoreErrors[] = [
        'message'         => '#^Method .+ has Magento\\\\Framework\\\\Exception\\\\LocalizedException in PHPDoc @throws tag but it\'s not thrown\.$#',
        'reportUnmatched' => false
    ];
}

// the mail libraries differ between the Magento versions: 2.4.7 and older install Laminas Mail, 2.4.8 and newer
// Symfony Mailer and Symfony Mime; modules support both with code for each, which only runs if its library is installed
$optionalPackages = [
    'laminas/laminas-mail' => 'Laminas\\\\Mail\\\\',
    'symfony/mailer'       => 'Symfony\\\\Component\\\\Mailer\\\\',
    'symfony/mime'         => 'Symfony\\\\Component\\\\Mime\\\\'
];

foreach ($optionalPackages as $package => $namespacePattern) {
    if ($installed !== [] && !isset($installed['versions'][$package])) {
        $ignoreErrors[] = [
            'message'         => '#' . $namespacePattern . '#',
            'reportUnmatched' => false
        ];
    }
}

$stubFiles = [__DIR__ . '/stubs/AbstractItem.stub', __DIR__ . '/stubs/ConfigurableFinalPriceBox.stub'];

if ($frameworkVersion !== '' && version_compare($frameworkVersion, '103.0.9', '<')) {
    $stubFiles[] = __DIR__ . '/stubs/Escaper.stub';
}

return ['parameters' => ['ignoreErrors' => $ignoreErrors, 'stubFiles' => $stubFiles]];
