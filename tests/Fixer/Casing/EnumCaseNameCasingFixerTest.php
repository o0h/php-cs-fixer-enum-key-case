<?php

declare(strict_types=1);

namespace O0h\PhpCsFixerEnumKeyCase\Tests\Fixer\Casing;

use O0h\PhpCsFixerEnumKeyCase\Fixer\Casing\EnumCaseNameCasingFixer;
use PhpCsFixer\Fixer\ClassNotation\OrderedClassElementsFixer;
use PhpCsFixer\FixerNameValidator;
use PhpCsFixer\Linter\TokenizerLinter;
use PhpCsFixer\Tokenizer\Tokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(EnumCaseNameCasingFixer::class)]
final class EnumCaseNameCasingFixerTest extends TestCase
{
    public function testNameIsValidForCustomFixer(): void
    {
        $this->assertTrue((new FixerNameValidator())->isValid((new EnumCaseNameCasingFixer())->getName(), true));
    }

    public function testIsRisky(): void
    {
        $fixer = new EnumCaseNameCasingFixer();

        $this->assertTrue($fixer->isRisky());
        $this->assertNotNull($fixer->getDefinition()->getRiskyDescription());
    }

    public function testRunsBeforeCasesAreSorted(): void
    {
        $this->assertGreaterThan(
            (new OrderedClassElementsFixer())->getPriority(),
            (new EnumCaseNameCasingFixer())->getPriority(),
        );
    }

    public function testCodeSampleIsChanged(): void
    {
        foreach ((new EnumCaseNameCasingFixer())->getDefinition()->getCodeSamples() as $sample) {
            $this->assertNotSame($sample->getCode(), $this->fix($sample->getCode()));
        }
    }

    #[DataProvider('provideCaseNameCases')]
    public function testCaseName(string $expected, string $name): void
    {
        $this->assertFixed("<?php enum Foo { case {$expected}; }", "<?php enum Foo { case {$name}; }");
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideCaseNameCases(): iterable
    {
        yield 'PascalCase' => ['FooBar', 'FooBar'];

        yield 'UPPER_CASE' => ['FooBar', 'FOO_BAR'];

        yield 'single upper word' => ['Foo', 'FOO'];

        yield 'snake_case' => ['FooBar', 'foo_bar'];

        yield 'camelCase' => ['FooBar', 'fooBar'];

        yield 'Pascal_Snake' => ['FooBar', 'Foo_Bar'];

        yield 'mixed words' => ['HttpErrorCode', 'HTTP_error_Code'];

        yield 'redundant underscores' => ['FooBar', '__FOO__BAR_'];

        yield 'one letter' => ['A', 'a'];

        yield 'one letter words' => ['Ab', 'A_B'];

        yield 'digits' => ['Version81', 'VERSION_8_1'];

        yield 'acronym in PascalCase is ambiguous' => ['HTTPError', 'HTTPError'];

        yield 'semi-reserved keyword' => ['Default', 'DEFAULT'];

        yield 'another semi-reserved keyword' => ['List', 'list'];

        yield 'function keyword' => ['Function', 'FUNCTION'];

        yield 'keyword with underscore' => ['IncludeOnce', 'INCLUDE_ONCE'];

        yield 'would start with a digit' => ['_1', '_1'];

        yield 'only underscores' => ['__', '__'];

        yield 'would be the reserved name' => ['CLASS_', 'CLASS_'];

        yield 'non-ASCII' => ['ÉTÉ_日本', 'ÉTÉ_日本'];
    }

    #[DataProvider('provideFixCases')]
    public function testFix(string $expected, ?string $input = null): void
    {
        $this->assertFixed($expected, $input ?? $expected);
    }

    /**
     * @return iterable<string, array{0: string, 1?: string}>
     */
    public static function provideFixCases(): iterable
    {
        yield 'backed enum keeps values, comments and attributes' => [
            <<<'PHP'
                <?php
                enum Foo: string implements Bar
                {
                    #[Baz('FOO_BAR')]
                    case /* FOO */ FooBar = 'FOO_BAR';
                    case Qux = self::FooBar->value . 'QUX';
                }
                PHP,
            <<<'PHP'
                <?php
                enum Foo: string implements Bar
                {
                    #[Baz('FOO_BAR')]
                    case /* FOO */ FOO_BAR = 'FOO_BAR';
                    case QUX = self::FOO_BAR->value . 'QUX';
                }
                PHP,
        ];

        yield 'references in the enum body' => [
            <<<'PHP'
                <?php
                enum Foo
                {
                    case Bar;
                    case Default;
                    const BAZ = self::Bar;
                    public static function BAR(): self { return self::Bar; }
                    public function f(self $x = self::Default): mixed
                    {
                        Other::BAR;
                        \Foo::BAR;
                        self::BAR();
                        BAR;
                        return match ($this) { static::Bar => Foo::Bar->name, SELF :: Default => foo::Default };
                    }
                }
                PHP,
            <<<'PHP'
                <?php
                enum Foo
                {
                    case BAR;
                    case DEFAULT;
                    const BAZ = self::BAR;
                    public static function BAR(): self { return self::BAR; }
                    public function f(self $x = self::DEFAULT): mixed
                    {
                        Other::BAR;
                        \Foo::BAR;
                        self::BAR();
                        BAR;
                        return match ($this) { static::BAR => Foo::BAR->name, SELF :: DEFAULT => foo::DEFAULT };
                    }
                }
                PHP,
        ];

        yield 'anonymous class has its own self' => [
            <<<'PHP'
                <?php
                enum Foo
                {
                    case Bar;
                    public function f(): array
                    {
                        $x = new class(self::Bar, fn () => match (true) { default => self::Bar }) {
                            const BAR = 1;
                            public function __construct(public $a = self::BAR, public $b = Foo::Bar) {}
                            public function g() { return new class { const BAR = 2; public $c = self::BAR; }; }
                            public function h() { return self::BAR; }
                        };
                        $y = new class { const BAR = 3; public $d = self::BAR; };
                        return [$x::class, self::Bar];
                    }
                }
                PHP,
            <<<'PHP'
                <?php
                enum Foo
                {
                    case BAR;
                    public function f(): array
                    {
                        $x = new class(self::BAR, fn () => match (true) { default => self::BAR }) {
                            const BAR = 1;
                            public function __construct(public $a = self::BAR, public $b = Foo::BAR) {}
                            public function g() { return new class { const BAR = 2; public $c = self::BAR; }; }
                            public function h() { return self::BAR; }
                        };
                        $y = new class { const BAR = 3; public $d = self::BAR; };
                        return [$x::class, self::BAR];
                    }
                }
                PHP,
        ];

        yield 'switch is not touched' => [
            <<<'PHP'
                <?php
                enum Foo
                {
                    case Bar;
                    public function f($x) { switch ($x) { case FOO_BAR: return 1; case self::Bar: return 2; } }
                }
                switch ($x) { case FOO_BAR: break; }
                PHP,
            <<<'PHP'
                <?php
                enum Foo
                {
                    case BAR;
                    public function f($x) { switch ($x) { case FOO_BAR: return 1; case self::BAR: return 2; } }
                }
                switch ($x) { case FOO_BAR: break; }
                PHP,
        ];

        yield 'multiple enums are independent' => [
            '<?php enum A { case Foo; const X = self::Foo; } enum B { const FOO = 1; const X = self::FOO; case Bar; }',
            '<?php enum A { case FOO; const X = self::FOO; } enum B { const FOO = 1; const X = self::FOO; case BAR; }',
        ];

        yield 'references outside the enum body are not touched' => [
            '<?php enum Foo { case Bar; } class Baz { const BAR = 1; const A = self::BAR; const B = Foo::BAR; }',
            '<?php enum Foo { case BAR; } class Baz { const BAR = 1; const A = self::BAR; const B = Foo::BAR; }',
        ];

        yield 'conflict with another case' => [
            '<?php enum Foo { case FOO_BAR; case FooBar; case Baz; const X = self::FOO_BAR; }',
            '<?php enum Foo { case FOO_BAR; case FooBar; case BAZ; const X = self::FOO_BAR; }',
        ];

        yield 'cases converted to the same name' => [
            '<?php enum Foo { case FOO_BAR; case foo_bar; }',
        ];

        yield 'conflict with constants' => [
            '<?php enum Foo { case BAR; case BAZ; const A = [1, 2], Bar = 1; private const Baz = 2; }',
        ];

        yield 'no enum' => [
            '<?php class Foo { const FOO_BAR = 1; function enum($x) { switch ($x) { case FOO_BAR: return 1; } } }',
        ];
    }

    private function assertFixed(string $expected, string $input): void
    {
        $linter = new TokenizerLinter();
        $linter->lintSource($input)->check();
        $linter->lintSource($expected)->check();

        $this->assertSame($expected, $this->fix($input));
        $this->assertSame($expected, $this->fix($expected), 'The fixer must be idempotent.');
    }

    private function fix(string $code): string
    {
        Tokens::clearCache();
        $tokens = Tokens::fromCode($code);
        $fixer = new EnumCaseNameCasingFixer();

        if ($fixer->isCandidate($tokens)) {
            $fixer->fix(new \SplFileInfo(__FILE__), $tokens);
        }

        return $tokens->generateCode();
    }
}
