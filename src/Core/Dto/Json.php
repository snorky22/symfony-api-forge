<?php

namespace Snorky22\ApiForge\Core\Dto;

/**
 * The JSON text of a DTO, for the classes written by api-forge:make:dto: toJson() and fromJson() are one line each.
 */
final class Json
{
    /**
     * @param array<array-key, mixed> $data the toArray() of a DTO
     */
    public static function encode(array $data): string
    {
        // An object with no key is {}, not [] (a column holding an object always holds an object)
        return json_encode([] === $data ? new \stdClass() : $data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws DtoException when the text is not JSON, or not a JSON object
     */
    public static function decode(string $json, string $class): array
    {
        try {
            $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw DtoException::of('invalid JSON: '.$e->getMessage())->in($class);
        }
        if (!\is_array($data) || (\array_is_list($data) && [] !== $data)) {
            throw DtoException::of('expected a JSON object, got '.(\is_array($data) ? 'a list' : get_debug_type($data)))->in($class);
        }

        return $data;
    }
}
