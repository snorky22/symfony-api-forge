# Walkthrough: DTO classes for the Paddle prices

You write the classes (typed properties, no methods). One command adds `fromArray()`, `toArray()`, `fromJson()` and
`toJson()`. The work goes
from the simplest class to the most complex, and each class can be tried before the next. The outputs are those of
the commands. Reference: [DTO classes](dto.md).

## Step 0: the resource

The usual procedure creates the API namespace with the traits you choose:

```bash
bin/console api-forge:make:resource Paddle\\Prices --actions=list,get --envelope=data
```

The DTOs are separate classes. They need nothing from the resource, and the resource keeps returning arrays.

## Step 1: the simplest class, `Money`

An amount and its currency appear in many places of a price. Write `src/API/Paddle/Dto/Money.php`:

```php
<?php

namespace App\API\Paddle\Dto;

final class Money
{
    public string $amount;
    public string $currencyCode;
}
```

(`amount` is a string in Paddle: "a string that must be a valid integer, in the lowest denomination".) Then:

```bash
bin/console api-forge:make:dto App\\API\\Paddle\\Dto\\Money
```

```
  added   App\API\Paddle\Dto\Money
 [OK] fromArray(), toArray(), fromJson() and toJson() in 1 class.
```

The class now has its two methods, between two marker comments, after your properties. Try it:

```php
$money = Money::fromArray(['amount' => '1000', 'currency_code' => 'USD']);
$money->amount;      // '1000'
$money->toArray();   // ['amount' => '1000', 'currency_code' => 'USD']
```

`$currencyCode` is read from the key `currency_code`: the property name in snake_case. The same, as JSON text:

```php
$money->toJson();                                         // {"amount":"1000","currency_code":"USD"}
Money::fromJson('{"amount":"1000","currency_code":"USD"}');
```

## Step 2: a class that uses others, `TrialPeriod`

The trial period has a `Money` that may be `null`, a list of overrides that may be absent, and a list of strings
inside each override. Two classes:

```php
final class UnitPriceOverride
{
    /** @var list<string> */
    public array $countryCodes;
    public Money $unitPrice;
}
```

```php
final class TrialPeriod
{
    public string $interval;
    public int $frequency;
    public bool $requiresPaymentMethod;
    public ?Money $unitPrice;

    /** @var list<UnitPriceOverride> */
    public ?array $unitPriceOverrides = null;
}
```

What the documentation says, as properties:

| Documentation | Property |
|---|---|
| required string / integer / boolean | `public string $interval;` |
| "object \| null" (the key is there, the value may be `null`) | `public ?Money $unitPrice;` |
| not required (the key may be missing) | `public ?array $unitPriceOverrides = null;` |
| an array of objects | `array`, with `/** @var list<UnitPriceOverride> */` |
| an array of strings | `array`, with `/** @var list<string> */` |

Run it on the class you want; the classes it uses follow:

```bash
bin/console api-forge:make:dto App\\API\\Paddle\\Dto\\TrialPeriod
```

```
  unchanged   App\API\Paddle\Dto\Money
  added       App\API\Paddle\Dto\UnitPriceOverride
  added       App\API\Paddle\Dto\TrialPeriod
 [OK] fromArray(), toArray(), fromJson() and toJson() in 3 classes.
```

`Money` is **unchanged**: it is the class of step 1, not a copy. The part of `TrialPeriod` that the command added:

```php
    public static function fromArray(array $data): static
    {
        $dto = new static();
        try {
            $dto->interval = \Snorky22\ApiForge\Core\Dto\Fields::scalar($data, 'interval', ['string']);
            …
            $dto->unitPrice = \Snorky22\ApiForge\Core\Dto\Fields::object($data, 'unit_price', \App\API\Paddle\Dto\Money::class, nullable: true);
            if (\array_key_exists('unit_price_overrides', $data)) {
                $dto->unitPriceOverrides = \Snorky22\ApiForge\Core\Dto\Fields::objectList($data, 'unit_price_overrides', \App\API\Paddle\Dto\UnitPriceOverride::class, nullable: true);
            }
        } catch (\Snorky22\ApiForge\Core\Dto\DtoException $e) {
            throw $e->in('TrialPeriod');
        }

        return $dto;
    }
```

The `unit_price_overrides` key is read only if it is there; `unit_price` must be there, and may be `null`.

## Step 3: the object, `Price`

```php
<?php

namespace App\API\Paddle\Dto;

use Snorky22\ApiForge\Core\Dto\Key;

final class Price
{
    public string $id;
    public string $description;
    public ?string $name;
    public Money $unitPrice;
    public ?TrialPeriod $trialPeriod;
    public ?array $customData;

    /** @var list<int> */
    #[Key('order-items')]
    public ?array $orderItems = null;
}
```

- `customData` is a free object of the customer's own keys: `array` stays an array.
- `#[Key('order-items')]` says the JSON key, when it is not the property in snake_case (`orderItems` would be
  `order_items`). Most properties need no `Key`.
- You do not need to describe the whole object: write the properties you use. The other keys are left out.

```bash
bin/console api-forge:make:dto App\\API\\Paddle\\Dto\\Price
```

```
  unchanged   App\API\Paddle\Dto\Money
  unchanged   App\API\Paddle\Dto\UnitPriceOverride
  unchanged   App\API\Paddle\Dto\TrialPeriod
  added       App\API\Paddle\Dto\Price
 [OK] fromArray(), toArray(), fromJson() and toJson() in 4 classes.
 Use: \App\API\Paddle\Dto\Price::fromArray($response['data'])  (the keys that are not properties are left out).
```

## Step 4: use them in the resource

The resource returns arrays; to hand out objects, add methods of your own to `Prices.php`:

```php
use App\API\Paddle\Dto\Price;
```

```php
    /**
     * @return list<Price>
     */
    public function prices(): array
    {
        return array_map(Price::fromArray(...), $this->list()['data']);
    }

    public function price(string $id): Price
    {
        return Price::fromArray($this->get($id)['data']);
    }
```

(`list()` and `get()` return the whole answer, the items are under `data`. The resource of your project may already
call it differently: the idea is `Price::fromArray($row)` for each row.) Used:

```php
foreach ($prices->prices() as $price) {
    printf("%s: %s %s", $price->description, $price->unitPrice->amount, $price->unitPrice->currencyCode);
    if (null !== $price->trialPeriod) {
        printf(" (trial: %d %s)", $price->trialPeriod->frequency, $price->trialPeriod->interval);
    }
}
```

With an answer shaped like a Paddle price, this prints `Monthly: 1000 USD (trial: 14 day)`.

## Step 5: change a class later

Add a property:

```php
final class Money
{
    public string $amount;
    public string $currencyCode;
    public ?string $label = null;
}
```

and run the command on the class you use. Only the class that changed is rewritten:

```
  updated     App\API\Paddle\Dto\Money
  unchanged   App\API\Paddle\Dto\UnitPriceOverride
  unchanged   App\API\Paddle\Dto\TrialPeriod
  unchanged   App\API\Paddle\Dto\Price
```

Only the block between the markers is replaced. What you wrote stays as it is, even methods of your own after the
block. A run that changes nothing leaves the files alone: they are safe to commit, and a diff shows what a change did.

## Step 6: keep the object in the database

`toJson()` is the text to store, `fromJson()` reads it back:

```php
$text = $price->toJson();                  // in a text or JSON column
$price = Price::fromJson($text);           // later: the same object
```

(A Doctrine `json` column takes an array: give it `toArray()` and read it back with `fromArray()`.) The text is
checked when it is read, so **think of the rows already stored when you change a class**: a property added without
a default makes `fromJson()` refuse the old rows (`Price > tax_mode: is missing`). Add it as
`public ?string $taxMode = null;` and the old rows stay readable.

## When the data does not match

`fromArray()` is strict about the structure, and says where:

```
Price > unit_price > Money > amount: expected string, got int
Price > description: is missing
Price > trial_period > TrialPeriod > unit_price_overrides[0] > UnitPriceOverride > country_codes[1]: expected string, got int
```

It is a `Snorky22\ApiForge\Core\Dto\DtoException` (an `\InvalidArgumentException`). A mismatch means the class, or the
API, changed. **`string|null` is not "may be missing"**: `public ?string $name;` refuses an answer without a `name`;
`public ?string $name = null;` accepts it.

## When the command refuses

It never guesses; a class it cannot read is an error that names the property, and nothing is written:

```
 [ERROR] App\API\Paddle\Dto\Broken::$untyped: the property has no type.
 [ERROR] App\API\Paddle\Dto\WithCtor has a constructor with required arguments: write plain properties, without a
         constructor.
 [ERROR] The class "App\API\Paddle\Dto\Missing" is not found: check its namespace and that it can be autoloaded.
```

The whole list of messages is in [DTO classes](dto.md#messages).

## Cheat sheet

```bash
# the class you wrote, simplest first: each run also covers the classes it uses
bin/console api-forge:make:dto App\\API\\Paddle\\Dto\\Money
bin/console api-forge:make:dto App\\API\\Paddle\\Dto\\TrialPeriod
bin/console api-forge:make:dto App\\API\\Paddle\\Dto\\Price

# without the argument, it asks for the class
bin/console api-forge:make:dto
```

- You write: typed public properties, `@var list<…>` above an array of objects or scalars, `= null` for a key that may
  be absent, `#[Key('…')]` for a key that is not the snake_case name.
- It writes: `fromArray()`, `toArray()`, `fromJson()` and `toJson()` between `// <api-forge:dto>` and
  `// </api-forge:dto>`.
- Commit the classes: they are your source code.
