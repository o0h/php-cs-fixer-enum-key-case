<?php

declare(strict_types=1);

use O0h\PhpCsFixerEnumKeyCase\Fixer\Casing\EnumCaseNameCasingFixer;
use PhpCsFixer\Config;
use PhpCsFixer\Finder;

return (new Config())
    ->registerCustomFixers([new EnumCaseNameCasingFixer()])
    ->setRiskyAllowed(true)
    ->setRules([
        '@PhpCsFixer' => true,
        '@PhpCsFixer:risky' => true,
        '@PER-CS' => true,
        '@PER-CS:risky' => true,
        'native_constant_invocation' => true,
        'O0h/enum_case_name_casing' => true,
        'php_unit_test_case_static_method_calls' => ['call_type' => 'this'],
    ])
    ->setFinder(Finder::create()->in([__DIR__ . '/src', __DIR__ . '/tests'])->append([__FILE__]))
;
