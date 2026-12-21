<?php

namespace Snorky22\ApiForge\Dev\Dto;

use Snorky22\ApiForge\Core\Dto\Key;

use function Symfony\Component\String\u;

/**
 * Reads a DTO class the user wrote (typed public properties, no methods), and the classes its properties use.
 *
 * Strict: a property it cannot read is an error that names it, never a guess.
 */
final class DtoAnalyzer
{
    private const SCALARS = ['string', 'int', 'float', 'bool'];

    public function __construct(private readonly string $projectDir, private readonly DtoDocTypes $docTypes = new DtoDocTypes())
    {
    }

    /**
     * @return list<DtoClass> each class after the ones it uses; the class asked for is the last
     *
     * @throws \InvalidArgumentException
     */
    public function analyze(string $class): array
    {
        $classes = [];
        $this->visit(ltrim($class, '\\'), $classes, null);

        return array_values($classes);
    }

    /**
     * @param array<string, DtoClass|null> $classes by class name; null while the class is being read (a class may hold itself)
     *
     * @throws \InvalidArgumentException
     */
    private function visit(string $class, array &$classes, ?string $usedBy): void
    {
        if (\array_key_exists($class, $classes)) {
            return;
        }
        $classes[$class] = null;

        $reflection = $this->reflect($class, $usedBy);
        $fields = [];
        $uses = [];
        foreach ($reflection->getProperties() as $property) {
            if ($property->isStatic()) {
                continue;
            }
            try {
                $field = $this->field($property);
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException(\sprintf('%s::$%s: %s', $reflection->getName(), $property->getName(), $e->getMessage()), 0, $e);
            }
            $fields[] = $field;
            if (null !== $field->class) {
                $uses[] = $field->class;
            }
        }
        if ([] === $fields) {
            throw new \InvalidArgumentException(\sprintf('%s has no property: write the typed public properties first.', $reflection->getName()));
        }

        foreach (array_unique($uses) as $used) {
            $this->visit($used, $classes, $reflection->getName());
        }

        // Removed and added again: the classes it uses are before it
        unset($classes[$class]);
        $classes[$class] = new DtoClass($reflection->getName(), $reflection->getShortName(), (string) $reflection->getFileName(), $fields);
    }

    /**
     * @return \ReflectionClass<object>
     *
     * @throws \InvalidArgumentException
     */
    private function reflect(string $class, ?string $usedBy): \ReflectionClass
    {
        $by = null === $usedBy ? '' : \sprintf(' (used by %s)', $usedBy);
        if (!class_exists($class)) {
            throw new \InvalidArgumentException(\sprintf('The class "%s"%s is not found: check its namespace and that it can be autoloaded.', $class, $by));
        }

        $reflection = new \ReflectionClass($class);
        $file = $reflection->getFileName();
        if ($reflection->isEnum()) {
            throw new \InvalidArgumentException(\sprintf('%s%s is an enum: only classes of properties are supported.', $class, $by));
        }
        if ($reflection->isInternal() || false === $file) {
            throw new \InvalidArgumentException(\sprintf('%s%s is a PHP class: use a class of your own.', $class, $by));
        }
        if (!$reflection->isInstantiable() || $reflection->isAnonymous()) {
            throw new \InvalidArgumentException(\sprintf('%s%s cannot be instantiated: it must be a concrete class.', $class, $by));
        }
        $vendor = realpath($this->projectDir.'/vendor');
        if (false !== $vendor && str_starts_with((string) realpath($file), $vendor.'/')) {
            throw new \InvalidArgumentException(\sprintf('%s%s is in vendor/: api-forge writes in your classes only.', $class, $by));
        }
        if (($constructor = $reflection->getConstructor()) && $constructor->getNumberOfRequiredParameters() > 0) {
            throw new \InvalidArgumentException(\sprintf('%s%s has a constructor with required arguments: write plain properties, without a constructor.', $class, $by));
        }

        return $reflection;
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function field(\ReflectionProperty $property): DtoField
    {
        if (!$property->isPublic()) {
            throw new \InvalidArgumentException('the property is not public.');
        }
        $type = $property->getType();
        if (null === $type) {
            throw new \InvalidArgumentException('the property has no type.');
        }

        $name = $property->getName();
        $key = ($attribute = $property->getAttributes(Key::class)[0] ?? null) ? $attribute->newInstance()->name : u($name)->snake()->toString();

        $optional = false;
        if ($property->hasDefaultValue()) {
            if (null !== $property->getDefaultValue()) {
                throw new \InvalidArgumentException('only "= null" is supported as a default value (the key may be absent).');
            }
            $optional = true;
        }

        [$kind, $nullable, $types, $class] = $this->kind($property, $type);

        return new DtoField($key, $name, $kind, $optional, $nullable, $types, $class);
    }

    /**
     * @return array{string, bool, list<string>, ?string} the kind, whether null is allowed, the scalar types, the class
     *
     * @throws \InvalidArgumentException
     */
    private function kind(\ReflectionProperty $property, \ReflectionType $type): array
    {
        if ($type instanceof \ReflectionIntersectionType) {
            throw new \InvalidArgumentException('an intersection type is not supported.');
        }

        if ($type instanceof \ReflectionUnionType) {
            $nullable = false;
            $types = [];
            foreach ($type->getTypes() as $member) {
                if (!$member instanceof \ReflectionNamedType || (!\in_array($member->getName(), [...self::SCALARS, 'null'], true))) {
                    throw new \InvalidArgumentException(\sprintf('the type "%s" mixes types: only scalars can be combined (int|string).', $type));
                }
                'null' === $member->getName() ? $nullable = true : $types[] = $member->getName();
            }

            return [DtoField::SCALAR, $nullable, $types, null];
        }

        \assert($type instanceof \ReflectionNamedType);
        $name = $type->getName();
        $nullable = $type->allowsNull();

        if (\in_array($name, self::SCALARS, true)) {
            return [DtoField::SCALAR, $nullable, [$name], null];
        }
        if ('mixed' === $name) {
            return [DtoField::MIXED, true, [], null];
        }
        if ('array' === $name) {
            $items = $this->docTypes->itemsOf($property);
            if (null === $items) {
                return [DtoField::ARRAY, $nullable, [], null];
            }

            return 'scalar' === $items['kind']
                ? [DtoField::SCALAR_LIST, $nullable, [$items['type']], null]
                : [DtoField::OBJECT_LIST, $nullable, [], $items['type']];
        }
        if (!$type->isBuiltin()) {
            $class = match ($name) {
                'self' => $property->getDeclaringClass()->getName(),
                'static' => throw new \InvalidArgumentException('"static" is not supported as a type.'),
                default => $name,
            };

            return [DtoField::OBJECT, $nullable, [], $class];
        }

        throw new \InvalidArgumentException(\sprintf('the type "%s" is not supported (string, int, float, bool, mixed, array, or a class).', $name));
    }
}
