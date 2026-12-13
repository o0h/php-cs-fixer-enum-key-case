# php-cs-fixer-enum-key-case

[![CI](https://github.com/o0h/php-cs-fixer-enum-key-case/actions/workflows/ci.yml/badge.svg)](https://github.com/o0h/php-cs-fixer-enum-key-case/actions/workflows/ci.yml)

A custom fixer for [PHP CS Fixer](https://github.com/PHP-CS-Fixer/PHP-CS-Fixer) that converts enum case names to PascalCase.

> Enum case declarations MUST use PascalCase capitalization.
>
> — [PER Coding Style, 9. Enumerations](https://www.php-fig.org/per/coding-style/#9-enumerations)

```diff
 <?php
 enum Suit: string
 {
-    case HEARTS = 'hearts';
-    case black_spades = 'black_spades';
+    case Hearts = 'hearts';
+    case BlackSpades = 'black_spades';

-    public const DEFAULT = self::HEARTS;
+    public const DEFAULT = self::Hearts;
 }
```

## Installation

Requires PHP 8.1 or later.

```bash
composer require --dev o0h/php-cs-fixer-enum-key-case
```

## Usage

Register the fixer and enable the rule in your `.php-cs-fixer.dist.php`.
The rule is risky, so risky rules must be allowed.

```php
<?php

return (new PhpCsFixer\Config())
    ->registerCustomFixers([
        new O0h\PhpCsFixerEnumKeyCase\Fixer\Casing\EnumCaseNameCasingFixer(),
    ])
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS' => true,
        'O0h/enum_case_name_casing' => true,
    ])
;
```

If PHP CS Fixer is installed via [`php-cs-fixer/shim`](https://github.com/PHP-CS-Fixer/shim), the project's autoloader is not used.
Load the class at the top of the config file:

```php
require_once __DIR__ . '/vendor/o0h/php-cs-fixer-enum-key-case/src/Fixer/Casing/EnumCaseNameCasingFixer.php';
```

## Why is it risky?

PHP CS Fixer processes one file at a time, so this rule only updates the declaration and the references
**inside the enum body** (`self::FOO`, `static::FOO` and `Suit::FOO`). You need to update the following yourself:

- references from anywhere else, such as `Suit::HEARTS` in another class, even in the same file
- names in strings and PHPDoc, such as `constant('Suit::HEARTS')` or `@see Suit::HEARTS`
- anything that depends on the `name` property, such as names stored in a database

The values of backed enums are never changed. A static analyser such as PHPStan helps to find the remaining references.

## Conversion rules

| Before            | After             | Note                                                                  |
|-------------------|-------------------|-----------------------------------------------------------------------|
| `FOO_BAR`         | `FooBar`          |                                                                       |
| `foo_bar`         | `FooBar`          |                                                                       |
| `fooBar`          | `FooBar`          |                                                                       |
| `HTTP_ERROR`      | `HttpError`       | PER-CS recommends treating acronyms like regular words                |
| `URL`             | `Url`             | Same as above                                                         |
| `HTTPError`       | `HTTPError`       | Left as is: word boundaries in an already capitalized name are unclear |
| `VERSION_8_1`     | `Version81`       | Underscores between digits are removed as well                        |

A case is left as is when it cannot be renamed safely:

- the new name is already used by another case or constant of the enum, or two cases would get the same name
- the new name would not be valid (`_1`, `CLASS_`)
- the name contains non-ASCII characters

Constants in enums are not changed, because PER-CS allows both PascalCase and UPPER_CASE for them.

## Development

```bash
composer install
composer test
composer stan
composer cs
```

## License

[MIT](LICENSE)
