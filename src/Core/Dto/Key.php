<?php

namespace Snorky22\ApiForge\Core\Dto;

/**
 * The JSON key of a property, when it is not the property name in snake_case ("currencyCode" is "currency_code" without
 * it): `#[Key('order-items')] public array $orderItems`.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Key
{
    public function __construct(public string $name)
    {
    }
}
