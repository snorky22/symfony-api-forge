<?php

namespace Snorky22\ApiForge\Dev\Dto;

/**
 * A DTO class written by the user, as read: where it is, and its properties.
 */
final readonly class DtoClass
{
    /**
     * @param class-string   $class
     * @param list<DtoField> $fields
     */
    public function __construct(public string $class, public string $shortName, public string $file, public array $fields)
    {
    }
}
