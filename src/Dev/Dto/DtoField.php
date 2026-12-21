<?php

namespace Snorky22\ApiForge\Dev\Dto;

/**
 * One property of a DTO class: the JSON key it comes from, and how it is read.
 */
final readonly class DtoField
{
    public const SCALAR = 'scalar';
    public const MIXED = 'mixed';
    public const ARRAY = 'array';
    public const OBJECT = 'object';
    public const SCALAR_LIST = 'scalarList';
    public const OBJECT_LIST = 'objectList';

    /**
     * @param self::*      $kind
     * @param bool         $optional the key may be absent: the property has `= null` as default
     * @param bool         $nullable the value may be null: the type allows it
     * @param list<string> $types    the scalar types allowed (scalar and scalarList)
     * @param ?string      $class    the class of an object, or of the items of a list of objects
     */
    public function __construct(
        public string $key,
        public string $property,
        public string $kind,
        public bool $optional = false,
        public bool $nullable = false,
        public array $types = [],
        public ?string $class = null,
    ) {
    }

    /**
     * The property may hold null.
     */
    public function allowsNull(): bool
    {
        return self::MIXED !== $this->kind && ($this->optional || $this->nullable);
    }
}
