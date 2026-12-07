<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;

// Rector keeps the code in line with the PHP, Symfony, Doctrine, Twig and PHPUnit versions read from
// composer.json. `vendor/bin/rector` applies, `--dry-run` checks (pre-commit hook and CI).
// It reads the compiled container: `bin/console cache:warmup --env=dev` first.
// A rule that breaks behaviour goes in withSkip() with its reason.
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/bin',
        __DIR__.'/config',
        __DIR__.'/public',
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withRootFiles()
    ->withSkip([
        __DIR__.'/config/bundles.php',
        __DIR__.'/config/reference.php',
        __DIR__.'/tests/bootstrap.php',
        // Rewritten by importmap:require and by recipe updates.
        __DIR__.'/importmap.php',
        __DIR__.'/config/preload.php',
        __DIR__.'/public/index.php',
        // The tests call PHPUnit assertions statically (self::assert…), as php-cs-fixer's
        // @Symfony set expects.
        PreferPHPUnitThisCallRector::class,
        // Promoting an entity's mapped properties buries the Doctrine attributes in the
        // constructor's signature: they stay declared as properties.
        ClassPropertyAssignToConstructorPromotionRector::class => [__DIR__.'/src/Entity'],
        // An empty #[LiveListener] method is how a Live Component re-renders on an event
        // (SessionExerciseCard::refresh()): it is not dead code.
        RemoveEmptyClassMethodRector::class => [__DIR__.'/src/Twig/Components'],
    ])
    ->withCache(__DIR__.'/var/cache/rector')
    ->withSymfonyContainerXml(__DIR__.'/var/cache/dev/App_KernelDevDebugContainer.xml')
    ->withPhpSets()
    ->withComposerBased(twig: true, doctrine: true, phpunit: true, symfony: true)
    ->withAttributesSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        phpunitCodeQuality: true,
        doctrineCodeQuality: true,
        symfonyCodeQuality: true,
        symfonyConfigs: true,
    )
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
