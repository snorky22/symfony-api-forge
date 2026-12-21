<?php

namespace Snorky22\ApiForge\Dev\Dto;

use PHPStan\PhpDocParser\Ast\Type\ArrayTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\ParserException;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;

/**
 * Reads what the `@var` of an array property says about its items: `list<Money>` or `Money[]`. A property typed
 * `array` says no more by itself.
 */
final class DtoDocTypes
{
    private const SCALARS = [
        'string' => 'string', 'non-empty-string' => 'string', 'numeric-string' => 'string',
        'int' => 'int', 'integer' => 'int', 'positive-int' => 'int', 'non-negative-int' => 'int', 'negative-int' => 'int',
        'float' => 'float', 'bool' => 'bool', 'boolean' => 'bool',
    ];

    private readonly Lexer $lexer;
    private readonly PhpDocParser $parser;

    /** @var array<string, array{namespace: string, uses: array<string, string>}> */
    private array $names = [];

    public function __construct()
    {
        $config = new ParserConfig([]);
        $this->lexer = new Lexer($config);
        $constants = new ConstExprParser($config);
        $this->parser = new PhpDocParser($config, new TypeParser($config, $constants), $constants);
    }

    /**
     * The items of the list the `@var` of the property describes, null when it does not describe a list of something
     * (no `@var`, `array<string, mixed>`, `list<mixed>`).
     *
     * @return array{kind: 'scalar'|'object', type: string}|null the scalar type, or the class
     *
     * @throws \InvalidArgumentException
     */
    public function itemsOf(\ReflectionProperty $property): ?array
    {
        $doc = $property->getDocComment();
        if (false === $doc) {
            return null;
        }
        try {
            $vars = $this->parser->parse(new TokenIterator($this->lexer->tokenize($doc)))->getVarTagValues();
        } catch (ParserException) {
            return null;
        }
        if ([] === $vars) {
            return null;
        }

        $item = self::itemType($vars[0]->type);
        if (null === $item) {
            return null;
        }
        if ($item instanceof NullableTypeNode || ($item instanceof UnionTypeNode && self::hasNull($item))) {
            throw new \InvalidArgumentException('the items of a list cannot be null.');
        }
        if (!$item instanceof IdentifierTypeNode) {
            throw new \InvalidArgumentException(\sprintf('the items "%s" are not supported: a scalar or a class.', $item));
        }
        if (isset(self::SCALARS[$item->name])) {
            return ['kind' => 'scalar', 'type' => self::SCALARS[$item->name]];
        }
        if ('mixed' === $item->name) {
            return null;
        }

        return ['kind' => 'object', 'type' => $this->resolve($item->name, $property)];
    }

    private static function itemType(TypeNode $type): ?TypeNode
    {
        if ($type instanceof NullableTypeNode) {
            return self::itemType($type->type);
        }
        if ($type instanceof UnionTypeNode) {
            $others = array_values(array_filter($type->types, static fn (TypeNode $t): bool => !($t instanceof IdentifierTypeNode && 'null' === $t->name)));

            return 1 === \count($others) ? self::itemType($others[0]) : null;
        }
        if ($type instanceof ArrayTypeNode) {
            return $type->type;
        }
        if ($type instanceof GenericTypeNode && \in_array($type->type->name, ['list', 'non-empty-list'], true) && 1 === \count($type->genericTypes)) {
            return $type->genericTypes[0];
        }

        return null;
    }

    private static function hasNull(UnionTypeNode $union): bool
    {
        foreach ($union->types as $type) {
            if ($type instanceof IdentifierTypeNode && 'null' === $type->name) {
                return true;
            }
        }

        return false;
    }

    /**
     * The class a name in the `@var` stands for: written in full, imported with `use`, or in the namespace of the class.
     *
     * @return class-string
     *
     * @throws \InvalidArgumentException
     */
    private function resolve(string $name, \ReflectionProperty $property): string
    {
        $file = (string) $property->getDeclaringClass()->getFileName();
        $this->names[$file] ??= $this->namesOf((string) file_get_contents($file));
        ['namespace' => $namespace, 'uses' => $uses] = $this->names[$file];

        $first = explode('\\', $name, 2);
        $candidates = match (true) {
            str_starts_with($name, '\\') => [ltrim($name, '\\')],
            isset($uses[strtolower($first[0])]) => [$uses[strtolower($first[0])].(isset($first[1]) ? '\\'.$first[1] : '')],
            default => [('' === $namespace ? '' : $namespace.'\\').$name, $name],
        };
        foreach ($candidates as $candidate) {
            if (class_exists($candidate)) {
                return $candidate;
            }
        }

        throw new \InvalidArgumentException(\sprintf('the class "%s" of the @var is not found: write its full name, or import it with "use".', $name));
    }

    /**
     * @return array{namespace: string, uses: array<string, string>} the namespace, and the classes imported with `use` (by lowercase alias)
     */
    private function namesOf(string $code): array
    {
        $namespace = '';
        $uses = [];
        $tokens = token_get_all($code);
        $count = \count($tokens);
        for ($i = 0; $i < $count; ++$i) {
            $token = $tokens[$i];
            if (!\is_array($token)) {
                continue;
            }
            if (\in_array($token[0], [\T_CLASS, \T_INTERFACE, \T_TRAIT, \T_ENUM], true)) {
                break;
            }
            if (\T_NAMESPACE === $token[0] || \T_USE === $token[0]) {
                $text = '';
                for (++$i; $i < $count && ';' !== $tokens[$i] && '{' !== $tokens[$i]; ++$i) {
                    $text .= \is_array($tokens[$i]) && \T_WHITESPACE !== $tokens[$i][0] ? $tokens[$i][1] : (\is_array($tokens[$i]) ? ' ' : $tokens[$i]);
                }
                $text = trim($text);
                if (\T_NAMESPACE === $token[0]) {
                    $namespace = $text;
                } elseif (!str_starts_with($text, 'function ') && !str_starts_with($text, 'const ') && !str_contains($text, ',') && (!isset($tokens[$i]) || '{' !== $tokens[$i])) {
                    $parts = preg_split('/\s+as\s+/i', $text) ?: [$text];
                    $alias = $parts[1] ?? substr($parts[0], (int) strrpos('\\'.$parts[0], '\\'));
                    $uses[strtolower($alias)] = ltrim($parts[0], '\\');
                }
            }
        }

        return ['namespace' => $namespace, 'uses' => $uses];
    }
}
