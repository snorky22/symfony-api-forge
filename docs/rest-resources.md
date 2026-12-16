# Hand-written REST resources

The other way to call a REST API: no descriptors, no generated code. You write one class per resource from the
API's docs, with only what you use: the actions you call, the fields you send, the keys you read. The optional
features you don't need are simply left out.

The classes are in `Snorky22\ApiForge\Core\Rest`, the runtime part of the package.

## The interfaces

One interface per action. A resource implements the ones the API offers and you use, nothing more.

| Interface   | Method                        | HTTP                 | Returns                       |
|-------------|-------------------------------|----------------------|-------------------------------|
| `Listable`  | `list(array $query = [])`     | `GET {path}`         | one page, as the API sends it |
| `Readable`  | `get($id, array $query = [])` | `GET {path}/{id}`    | the response, as is           |
| `Creatable` | `create(array $body)`         | `POST {path}`        | the response, as is           |
| `Updatable` | `update($id, array $body)`    | `PATCH {path}/{id}`  | the response, as is           |
| `Deletable` | `delete($id)`                 | `DELETE {path}/{id}` | nothing                       |

`Crud` extends the five, for a resource that has them all.

- The body is a PHP array sent as JSON; the response is the decoded JSON, a PHP array, as the docs show it
  (`data` is not unwrapped).
- The id is `int|string` (`pri_01h…`, `johndoe`, `42`), URL-encoded in the path.
- `null` values of `$query` are left out, so optional filters can be passed as variables.
- An empty response (204) gives `[]`.
- An error status, or invalid JSON, throws `Snorky22\ApiForge\Core\ApiException` (status code, decoded error
  body, and the API's message when it has a usual form).

## Starting from the command

`api-forge:make:resource` asks for what the class needs and writes it, like `make:entity`:

```
$ bin/console api-forge:make:resource

 Class name, relative to App\API (e.g. Paddle\Prices):
 > Paddle\Prices

 Endpoint of the resource, from the docs, e.g. api.paddle.com/prices (empty: none):
 > api.paddle.com/prices

 Path of the resource, relative to the base URI of the API [prices]:
 >

 Service id of the scoped HTTP client [paddle.client]:
 >

 Actions (comma-separated) [GET {path}, GET {path}/{id}]:
  [list  ] GET {path}
  [get   ] GET {path}/{id}
  [create] POST {path}
  [update] PATCH {path}/{id}
  [delete] DELETE {path}/{id}
 > list,get,update

 Key wrapping the responses, e.g. "data" (empty: none):
 > data

 URL of the API docs for this resource (empty: none):
 > https://developer.paddle.com/api-reference/prices/overview

 [OK] Written: src/API/Paddle/Prices.php
```

The endpoint is the URL the docs give, with or without `https://`; a trailing `{id}` (the URL of one item) and the
query string are ignored. It is split into the path of the class (its last segment by default: answer `v1/prices` to
take more) and the base URI of the API. The class records the endpoint as the first line of its docblock
(`Endpoint: https://api.paddle.com/prices`).

The command also writes the configuration of the scoped client, `config/packages/paddle_client.yaml` (named after the
client service; `api_forge.rest.config_dir`), unless a YAML file of that directory declares the client already. It is
yours to edit: the authentication depends on the API (`auth_bearer`, `auth_basic` or headers). The base URI and the API
key come from environment variables, the base URI defaulting to the endpoint's: another one, such as a sandbox, is a
line of `.env.local`:

```
PADDLE_BASE_URI=https://sandbox-api.paddle.com/
PADDLE_API_KEY=...
```

The key is empty by default, so that the application boots without it. Without an endpoint, the base URI is a placeholder
marked TODO, filled in when the endpoint is given later.

### The API key

When it writes the client, the command asks where the key lives:

```
 Environment variable holding the API key, sent as "Authorization: Bearer <key>" [PADDLE_API_KEY]:
 > 
 API key, stored in .env.local as PADDLE_API_KEY (hidden; empty: you set it yourself):
 > 
```

- The first answer is the **name** of the environment variable (capitals, digits, underscores; `--key-env` gives it
  without a question). It is written in the client configuration as `auth_bearer: '%env(api_key:NAME)%'` (the environment variable, or a key provider of the API when it is empty, see below): Symfony's HTTP client
  then sends `Authorization: Bearer <value>` with every request, so the resource classes never handle the key.
- The second answer is the key itself. It is asked hidden, written to `.env.local` as `NAME=...` (a line already
  there is replaced, the others are kept) and never printed. Leave it empty to write the line yourself. Check that
  `.env.local` is git-ignored: the command warns when `.gitignore` does not mention it.
- Another scheme than a bearer token (`auth_basic`, a header such as `X-Api-Key`) is a line to change in the client
  file, which is yours to edit; the variable stays the same.
- While the variable is empty, `api-forge:call` refuses to send the request and names it, instead of showing a bare
  401. For production, a Symfony secret works too: `bin/console secrets:set PADDLE_API_KEY` and
  `%env(secret:PADDLE_API_KEY)%` (that form is not checked by `api-forge:call`).

### A key from a service, when the variable is not set

For an application where the key is not the same for everyone (each user brings their own, kept in the database),
the client asks the application when the environment variable has no value. **The command wires this for every new
client**: next to the resources of the API, it writes a key provider, and the client configuration uses the
`api_key` processor.

```
src/API/Kagi/Search.php
src/API/Kagi/KagiApiKeyProvider.php        ← new: the key of this API, when the variable is empty
config/packages/kagi_client.yaml           ← auth_bearer: '%env(api_key:KAGI_API_KEY)%'
config/packages/api_forge_key_processor.yaml   ← new, written once for all the APIs
```

`%env(api_key:KAGI_API_KEY)%` is the environment variable `KAGI_API_KEY` when it is set and not empty (so a
developer's `.env.local` still works, and wins), and otherwise what the providers return for the name `KAGI_API_KEY`:

```php
// src/API/Kagi/KagiApiKeyProvider.php, as written: the TODO is yours
#[AutoconfigureTag(ApiKeyProviderInterface::TAG)]
final class KagiApiKeyProvider implements ApiKeyProviderInterface
{
    public function apiKey(string $name): ?string
    {
        if ('KAGI_API_KEY' !== $name) {
            return null;                 // the key of another API: not mine
        }

        // TODO: the key for this request, e.g. the logged-in user's, from your database. null: no key.
        return null;
    }
}
```

- **One provider per API, all asked in turn.** Every class implementing `ApiKeyProviderInterface` is tagged
  `api_forge.api_key_provider` (the generated class carries the attribute itself: Symfony reads `#[AutoconfigureTag]`
  on the registered class, not on a vendor interface; a hand-written provider does the same, or is tagged in
  `services.yaml`). The first non-empty key wins, so a provider answers `null` for names that are not its own.
- The classes of the processor and of the interface are in the runtime (`Core\Auth`), not in the bundle, so they work
  in production when the bundle is enabled in dev only. The registration file the command writes (the processor, as
  an autoconfigured service) is skipped when a YAML file of `config/` already registers the processor.
- The provider and the registration are written only when the client is new, never overwritten (the provider is
  yours to fill in) and never when the client is declared already. `--no-key-provider` gives the plain
  `%env(NAME)%`, without them.
- A client written by an earlier version: change `'%env(NAME)%'` to `'%env(api_key:NAME)%'` and add a provider; the
  resource classes never change, since they never handle the key.
- Without any provider the processor is the environment variable and nothing else (an empty string when it has no
  value), so the placeholder is harmless before the TODO is filled in. `api-forge:call` counts a key from a provider
  as a key; from the command line there is no logged-in user, so a provider that depends on one answers `null` and
  the command says the variable is empty.
- **One key per container.** Symfony resolves an environment variable once, when the service that uses it is created.
  In a request that is right: the client gets the key of the user of that request. In a long-running process (a
  Messenger worker, FrankenPHP in worker mode) the first key resolved would stay, for every later user. There, give the
  key with each call instead (see the next point).
- **A key per call (the user's own key): the client must carry no key.** `$client->withOptions(['auth_bearer' => $key])`
  on a scoped client that has its own `auth_bearer` does **not** send `$key`: a scoped client applies its own options
  at request time, over the ones given later, so the key of the configuration (or an empty one) is sent. The
  application's key is then used for every user, or the API answers 401. When each call has its own key, write the
  client with `--key-per-call`: the configuration holds the base URI only, and the class scopes each call with
  `new self($this->client->withOptions(['auth_bearer' => $key]))` (or `['headers' => ['x-api-key' => $key]]` for an API
  that reads the key in a header: the same trap applies to a header of the scope, an empty one too; keep the client given to the constructor in a
  property to do that). A test with the real `ScopingHttpClient`, not with a plain mock client, shows the key on the
  wire: see `tests/Core/ScopedClientKeyTest.php`. `api-forge:call` sends such a client's requests without a key.

The class has the interfaces and traits of the chosen actions, the constructor on the client, the path, and TODOs
for what only the docs can tell: the shapes start as `array<string, mixed>`, to replace with the keys you use, and
a commented example shows where to add the API's other actions. The first two questions, for a client not declared yet, are
how the key is sent (a list: `Authorization: Bearer <key>` by default, `x-api-key`, `api-key`, `x-auth-token`, or
"other", which asks the name of the header; same as `--key-header=x-api-key`) and where the API key comes from: `global` (default; one key for the application, in an environment variable, with its key
provider) or `per-call` (each call gives its own key, e.g. the user's; the client carries no key, same as
`--key-per-call`). Each answer can be given as an option instead
(`--endpoint`, `--path`, `--client`, `--actions`, `--envelope`, `--docs`, `--key-env`, `--no-key-provider`, `--key-per-call`, `--key-header`); with `--no-interaction`, the defaults are taken.

In a terminal, the class name is autocompleted with the namespaces and classes already in `src/API`: type `Pa`, and
`Paddle\` is proposed (grey text: right arrow or Tab to accept, up and down for the other matches), then `Paddle\Prices`.

Run it again on an existing class to complete it. If the class records no endpoint, it is asked for (and the client
configuration shown). Then the actions the class does not have yet are listed, and those you choose are added (use
statements, interfaces, traits, `@implements` lines and the new TODO shapes); an empty answer adds none. The rest of the
file is kept as it is: your shapes, methods and comments. The envelope key is read from the class's `@implements` lines.

```
$ bin/console api-forge:make:resource Paddle\\Prices

 Prices.php exists, with: list; endpoint: https://api.paddle.com/prices.

 Actions to add (comma-separated, empty: none):
  [get   ] GET {path}/{id}
  [create] POST {path}
  [update] PATCH {path}/{id}
  [delete] DELETE {path}/{id}
 > get

 [OK] Added get to src/API/Paddle/Prices.php
```

Without interaction, give them with `--actions=get,create`, and the endpoint with `--endpoint`.

The classes live in `src/API`, namespace `App\API` (the `App\` autoloading of a Symfony project covers it), and the
client configurations in `config/packages`. All can be changed:

```yaml
# config/packages/api_forge.yaml
api_forge:
    rest:
        namespace: 'App\API'
        source_dir: 'src/API'
        config_dir: 'config/packages'
```

The generated code of the other path stays in `src/Api` (`api_forge.namespace`, `api_forge.source_dir`). On macOS
and Windows, `src/API` and `src/Api` are the same directory: if `src/Api` already exists, the class is written in it
and the command warns, since a case-sensitive server (Linux) would not find `App\API\…` there. Rename the directory,
or set `rest.source_dir` (and `rest.namespace`) to match it.

## Writing a resource

Extend `AbstractRestResource`, give the path, and use the trait of each action: `Lists`, `Reads`, `Creates`,
`Updates`, `Deletes`. Anything else the API offers is a method of your own, on top of `request()`.

```php
namespace App\API\Paddle;

use Snorky22\ApiForge\Core\Rest\AbstractRestResource;
use Snorky22\ApiForge\Core\Rest\Listable;
use Snorky22\ApiForge\Core\Rest\Lists;
use Snorky22\ApiForge\Core\Rest\Readable;
use Snorky22\ApiForge\Core\Rest\Reads;
use Snorky22\ApiForge\Core\Rest\Updatable;
use Snorky22\ApiForge\Core\Rest\Updates;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * @see https://developer.paddle.com/api-reference/prices/overview
 *
 * @phpstan-type Price array{id: string, status: string, unit_price: array{amount: string, currency_code: string}, ...}
 *
 * @implements Listable<array{data: list<Price>, ...}>
 * @implements Readable<array{data: Price, ...}>
 * @implements Updatable<array{description?: string, status?: string}, array{data: Price, ...}>
 */
final class Prices extends AbstractRestResource implements Listable, Readable, Updatable
{
    use Lists;
    use Reads;
    use Updates;

    public function __construct(#[Autowire(service: 'paddle.client')] HttpClientInterface $client)
    {
        parent::__construct($client);
    }

    /**
     * Paddle archives instead of deleting.
     *
     * @return array{data: Price, ...}
     */
    public function archive(string $id): array
    {
        return $this->update($id, ['status' => 'archived']);
    }

    protected function path(): string
    {
        return 'prices';
    }
}
```

```php
$page = $prices->list(['product_id' => 'pro_01h…', 'per_page' => 50]);
$price = $prices->get('pri_01h…', ['include' => 'product']);
$prices->archive('pri_01h…');
```

- The array shapes (`@phpstan-type`, `@implements …<…>`) are optional: without them the methods return `array`.
  List only the keys you read; the trailing `...` says the API sends more.
  The shape is a declaration about the API, not checked at runtime: from level 7, PHPStan reports the methods that
  return a decoded response as such (`should return array{…} but returns array<mixed>`); up to level 6 it trusts
  the declaration.
- The `@see` link keeps the way back to the docs, for what you chose to leave out.
- When the item path is not `{path}/{id}`, override `itemPath()`. When a whole action differs (PUT instead of
  PATCH, a nested path), write the method yourself instead of using the trait.

A resource without any of the five actions (a search, an extraction) extends `AbstractResource` directly:

```php
final class Search extends AbstractResource
{
    public function search(string $q, ?int $limit = null): array
    {
        return $this->request('GET', 'search', query: ['q' => $q, 'limit' => $limit]);
    }
}
```

`request($method, $path, $parameters, $query, $json, $body, $headers)` replaces the `{name}` placeholders of the
path with `$parameters`, and handles the errors as above.

## Trying a method: `api-forge:call`

`api-forge:call` calls a method of a resource and prints the response as JSON: a real request, with the scoped client
of the resource, so its base URI and key (e.g. a sandbox's, from `.env.local`).

```bash
bin/console api-forge:call Paddle\\Prices list '{"per_page": 5}'
bin/console api-forge:call Paddle\\Prices get pri_01h…
bin/console api-forge:call            # asks: the resource (autocompleted), the method, each argument
```

- The class is relative to `App\API`, or fully qualified (the generated resources are listed too).
- The arguments are the method's, in order: JSON when they read as such (`{…}`, `[…]`, numbers, `true`, `false`,
  `null`), else text. Those not given are asked; an empty answer leaves an optional one to its default.
- When the client authenticates with an environment variable (`%env(NAME)%` in `auth_bearer`, `auth_basic` or a
  credential header) that is empty, the command stops before the request: `The API key is not set … Set it in
  .env.local: NAME=...`. With `%env(api_key:NAME)%` a key returned by the application's `ApiKeyProviderInterface`
  service counts as set.
- An error of the API is printed with its status and its body. An iterator (`iterate()`) prints its first 20 items
  (`--max`).
- A resource whose client is not declared yet is left out, with the missing service said: the container still
  compiles (`api-forge:make:resource` on the class writes the client).


Base URI, authentication, default headers, timeouts and retries belong to a scoped client in the Symfony
configuration, not to the classes. `api-forge:make:resource` writes it (see above); by hand:

```yaml
# config/packages/paddle_client.yaml
parameters:
    env(PADDLE_BASE_URI): 'https://api.paddle.com/'
    env(PADDLE_API_KEY): ''
framework:
    http_client:
        scoped_clients:
            paddle.client:
                base_uri: '%env(PADDLE_BASE_URI)%'
                auth_bearer: '%env(PADDLE_API_KEY)%'      # or '%env(api_key:PADDLE_API_KEY)%', see "A key from a service"
```

## With the generated path in the same application

The commands of this page (`api-forge:make:resource`, `api-forge:make:webhook`) have priority over the generated path
(`api-forge:generate` and the web interface, which runs the same generator), when both are used for one API:

- `make:resource` reuses the scoped client declared already for the API, also by a generated file
  (`LemonSqueezy\Customers` gets `lemonsqueezy.client` from `api_lemonsqueezy.yaml`): no second client, no second key.
- `make:webhook` reuses the webhook type routed already for the API (`/webhook/lemonsqueezy`), and writes its own
  routing (`lemonsqueezy_webhook.yaml`, to its parser) even when a generated file routes the type: it says to generate
  again.
- The generator leaves out of `api_<name>.yaml` the scoped client and the webhook type declared in another file of the
  configuration directory, with a comment saying where (`left to it`); the generated resources keep using the client
  by its id. It never overwrites an `api_<name>.yaml` it didn't write (its first line holds the marker
  `Generated by api-forge:generate`).
- `api-forge:webhook:check` says when two consumers carry the same `#[AsRemoteEventConsumer]` name: Symfony calls only
  the last one.

The declarations are read in the YAML files of the configuration directory (`config/packages` and its subdirectories,
`when@<env>` sections included); names are compared without case nor separators (`LemonSqueezy`, `lemonsqueezy`,
`lemon_squeezy`). Keep in mind that the two paths write in `src/API` and `src/Api`, the same directory on macOS and
Windows (see above).

## Webhooks

The webhooks of an API are written the same way, by hand and only for the events you handle:
`api-forge:make:webhook` (see [Hand-written webhooks](webhooks.md#hand-written-webhooks)).

## Not covered yet

- Following the pages of a list: `list()` returns one page.
