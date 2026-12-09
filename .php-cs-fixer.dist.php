<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in(array_filter(
        array_map(static fn (string $d): string => __DIR__ . '/' . $d, ['src', 'bin', 'public', 'tests', 'templates']),
        'is_dir',
    ))
    ->exclude(['assets'])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS2.0' => true,
        'declare_strict_types' => true,
        'no_unused_imports' => true,
        'ordered_imports' => true,
        'single_quote' => true,
        'array_syntax' => ['syntax' => 'short'],
    ])
    ->setFinder($finder);
