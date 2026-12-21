<?php

namespace Snorky22\ApiForge\Core\Dto;

/**
 * The data does not match the DTO. The message says where: "Price > trial_period > TrialPeriod > interval: expected
 * string, got int".
 */
final class DtoException extends \InvalidArgumentException
{
    /**
     * @param list<string> $path
     */
    private function __construct(private readonly string $problem, private readonly array $path)
    {
        parent::__construct([] === $path ? $problem : implode(' > ', $path).': '.$problem);
    }

    /**
     * A problem with the data as a whole, not with one key.
     */
    public static function of(string $problem): self
    {
        return new self($problem, []);
    }

    public static function at(string $key, string $problem): self
    {
        return new self($problem, [$key]);
    }

    /**
     * The same problem, found under a key of the object being read.
     */
    public function under(string $key): self
    {
        return new self($this->problem, [$key, ...$this->path]);
    }

    /**
     * The same problem, found while reading the class.
     */
    public function in(string $class): self
    {
        return new self($this->problem, [$class, ...$this->path]);
    }
}
