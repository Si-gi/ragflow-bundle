<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;

/*
 * Standard configuration for a reusable Symfony bundle.
 *
 * - PHP sets follow the "php" constraint of composer.json (>= 8.1).
 * - No composer-based Symfony/Twig/PHPUnit upgrade sets: a bundle supports a range of
 *   versions (Symfony 6.4 to 8.x), and these sets target the installed (newest) one,
 *   which would break the lowest supported versions. Upgrade sets are applied
 *   deliberately when the lowest supported version is raised.
 * - Coding style is left to PHP-CS-Fixer. PreferPHPUnitThisCallRector is skipped because
 *   the @Symfony ruleset of PHP-CS-Fixer enforces self::assert*() calls.
 */
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/config',
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withRootFiles()
    ->withPhpSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
        phpunitCodeQuality: true,
        symfonyCodeQuality: true,
    )
    ->withAttributesSets(symfony: true, phpunit: true)
    ->withImportNames(importShortClasses: false, removeUnusedImports: true)
    ->withSkip([
        PreferPHPUnitThisCallRector::class,
    ]);
