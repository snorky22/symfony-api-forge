<?php

namespace Snorky22\ApiForge\Dev\Api;

use Symfony\Component\String\Inflector\EnglishInflector;

use function Symfony\Component\String\u;

/**
 * Turns descriptor names (kebab-case, snake_case, query names like "filter[user_email]") into PHP names.
 */
final class Naming
{
    public static function className(string $name): string
    {
        return u($name)->camel()->title()->toString();
    }

    public static function variableName(string $name): string
    {
        return u($name)->camel()->toString();
    }

    /**
     * Name of the type alias of a resource object: "customers" gives "Customer".
     */
    public static function aliasName(string $type): string
    {
        $words = explode('-', u($type)->snake()->replace('_', '-')->toString());
        $words[] = (new EnglishInflector())->singularize(array_pop($words))[0];

        return self::className(implode('-', $words));
    }

    /**
     * Constant of a webhook event: "order_created" or "order.created" give "ORDER_CREATED".
     */
    public static function constantName(string $name): string
    {
        return strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '_', u($name)->snake()->toString()), '_'));
    }

    /**
     * Handler method of a webhook event: "order_created" gives "onOrderCreated".
     */
    public static function eventMethodName(string $name): string
    {
        return 'on'.self::className(preg_replace('/[^A-Za-z0-9]+/', '_', $name));
    }

    /**
     * The singular of the last word of a name, for the class of the items of a list: "overrides" gives "override".
     * A few rules, not a dictionary: a name it gets wrong is renamed by hand.
     */
    public static function singular(string $word): string
    {
        return match (true) {
            1 === preg_match('/[^aeiou]ies$/i', $word) => substr($word, 0, -3).'y',
            1 === preg_match('/(ss|sh|ch|x)es$/i', $word) => substr($word, 0, -2),
            1 === preg_match('/(ss|us|is)$/i', $word) => $word,
            1 === preg_match('/[^s]s$/i', $word) => substr($word, 0, -1),
            default => $word,
        };
    }

    /**
     * The class name for the items of a list, from its key: "unit_price_overrides" gives "UnitPriceOverride".
     */
    public static function itemClassName(string $key): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', u($key)->snake()->toString(), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        if ([] !== $words) {
            $words[] = self::singular(array_pop($words));
        }

        return self::className(implode('_', $words));
    }

    public static function isIdentifier(string $name): bool
    {
        return 1 === preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name);
    }
}
