<?php

namespace Snorky22\ApiForge\Core\Dto;

/**
 * Reads and checks one key of the decoded JSON for the classes written by api-forge:make:dto. Which key goes to which
 * property is in the generated class; this only checks the types, and says where it went wrong.
 *
 * An optional key that is absent gives null, and so does a null that the shape allows. A required key that is
 * absent is an error.
 */
final class Fields
{
    /**
     * @param array<string, mixed> $data
     * @param list<string>         $types the scalar types the shape allows: string, int, float, bool
     */
    public static function scalar(array $data, string $key, array $types, bool $nullable = false, bool $optional = false): string|int|float|bool|null
    {
        if (self::isNull($data, $key, $nullable, $optional)) {
            return null;
        }

        return self::coerce($data[$key], $types, $key);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function mixed(array $data, string $key, bool $optional = false): mixed
    {
        if (!\array_key_exists($key, $data)) {
            if ($optional) {
                return null;
            }

            throw DtoException::at($key, 'is missing');
        }

        return $data[$key];
    }

    /**
     * A value kept as it is: an object of free keys, a list of anything.
     *
     * @param array<string, mixed> $data
     *
     * @return array<array-key, mixed>|null
     */
    public static function array(array $data, string $key, bool $nullable = false, bool $optional = false): ?array
    {
        if (self::isNull($data, $key, $nullable, $optional)) {
            return null;
        }
        if (!\is_array($data[$key])) {
            throw DtoException::at($key, 'expected array, got '.get_debug_type($data[$key]));
        }

        return $data[$key];
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $data
     * @param class-string<T>      $class a class that has fromArray(), written by api-forge:make:dto
     *
     * @return T|null
     */
    public static function object(array $data, string $key, string $class, bool $nullable = false, bool $optional = false): ?object
    {
        if (self::isNull($data, $key, $nullable, $optional)) {
            return null;
        }
        if (!\is_array($data[$key])) {
            throw DtoException::at($key, 'expected object, got '.get_debug_type($data[$key]));
        }

        try {
            return self::build($class, $data[$key]);
        } catch (DtoException $e) {
            throw $e->under($key);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $types
     *
     * @return list<string|int|float|bool>|null
     */
    public static function scalarList(array $data, string $key, array $types, bool $nullable = false, bool $optional = false): ?array
    {
        if (self::isNull($data, $key, $nullable, $optional)) {
            return null;
        }
        if (!\is_array($data[$key]) || !array_is_list($data[$key])) {
            throw DtoException::at($key, 'expected list, got '.get_debug_type($data[$key]));
        }

        $list = [];
        foreach ($data[$key] as $index => $item) {
            $list[] = self::coerce($item, $types, $key.'['.$index.']');
        }

        return $list;
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $data
     * @param class-string<T>      $class
     *
     * @return list<T>|null
     */
    public static function objectList(array $data, string $key, string $class, bool $nullable = false, bool $optional = false): ?array
    {
        if (self::isNull($data, $key, $nullable, $optional)) {
            return null;
        }
        if (!\is_array($data[$key]) || !array_is_list($data[$key])) {
            throw DtoException::at($key, 'expected list, got '.get_debug_type($data[$key]));
        }

        $list = [];
        foreach ($data[$key] as $index => $item) {
            if (!\is_array($item)) {
                throw DtoException::at($key.'['.$index.']', 'expected object, got '.get_debug_type($item));
            }
            try {
                $list[] = self::build($class, $item);
            } catch (DtoException $e) {
                throw $e->under($key.'['.$index.']');
            }
        }

        return $list;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $data
     *
     * @return T
     */
    private static function build(string $class, array $data): object
    {
        if (!method_exists($class, 'fromArray')) {
            throw new \LogicException(\sprintf('%s has no fromArray(): run api-forge:make:dto on it.', $class));
        }

        $method = 'fromArray';

        return $class::$method($data);
    }

    /**
     * Whether the value is null (absent or null where the shape allows it); an error when it may not be.
     *
     * @param array<string, mixed> $data
     */
    private static function isNull(array $data, string $key, bool $nullable, bool $optional): bool
    {
        if (!\array_key_exists($key, $data)) {
            if ($optional) {
                return true;
            }

            throw DtoException::at($key, 'is missing');
        }
        if (null === $data[$key]) {
            if ($nullable || $optional) {
                return true;
            }

            throw DtoException::at($key, 'is null');
        }

        return false;
    }

    /**
     * @param list<string> $types
     */
    private static function coerce(mixed $value, array $types, string $where): string|int|float|bool
    {
        foreach ($types as $type) {
            if (match ($type) {
                'string' => \is_string($value),
                'int' => \is_int($value),
                'float' => \is_float($value),
                'bool' => \is_bool($value),
                default => false,
            }) {
                return $value;
            }
        }
        // JSON writes 10.0 as 10: a float accepts an integer
        if (\is_int($value) && \in_array('float', $types, true)) {
            return (float) $value;
        }

        throw DtoException::at($where, 'expected '.implode('|', $types).', got '.get_debug_type($value));
    }
}
