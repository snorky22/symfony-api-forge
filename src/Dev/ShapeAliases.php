<?php

namespace Snorky22\ApiForge\Dev;

/**
 * What {@see ArrayShapeGenerator} collects while it writes a shape with named types: which shapes get a name, how
 * often each name is used, and the body of each named type.
 *
 * @internal
 */
final class ShapeAliases
{
    /** @var array<string, int> the number of times each name is written */
    public array $uses = [];

    /** @var array<string, string> the body of each named type, in the order they are met */
    public array $bodies = [];

    /**
     * @param array<string, string> $names the name of each repeated shape, by the shape written in full
     */
    public function __construct(public readonly array $names)
    {
    }
}
