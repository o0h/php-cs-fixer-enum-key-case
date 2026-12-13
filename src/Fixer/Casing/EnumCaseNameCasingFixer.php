<?php

declare(strict_types=1);

namespace O0h\PhpCsFixerEnumKeyCase\Fixer\Casing;

use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;

final class EnumCaseNameCasingFixer implements FixerInterface
{
    public function getName(): string
    {
        return 'O0h/enum_case_name_casing';
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(
            'Enum case names must be in PascalCase.',
            [
                new CodeSample(
                    <<<'PHP'
                        <?php
                        enum Suit: string
                        {
                            case HEARTS = 'hearts';
                            case black_spades = 'black_spades';

                            public const DEFAULT = self::HEARTS;
                        }

                        PHP,
                ),
            ],
            null,
            'Risky because references from outside the enum body are not updated, and the value of the `name` property changes.',
        );
    }

    /**
     * Must run before OrderedClassElementsFixer, which can sort cases by name.
     */
    public function getPriority(): int
    {
        return 66;
    }

    public function isRisky(): bool
    {
        return true;
    }

    public function supports(\SplFileInfo $file): bool
    {
        return true;
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isAllTokenKindsFound([\T_ENUM, \T_CASE]);
    }

    public function fix(\SplFileInfo $file, Tokens $tokens): void
    {
        foreach ($tokens as $index => $token) {
            if ($token->isGivenKind(\T_ENUM)) {
                $this->fixEnum($tokens, $index);
            }
        }
    }

    private function fixEnum(Tokens $tokens, int $enumIndex): void
    {
        $enumNameIndex = $tokens->getNextMeaningfulToken($enumIndex);
        $openIndex = $tokens->getNextTokenOfKind($enumIndex, ['{']);
        if (null === $enumNameIndex || null === $openIndex) {
            return;
        }
        $closeIndex = $this->findBlockEnd($tokens, $openIndex);

        [$caseNames, $constantNames] = $this->collectMembers($tokens, $openIndex, $closeIndex);
        $renames = $this->buildRenames($caseNames, $constantNames);
        if ([] === $renames) {
            return;
        }

        foreach ($caseNames as $index => $name) {
            if (isset($renames[$name])) {
                $this->rename($tokens, $index, $renames[$name]);
            }
        }

        $this->renameReferences($tokens, $openIndex, $closeIndex, $tokens[$enumNameIndex]->getContent(), $renames);
    }

    /**
     * Cases and constants share one namespace, so both are needed to detect conflicts.
     *
     * @return array{array<int, string>, list<string>} case names by token index, and constant names
     */
    private function collectMembers(Tokens $tokens, int $openIndex, int $closeIndex): array
    {
        $caseNames = [];
        $constantNames = [];

        for ($index = $openIndex + 1; $index < $closeIndex; ++$index) {
            $token = $tokens[$index];

            // Only direct members matter: skip method bodies (which may contain `switch`), arguments, arrays, etc.
            if (true === (Tokens::detectBlockType($token)['isStart'] ?? false)) {
                $index = $this->findBlockEnd($tokens, $index);

                continue;
            }

            if ($token->isGivenKind(\T_CASE)) {
                // Not necessarily T_STRING: semi-reserved keywords such as `DEFAULT` or `LIST` are valid names.
                $nameIndex = $tokens->getNextMeaningfulToken($index);
                \assert(null !== $nameIndex);
                $caseNames[$nameIndex] = $tokens[$nameIndex]->getContent();
            } elseif ($token->equals('=')) {
                $nameIndex = $tokens->getPrevMeaningfulToken($index);
                \assert(null !== $nameIndex);
                if (!isset($caseNames[$nameIndex])) {
                    $constantNames[] = $tokens[$nameIndex]->getContent();
                }
            }
        }

        return [$caseNames, $constantNames];
    }

    /**
     * @param array<int, string> $caseNames
     * @param list<string>       $constantNames
     *
     * @return array<string, string> new names by current name
     */
    private function buildRenames(array $caseNames, array $constantNames): array
    {
        $pascalCaseNames = [];
        foreach ($caseNames as $name) {
            $pascalCaseNames[$name] = $this->toPascalCase($name);
        }

        $usages = array_count_values([...array_values($pascalCaseNames), ...$constantNames]);

        return array_filter(
            $pascalCaseNames,
            static fn(string $newName, int|string $name): bool => $newName !== $name && 1 === $usages[$newName],
            \ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Returns the name unchanged when it cannot be converted into a valid case name.
     */
    private function toPascalCase(string $name): string
    {
        // Letter case of non-ASCII names cannot be determined reliably.
        if (1 !== preg_match('/^\w+$/', $name)) {
            return $name;
        }

        $pascalCaseName = implode('', array_map($this->capitalizeWord(...), explode('_', $name)));

        // `A_B` becomes `AB`, which would be taken for an acronym on the next run. Convert it now to stay idempotent.
        $pascalCaseName = $this->capitalizeWord($pascalCaseName);

        // `class` is the only reserved name for constants and cases.
        if (1 !== preg_match('/^[A-Z]/', $pascalCaseName) || 'Class' === $pascalCaseName) {
            return $name;
        }

        return $pascalCaseName;
    }

    private function capitalizeWord(string $word): string
    {
        $hasLowercase = 1 === preg_match('/[a-z]/', $word);

        return ucfirst($hasLowercase ? $word : strtolower($word));
    }

    /**
     * @param array<string, string> $renames
     */
    private function renameReferences(Tokens $tokens, int $openIndex, int $closeIndex, string $enumName, array $renames): void
    {
        $anonymousClassEndIndex = $openIndex;

        for ($index = $openIndex + 1; $index < $closeIndex; ++$index) {
            if ($tokens[$index]->isGivenKind(\T_CLASS) && $index > $anonymousClassEndIndex) {
                $anonymousClassOpenIndex = $this->findAnonymousClassOpen($tokens, $index);
                $anonymousClassEndIndex = $this->findBlockEnd($tokens, $anonymousClassOpenIndex);
                // Constructor arguments are still evaluated in the scope of the enum.
                $this->renameReferences($tokens, $index, $anonymousClassOpenIndex, $enumName, $renames);
                $index = $anonymousClassOpenIndex;

                continue;
            }

            if (!$tokens[$index]->isGivenKind(\T_DOUBLE_COLON)) {
                continue;
            }

            $classIndex = $tokens->getPrevMeaningfulToken($index);
            $nameIndex = $tokens->getNextMeaningfulToken($index);
            \assert(null !== $classIndex && null !== $nameIndex);

            $newName = $renames[$tokens[$nameIndex]->getContent()] ?? null;
            if (null === $newName) {
                continue;
            }

            // Inside an anonymous class, `self` and `static` do not point to the enum.
            $classNames = $index < $anonymousClassEndIndex ? [$enumName] : [$enumName, 'self', 'static'];
            if (!\in_array(strtolower($tokens[$classIndex]->getContent()), array_map(strtolower(...), $classNames), true)) {
                continue;
            }

            $beforeClassIndex = $tokens->getPrevMeaningfulToken($classIndex);
            $afterNameIndex = $tokens->getNextMeaningfulToken($nameIndex);
            \assert(null !== $beforeClassIndex && null !== $afterNameIndex);

            $isQualified = $tokens[$beforeClassIndex]->isGivenKind(\T_NS_SEPARATOR);
            $isMethodCall = $tokens[$afterNameIndex]->equals('(');
            if (!$isQualified && !$isMethodCall) {
                $this->rename($tokens, $nameIndex, $newName);
            }
        }
    }

    private function findAnonymousClassOpen(Tokens $tokens, int $classIndex): int
    {
        $nextIndex = $tokens->getNextMeaningfulToken($classIndex);
        \assert(null !== $nextIndex);

        if ($tokens[$nextIndex]->equals('(')) {
            $nextIndex = $this->findBlockEnd($tokens, $nextIndex);
        }

        $openIndex = $tokens[$nextIndex]->equals('{') ? $nextIndex : $tokens->getNextTokenOfKind($nextIndex, ['{']);
        \assert(null !== $openIndex);

        return $openIndex;
    }

    private function findBlockEnd(Tokens $tokens, int $startIndex): int
    {
        $block = Tokens::detectBlockType($tokens[$startIndex]);
        \assert(null !== $block);

        return $tokens->findBlockEnd($block['type'], $startIndex);
    }

    private function rename(Tokens $tokens, int $index, string $newName): void
    {
        $token = $tokens[$index];
        $isSameKind = 0 === strcasecmp($token->getContent(), $newName);

        $tokens[$index] = new Token([$isSameKind ? $token->getId() ?? \T_STRING : \T_STRING, $newName]);
    }
}
