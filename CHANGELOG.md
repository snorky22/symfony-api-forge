# Changelog

All notable changes are documented in this file. The project follows [Semantic Versioning](https://semver.org);
until 1.0, minor versions may contain breaking changes.

## 0.15.3 - 2026-12-21

- `api-forge:make:dto`: the shell completion (`bin/console completion <shell>`) completes the class argument with the
  same names, and the prompt lists the classes already there (it suggests nothing until a letter is typed).

## 0.15.2 - 2026-12-21

- `api-forge:make:dto`: when it asks for the class, Tab completes the namespaces and classes already in the API
  directory, as `make:resource` does.

## 0.15.1 - 2026-12-21

- `api-forge:make:dto`: documents that the class name must be quoted (or its backslashes doubled) in a shell, and when
  the class is not found and the name has no backslash, the error says so.

## 0.15.0 - 2026-12-21

- `api-forge:make:dto`: you write a DTO class (typed public properties, no methods), the command asks for its name
  and adds `fromArray()` (strict, errors say the path: `Price > trial_period > TrialPeriod > interval: expected
  string, got int`), `toArray()`, and `fromJson()` / `toJson()` (the same as JSON text, for a database: compact, `{}`
  for an object with no key, `DtoException` for text that is not a JSON object) to it, between two marker comments, and to the classes its properties use.
  Scalars, nullable (`?string`), optional (`= null`: the key may be absent), objects, lists of objects or scalars
  (`@var list<Money>`), free arrays, `mixed`; the JSON key is the property in snake_case, or `#[Key('order-items')]`.
  Running it again replaces only the block between the markers; a class with its own `fromArray()`/`toArray()`, in
  `vendor/`, or that cannot be read is refused, and nothing is written when one class fails. The helper classes are
  written in full in the generated code: nothing to import. Runtime layer: `Core/Dto` (`Fields`, `Json`,
  `DtoException`, `Key`). See `docs/dto.md` and `docs/dto-walkthrough.md`. DTOs are optional: resources still return arrays.
- `Naming::singular()` and `Naming::itemClassName()`: the class name of the items of a list (`unit_price_overrides`
  gives `UnitPriceOverride`); `json-to-php --reuse` uses it too (its names for keys like `taxes` change slightly).

- `api-forge:json-to-php --reuse`: a structure that appears several times in the example (an amount and its
  currency, a duration…) is declared once, as a named `@phpstan-type`, and the shape refers to its name instead of
  repeating it. The name comes from the key (`unit_price` gives `UnitPrice`), or from `--name=unit_price=Money`.
  Only structures of two keys or more are named; a name used once is dropped. `ArrayShapeGenerator::docBlock()` has
  two new arguments for it, and `generateWithAliases()` returns the named types and the main shape. Descriptors and
  generated services are unchanged.

## 0.14.0 - 2026-12-16

- Web interface: **New hand-written resource** (`/resource`, a button on the home page) is a form for
  `api-forge:make:resource`: class, endpoint, path, client, actions, envelope, docs, and the key (one key in a variable
  with or without a key provider, or each call gives its own; Bearer, `x-api-key`, `api-key`, `x-auth-token` or another
  header). It runs the command in the application through the `CommandRunner` (as the doctor does), shows its output
  and the equivalent command line. Every answer is checked before the command runs, and passed as `--option=value`,
  so that none can be read as another option. The key itself is never asked in the browser.

## 0.13.0 - 2026-12-16

- The web form of the API description offers the headers of `make:resource` (`x-api-key`, `api-key`,
  `x-auth-token`) next to Bearer and Basic, and "Another header" (its name typed); a header that is not a name is
  refused. The list is `ResourceMaker::KEY_HEADERS`, shared with the command.

## 0.12.0 - 2026-12-16

`api-forge:generate`: a key per call.

- `auth.per_call: true` in `_api.yaml` (instead of `env`) generates a scoped client without a key, for the key of the
  user given with `withOptions()`. A key kept in a generated client was never overridden by the key of the call (the
  trap of 0.10.0): the generated file now says so, and how to give the key for the type of auth. `auth.env` is
  required unless `per_call` is true, and not allowed with it. The generated doctor does not expect a variable then.
- The web form of the API description has a checkbox for it ("Each call gives its own key"); it is kept when the
  form is saved again.

## 0.11.0 - 2026-12-16

An API that reads its key in a header (Exa: `x-api-key`).

- `api-forge:make:resource --key-header=x-api-key` writes the key in `headers` of the scoped client instead of
  `auth_bearer`, same `%env(api_key:NAME)%` and key provider; a second question, after the key's origin, asks how the
  key is sent (a list: `Authorization: Bearer`, `x-api-key`, `api-key`, `x-auth-token`, or other: the name is asked). With `--key-per-call`, the hint is
  `withOptions(['headers' => ['x-api-key' => $key]])`. `ResourceMaker::clientConfiguration()` has a sixth argument for it.
- The trap of 0.10.0 holds for headers too (checked with the real `ScopingHttpClient`, `ScopedClientKeyTest`): a
  header of the scope hides the one given with `withOptions()`, an empty one too.

## 0.10.0 - 2026-12-16

A key per call: the scoped client must carry no key.

- **A trap in the advice of 0.8.0 and 0.9.0, corrected.** A scoped client (`framework.http_client.scoped_clients`)
  applies its own `auth_bearer` at request time, over a key given later with `$client->withOptions(['auth_bearer'
  => $key])`: with a key in the configuration (an empty one too), the key of the call is never sent. The docs, the
  `ApiKeyEnvVarProcessor` docblock and the TODO of the generated key provider said to give the key with
  `withOptions()` and that "the original client, with its own key, is not changed": true, but the key of the call
  was lost. They now say that the client must carry no key.
- `api-forge:make:resource --key-per-call` writes the client with the base URI only (no `auth_bearer`, no key
  variable, no key provider, no key asked); `ResourceMaker::clientConfiguration()` has a fifth argument for it.
  Without the option, the first question of the command asks where the key comes from (`global`, the default, or
  `per-call`), unless `--key-env`, `--no-key-provider` or `--key-per-call` answers it or the client is declared already.
  `api-forge:call` sends such a client's requests without a key.
- `ScopedClientKeyTest` shows the trap and the fix with the real `ScopingHttpClient` (a plain mock client does not
  behave like a scoped one).

## 0.9.0 - 2026-12-09

The key provider of an API: written by `make:resource`, asked by the client when the variable is empty.

- `api-forge:make:resource` writes, for a new client, `src/API/<Vendor>/<Vendor>ApiKeyProvider.php` (an
  `ApiKeyProviderInterface` with a TODO, tagged by its own `#[AutoconfigureTag]`) and the client configuration now
  reads `auth_bearer: '%env(api_key:NAME)%'`. The env var processor is registered once, in
  `config/packages/api_forge_key_processor.yaml`, unless a YAML file of `config/` has it already. Nothing is
  overwritten; `--no-key-provider` keeps the plain `%env(NAME)%`.
- **Breaking, for the 0.8.0 setup:** providers are no longer one aliased service. `ApiKeyEnvVarProcessor` takes every
  service tagged `api_forge.api_key_provider` (`ApiKeyProviderInterface::TAG`) and uses the first non-empty key; the
  environment variable still wins. A single application-wide provider is tagged the same way instead of being
  aliased, and answers `null` for names that are not its own.
- `api-forge:call` and `ResourceLocatorPass` use the tagged providers (`CallCommand`'s fifth argument is now an
  iterable of providers).

## 0.8.0 - 2026-12-09

An API key from a service of the application when the environment variable is not set.

- New env var processor `api_key`: `auth_bearer: '%env(api_key:KAGI_API_KEY)%'` is the environment variable when it is
  set and not empty, and otherwise the key `Core\Auth\ApiKeyProviderInterface::apiKey('KAGI_API_KEY')` returns (an empty
  string when there is no key, or no provider service). Both classes are in `Core\Auth`, so they work in production
  when the bundle is enabled in dev only; the application registers `ApiKeyEnvVarProcessor` and aliases the interface
  to its service. For applications where each user has their own key. See "A key from a service" in
  `docs/rest-resources.md`, in particular the limit: the value is resolved once per container, which is right for a
  request but not for a long-running process.
- `api-forge:call` knows the new placeholder: a key given by the provider counts as set; the variable is named without
  the prefix when nothing gives a key. `ResourceLocatorPass` gives the command the provider service when there is one.
- `CallCommand` takes the provider as a fifth, optional, constructor argument; nothing changes for existing clients,
  whose `%env(NAME)%` stays as it is.

## 0.7.2 - 2026-12-09

The API key: its variable named and stored by `make:resource`, checked by `call`.

- `api-forge:make:resource` asks for the name of the environment variable holding the API key (`--key-env`; default
  from the client, `PADDLE_API_KEY`), writes it in the client configuration (`auth_bearer`: the HTTP client sends
  `Authorization: Bearer <key>`), then offers to store the key in `.env.local` (hidden input, never printed; a
  warning when `.env.local` is not in `.gitignore`).
- `api-forge:call` stops before sending a request when an environment variable its client authenticates with
  (`auth_bearer`, `auth_basic`, a credential header) is empty, and names it, instead of a bare 401.

## 0.7.1 - 2026-11-25

The URL to give the provider, and explicit TODOs in the generated webhook consumers.

- `api-forge:make:webhook` and `api-forge:webhook:check` print the URL to give the provider
  (`https://<your public host>/webhook/<type>`): the type comes after `/webhook/`, a path in the other order answers 404.
- `api-forge:make:webhook`: each consumer method says, in its docblock and its TODO, where the scheme's payload holds
  its data (Paddle `$payload['data']`, Stripe `$payload['data']['object']`, GitHub `$payload['action']`…), with a line to
  start from, and the rules of a handler: skip an event id handled already, don't rely on the delivery order, an
  exception makes the provider (or the Messenger worker) try again.

## 0.7.0 - 2026-11-24

`api-forge:make:resource` and `api-forge:make:webhook` have priority over the generated path for one API; declarations
read from the YAML of the configuration directories.

- `api-forge:make:resource` and `api-forge:make:webhook` have priority over the generated path (`api-forge:generate`
  and the web interface) for one API. `make:resource` reuses the scoped client declared already for the API, also by a
  generated file (`LemonSqueezy` → `lemonsqueezy.client`); `make:webhook` reuses its webhook type and writes its own
  routing even when a generated file routes the type. The generator leaves out of `api_<name>.yaml` the client and the
  webhook type declared in another file, with a comment, and never overwrites an `api_<name>.yaml` it didn't write
  (the command and the web interface say so, apart from invalid descriptors).
- The declarations are read by parsing the YAML of the configuration directory (`when@<env>` included): a webhook
  routing key was taken for a scoped client by the text search, and `make:webhook` read the routing of the running
  application instead of the target project's (`--output`).
- Only the declarations of a client or a webhook type for every environment count (not those of a `when@<env>`
  section or an environment directory, which only replace a value there), in the configuration directories of both
  paths (`api_forge.config_dir`, `api_forge.rest.config_dir`), and whatever the case and separators: the generator gives
  way to `lemon_squeezy.client` for the API `lemonsqueezy`, and its resources then use that client.
- `api-forge:webhook:check` reports several consumers with the same `#[AsRemoteEventConsumer]` name (Symfony calls only
  the last one).

## 0.6.0 - 2026-11-24

Signature schemes for Stripe, GitHub, Shopify and Mollie in `api-forge:make:webhook`; Lemon Squeezy answers 200.

- `api-forge:make:webhook`: signature schemes for Stripe (`t=…,v1=…`), GitHub (`sha256=` prefix, event in
  `X-GitHub-Event`), Shopify (base64, topic in `X-Shopify-Topic`) and Mollie's next-gen webhooks (`sha256=` prefix),
  each with its provider's events suggested; each checked against a delivery signed as its docs describe (GitHub: its
  official test vector), and their constants and events verified against the official docs.
- The `lemonsqueezy` scheme answers 200: Lemon Squeezy retries a delivery answered with another status.

## 0.5.0 - 2026-11-24

Hand-written webhooks: `api-forge:make:webhook` and a list of signature schemes; the success status of the parsers
(200 for Paddle).

- `api-forge:make:webhook`: hand-written webhooks, without descriptors nor generated code. In `src/API/<Api>/Webhook`:
  the request parser (the constants of a signature scheme chosen in a list, `WebhookMaker::SCHEMES`: `paddle`,
  `lemonsqueezy`, or `custom` asking for them), the consumer (`HANDLERS` and one method per event, the provider's
  events suggested), the routing of the webhook type with its secret (`config/packages/<type>_webhook.yaml`), and the
  route `/webhook/{type}` when missing. Run again, it adds events to the consumer.
- Webhook parsers: `SUCCESS_STATUS`, the status of the response to an accepted delivery (Symfony's 202 by default;
  200 for Paddle, which retries any other status). The inbox records a delivery accepted with any 2xx as queued when
  the events go to an asynchronous transport.
- `api-forge:webhook:check` counts as handled the events of `HANDLERS` whose method exists in a concrete class: a
  hand-written consumer (one class) was reported as handling none. It says the API waits for an answer when the events
  are consumed during the request.
- Messages: a parser not extending `AbstractSignedRequestParser` is said so (it read "not generated by api-forge").

## 0.4.0 - 2026-11-21

`api-forge:make:resource` completes existing classes, asks for the endpoint and writes the scoped client;
`api-forge:call` tries a method against the API; error objects in `ApiException`.

- `api-forge:make:resource` on an existing class: it lists the actions the class does not have yet and adds those
  chosen (use statements, interfaces, traits, `@implements` lines, TODO shapes), keeping the rest of the file (shapes
  filled in, methods, comments); the envelope key is read from the class. It used to refuse an existing file.
- `api-forge:make:resource`: the class name is autocompleted, in a terminal, with the namespaces (`Paddle\`) and the
  classes (`Paddle\Prices`) already in the directory.
- `api-forge:make:resource` asks for the endpoint from the docs (`--endpoint`, `https://` optional, a trailing `{id}`
  and the query string ignored): its last segment is the default path, and the rest the base URI, shown in the scoped
  client configuration to paste. The class records it (`Endpoint: …`, first line of its docblock); on an existing class
  that records none, it is asked for.
- `api-forge:make:resource` writes the scoped client configuration (`config/packages/paddle_client.yaml`, named after
  the client; `api_forge.rest.config_dir`) unless a YAML file there declares the client already: base URI from the
  endpoint (a TODO placeholder without it, filled in when the endpoint is given later), API key from an environment
  variable with an empty default, and the base URI from another one (`PADDLE_BASE_URI`) defaulting to the endpoint's,
  so that a sandbox is a line of `.env.local`. It used to print the configuration to paste.
- `api-forge:call`: calls a method of an API resource (hand-written or generated) and prints the response as JSON;
  the resource, the method and its arguments are given or asked (JSON or text). The resources are tagged
  `api_forge.resource`; one depending on a missing service (a client not declared yet) is left out and said, instead
  of stopping the container from compiling.
- `ApiException` reads an error object, `{"error": {"detail": …, "errors": [{"field": …, "message": …}]}}` (Paddle): its detail
  and field messages are in the exception message.
- `tests/console` runs the test application in the `dev` environment: real HTTP requests, `.env.local` loaded (for
  `api-forge:call`); the tests keep the `test` environment and its mocked APIs.

## 0.3.0 - 2026-11-21

Hand-written REST resources and `api-forge:make:resource`; docs pages read from their HTML; a web interface in Twig
with a Flex recipe; review notes found by rules; plain JSON webhook payloads and pluggable signature schemes.

- Hand-written REST resources, without descriptors nor generated code (`Core\Rest`): one interface per action
  (`Listable`, `Readable`, `Creatable`, `Updatable`, `Deletable`; `Crud` extends the five), bodies and responses as
  PHP arrays, a trait implementing each one in an `AbstractRestResource` that only gives its path. A class implements
  the actions you use and adds its own methods. See [Hand-written REST resources](docs/rest-resources.md).
- `api-forge:make:resource` writes such a class interactively, like `make:entity`: class name, path, HTTP client,
  actions, envelope key and docs URL are asked (or given as options), and TODOs mark the shapes to fill. The classes
  go to `src/API`, namespace `App\API` (`api_forge.rest.namespace`, `api_forge.rest.source_dir`); a warning says when
  the directory on disk only differs by case (`src/Api` on macOS), which a case-sensitive server would not autoload.
- Docs pages: their HTML keeps the nesting of the fields, which their text loses. `<example>.docs.html` next to the
  `.docs.md` (`DocsPage`) gives each field its parents (`DocsHtml`: a field is an element holding its name then its
  type; its fields are inside its block, by containment, so a second section of the page stays apart), and the
  alignment with the example is then by path (`DocsAnnotator`): no counting of names ("described 5 times, found 3"),
  a missing field is said with the object holding it (`inside items[].price`), and a name described several times in
  an object marks alternatives (what is not in all of them is optional).
- Web interface, docs boxes: a paste from the page in the browser keeps its HTML (the box says how many fields it
  holds); saving writes it cleaned (`.docs.html`, no styles or scripts: 1.6 MB → 40 KB on a real page) and writes the
  text from it, in the form the text capture reads (a browser's text splits each field on lines). A badge says when
  the nesting is known; the add form of a missing field then chooses its level by itself.
- Docs: an empty `[]` where the docs say `object` is an empty object, not another type (a PHP array can't write `{}`,
  and PHP APIs send `[]` for an empty object).
- Web interface, editor of a PHP array or a JSON file: *View as JSON* / *View as PHP array* shows the content in the
  other format (JSON folds its objects in the gutter; `/api/<api>/convert`, with the importer's reader); Save writes the
  file in its own format; back with nothing changed, the file's own text (comments, layout) comes back. The comments
  of a PHP array can't go to JSON: the editor says so.
- Web interface, notes page: *Your type files* lists the type and object files (`.array`, `-type.json`, `-object.json`…)
  with the examples that use them; each one opens in the editor in the page (Save imports those examples again).
  *New type file* creates one there from scratch (PHP array `<name>.array`, or JSON `<name>-type.json`, as the notes
  name them; the *Add a type* page names its arrays `<name>.array` too).
- Web interface, notes: the HTML of a docs page (`.docs.html`) is listed with the files of the note, next to its text.
- A clipboard page (`/clipboard`) shows what a copy holds (text and HTML) and keeps both in `var/api-forge/web/`.
- Web interface, a field of the docs missing from the current structure: found next to its anchor in the files the
  examples point to (a type file); the user chooses its level (next to the anchor, or one level up after each object
  holding it: the page has no indentation); a list in the docs is added as a list, its type file holding one item.
- Web interface: Twig templates (`twig/twig`, in `templates/` at the root of the bundle), overridable per project in
  `templates/bundles/ApiForgeBundle/`, as for any Symfony bundle; the notes page split into parts (`templates/notes/`).
  The plain PHP templates are gone.
- A Symfony Flex recipe (`recipe/snorky22/symfony-api-forge/0.3/`, for symfony/recipes-contrib): registers the bundle,
  copies `config/packages/api_forge.yaml`, and says how to start.
- Web interface, review notes: "the current structure" (the JSON or the array of an example) instead of the vaguer
  "the example" in the sentences and the kinds (*Not in the current structure*, *Value missing*, *Structure differs*);
  the importer's own text stays in the raw note.
- Web interface, a field of the docs missing from the example: added before the field the docs put after it too (first
  field of an object), in PHP array examples as in JSON ones (`PhpText`, the layout kept), and in webhook payloads
  (imported again); between an object and one of its fields, it goes first in that object.
- Web interface, code boxes of the notes: after an error, the box holds what was submitted (with its name, format and
  placement) and its note opens again; once the type file exists, the box shows its content, and saving updates it
  (the examples that point to it are imported again).
- PHP arrays written by hand: the habits of JSON are said with their line and the fix: ":" instead of "=>", a missing
  "=>" between a key and its value, a missing "," after a value (a raw PHP parse error has its line too).
- Web interface: the code boxes of the notes hold code only (the fields the docs list are shown beside the box, not as
  comments in it), with their button right under the box; Ctrl/Cmd-S in the code box of a form submits it.
- Alternative forms of an item: two keys the docs mark required, each missing from some items of the example, are
  typed optional (a price id, or a price); a single required key missing from an item stays required.
- Web interface: a field of the docs missing from the example is described in a type file (started from a checklist
  of the fields the docs list after it) and added to the example, next to the field it follows or as a new item of the
  list instead of it (another form of the item), then imported again.
- Web interface, review notes: each note says the part of the API it is about (request body, response, object of the
  resource, webhook payload), as a badge next to its kind.
- New review notes, found by rules (`ValueReview`, `DocsAnnotator`): a field with two kinds of values in the example (an
  object here, a list there: one is probably wrong), a list of lists of objects (often a type file holding a list, used
  as one item), and a field of another type than the one the docs give its name everywhere (`integer` in the docs, a
  text in the example), even when the docs page and the example could not be paired.
- Accepted notes are remembered (`accepted`, next to `review` in the descriptors): an import that writes them again
  does not show them again.
- Web interface: an example file that can't be read is said on the dashboard and the notes, with its error; the editor
  and the new type file refuse a file used as one item of a list that holds a list.
- Web interface, Fix forms: each key says which part of the docs its file comes from (the request body, the response,
  the webhook payload, an object or a type file), not only the file name.
- Web interface, Fix of an unknown key: "a date-time", "a date" (text in JSON, typed `string`, written as an example
  date) and "a decimal number" join the simple choices.
- Web interface: the placeholders of the API form are generic examples ("e.g. https://api.example.com/"): they were
  Paddle's real values, which looked like a form already filled in when describing Paddle (and saved nothing).
- Web interface, review notes: an unknown key can be described in a new type file from its note (a name proposed from
  the key, a PHP array or JSON, pre-filled with the fields the docs page lists): written, pointed to by the example,
  imported again, and offered to the other notes.
- Webhook payloads name the keys they leave unknown (`"mixed"`, `"list<mixed>"`), as endpoint responses do: on the object
  of the resource when the payload holds one, on the event otherwise; the web interface offers their Fix.
- The object of a resource records its sources, the examples it is described from (`object.sources`: a file, and where
  the objects are in it), and is described from all of them, merged (`ObjectSources`), each with its docs page.
  Importing a source again describes the object again; another example is kept out by default (a note says it differs)
  and `--object=merge|replace` (on `api-forge:import` and `api-forge:import-webhook`) merges or replaces; objects without
  recorded sources merge with the examples found by the conventions. `--force` replaces with a new example, never drops
  the other sources of a source. Web interface: **Merge both** / **Replace with this one** on the note, the sources in
  the object box. `ShapeReview` names the unknown keys for every importer.
- Plain JSON responses holding objects of their resource: when `data` holds an object, or a list of objects, for an
  operation of the resource, the import sets the resource `object` shape from them (with the docs page), and the
  operation gets `response: {data: list|object, shape: <other members>}`; the generated return type is the other
  members plus `data: list<Object>` (or `Object`), and the doctor checks the objects. The object's notes come with the
  import result. An object already described from another example is kept, with a note; `--force` replaces it.
- Web interface: the object of a resource can have a file of its own, `<object>-object.array`. A note about it shows where
  the object is described, and **Create … and edit it** makes the file from the object of a payload (which then points to
  it), then opens it. **Save & import** in the editor imports again the payloads and examples that point to a file (also
  through other files), webhook payloads included; Fix writes in PHP arrays with their syntax, and in the files a payload
  points to. The notes about objects shared by events say that there is one description, and where.
- Web interface, review notes: grouped by where they apply (descriptor, operation or event), with a summary of their
  kinds; each note is an accordion item (native `<details>`, no script) titled by the issue in a line and a badge of its
  kind; opened, it says what api-forge found, what it means for the generated code, and what you can do, as lists, with
  names, files, paths and lines highlighted. `NoteGuide` says every kind of note (it replaces `NoteExplainer` and
  `NoteAdvice`); unknown notes still get a title and a way out. The kinds of the summary filter the notes: click a kind to
  see only it (again: all), Shift-click to hide or show it (`assets/notes.js`, remembered per API in the browser).
- Web interface: webhooks. A card on the dashboard, a **Webhooks** page (how deliveries are received, the events by
  entity, typed or not, with their notes) and a **Webhook payload** screen (the payload example and the docs page of an
  event, checked, saved as `webhook-<event>.json` / `.docs.md`, imported). Notes of an event link its payload and docs
  page, and **Fix** writes in the payload and imports it again. `WebhookImportRunner` holds the work of
  `api-forge:import-webhook`, for the command and the web interface.
- Plain JSON webhook payloads holding an object of a resource: `envelope` in `_webhooks.yaml` (key of the object, default
  `data`, and the shape of the other members) lets events use `resource`, as in JSON:API; their payload type is the
  envelope plus `data: <Object>`. `api-forge:import-webhook --payload` sets the object shape of the resource (named after
  the event entity: `transaction.completed` gives `transactions`), the envelope, and the resource of the other events
  of the entity (with a review note). The events table no longer guesses resources for plain JSON APIs. `--force` also
  replaces the object shape and the envelope.
- `api-forge:import-webhook` reads the docs page of a payload copied as text (`webhook-<event>.docs.md` next to it, or
  `--docs`): required fields, nulls and enums, as for responses (for JSON:API, applied to `data` and `meta`); what it
  cannot settle goes to the event's `review`. `--force` replaces the shape of the event of each payload.
- Docs page as text: a name counted differently by the page and the example now counts, and lists, its occurrences under
  an object the example shows empty (`null`, `[]`), and says to give that object an example value (it said "described 1
  time, found 1 time"). Still nothing is applied to such a name: without indentation, the page cannot tell which
  occurrence is the example's.
- Pluggable webhook signature schemes: the signed content can include the timestamp (`content: '{timestamp}:{body}'`),
  the signature header can be structured (`parts`: `ts=…;h1=…`, `t=…,v1=…`, with its `separator`), several signatures
  in the header are accepted while a secret rotates, and a `tolerance` rejects stale timestamps. Generated parsers only
  carry the new constants when the scheme uses them. `sign()` takes an optional timestamp.
- Registration hint: `events` accepts `list[].name` when the provider lists its subscribed events as objects.

## 0.2.0 - 2026-11-09

Doctors, local webhook testing, a local web interface, and documentation pages as an input.

- The docs page as text is read through a vocabulary of the words of types and flags (`DocsVocabulary`): the types and
  their aliases (`int`, `bool`, `float`, `map`, `list`…), `array of strings` / `string[]` / `list<integer>` (the type of the
  items types an empty list in the example), the formats (`date-time`, `uuid`, `uri`, `(iso-8601)`…), and the flags
  `required` / `mandatory` / `*`, `optional` / `?`, `nullable` / `| null`, `deprecated`, `read-only`, `write-only`, in any
  order and with any punctuation (`name: string, required`, `token (string, required)`); a line with an unknown word is
  not a field. `DocsEntry` keeps the item type and the flags (`deprecated`, `readOnly` and `writeOnly` are not used yet)

- The docs page as text is also read when it is copied as Markdown, with spaces between the name, the type and `required`
  (`name string required`, `created_at string (date-time) required`), as well as in the glued web copy; sentences of a
  description are not taken for fields (`DocsCapture`)

- Web editor: the code boxes of the forms (the wizard screens too) start as tall as their content, between their rows and about
  half of the window, instead of a fixed small height

- Web editor: two chevron buttons make the editor shorter or taller by five lines (120 px to 95% of the window)

- Web interface, editing a done step: every button of the first four steps stays enabled (**Edit** the description of the
  API, which keeps what the form does not hold; **New endpoint** and an **Edit** link per endpoint; **Review**; **Generate
  again**). A step is done only if the previous ones are, so editing one makes the next ones to do again, and the doctor
  is to do again when a descriptor or the generated code is newer than its last run. An endpoint that exists can be
  edited or replaced from **New endpoint** instead of being refused

- Review notes that say what to do. The docs annotation groups its notes by cause: an object the docs call free-form and
  the example fills is one note (not one per key), the fields the docs describe inside an object the example shows
  empty are one note, a field the docs have and the example lacks says where it sits in the docs ("between "a" and
  "b"") and its values, a field the example has and the docs lack says to complete the pasted text or remove it. In the
  web interface each note is a sentence naming the file to change, with the files of the part concerned (body or
  response, with the docs page at the line of the note) and their role, and a **Make it free-form** fix
  (`JsonText`, an edit of the example that keeps its layout)

- Web interface: the doctor step of the dashboard is done (green) when the last run found no problem and no descriptor changed
  since; it says when it ran, or that it found problems; the last run is kept in `var/api-forge/web/doctor-<api>.json`

- Web interface, **New endpoint**: step 2 is a wizard of four screens (method and path; request: query parameters, body and its
  docs page; response and its docs page; import), each one writing its files, which are the only state: the dashboard lists
  the endpoints (method, path, "no response yet", "not imported") and continues one where it was left. The operation and the
  resource come from the method and the path; a variant names a second example of the same endpoint. "Add an example" stays
  as an advanced option

- Request bodies: `<operation>-<resource>.body.json` (or `.body.array`) next to the `.curl` is the body of the request, as
  `<operation>-<resource>.json` is its response; `<operation>-<resource>.body.docs.md` is the docs page of the body, whose
  `required` marks make the other keys optional (without it a note asks to mark them); a body given twice (`-d` and the
  file) is refused. The web form has a box for each. Documented in `docs/workflow.md` (the files, and which JSON is which)

- Web interface, step 2 starts from the examples already in `tests/Fixtures/<api>/`: the ones not imported are flagged and
  imported together (`POST /api/<api>/import-all`), and an invalid descriptor shows an "Import <example> again" button that
  makes it again from its example; the blank form is only for a new example

- Web interface, review notes: a **Fix** form for each key a `mixed` / `list<mixed>` note lists (what is it: one of the type
  files, text, a number, yes/no, a free-form object, a list); the page writes the value in the example, imports it again
  with its variants and shows the notes again. The examples come first in a note, the descriptor is under "Advanced".
  Descriptor errors are said the plain way (`DescriptorErrors`), with a hint when a shape holds a file name; the checkboxes
  of the notes no longer wrap the other forms

- Web interface: nothing to run in a terminal. The generate and doctor pages say which command their button runs
  (`php bin/console api-forge:doctor <api>`) and which variables the doctor reads (key, host); the doctor page has no
  checkbox anymore; the editor of an example has **Save & import** (saves, imports the example again with `--force` and
  its variants after it, links to the notes or to generate); `POST /api/<api>/import` answers JSON

- Web editor: typing `{` closes it (Ace only does so before a closing bracket, or on Enter), as `[`, `(` and quotes do

- Web interface: an Ace editor wherever a file is to be edited (`docs/web.md`): the edit links of the dashboard, the notes
  (descriptor, examples, the docs page at the line of the note) and the results open the file in the page, with Save and
  Restore, error lines marked, Ctrl-S, JSON format, find, go to line, wrap, invisible characters, text size, all the
  options of Ace, light and Cobalt themes; the code boxes of the forms are editors too, in the language of their radio
  buttons. Descriptors can be edited (YAML checked, the loader's findings as warnings). Progressive enhancement: plain
  text areas without JavaScript. Ace 1.43.6 (BSD-3) shipped, 1.2 MB
- `api-forge:serve`: a local web interface of the workflow (`docs/web.md`), on PHP's built-in server (127.0.0.1 only,
  not in prod, no framework, Bootstrap 5.3 shipped): a form for each step: describe the API, paste the examples of the
  docs (written with the right names, checked, then imported), type files, edit and import again, review and delete
  the notes, generate, run the doctor. Stateless: the state is read from the project's files. Host and token checks;
  it writes only `tests/Fixtures/<api>/` and `config/api/<api>/`
- `ImportRunner` and `GenerateRunner`: the work of `api-forge:import` and `api-forge:generate` as classes, shared with the
  web interface; `Guide::progress()` (the state of an API as data); `DescriptorStore::removeReviewNotes()`

- `docs/workflow.md` rewritten as a step-by-step workflow: the files and what api-forge reads from their names, which file for
  what the docs give, giving the request (curl or array: `request`, `query`, `headers`, `body`), the response, type files and
  the docs page as text, importing again, and a worked example (Paddle prices)

- The documentation page as text: `<operation>-<resource>.docs.md` next to an example (or `api-forge:import --docs`) is the
  copy of the field list of the docs page. `DocsCapture` reads it (fields, `| null`, `required`, formats, defaults, `Values`
  of an enum, unless the page cuts the list), `DocsAnnotator` aligns it with the structure of the example (the copy is
  flat; names counted differently by the page and the example are not applied and reported, what only the page
  describes is set aside) and `ArrayShapeGenerator::generate()` uses it: optional keys, nullable values, enum literals, the
  type of what the example leaves `mixed`; a documented field found in the example under another parent is reported. Plain JSON responses only

- The review notes about `mixed` and `list<mixed>` list the keys concerned as paths (`data[].trial_period`, up to 10)

- Array examples accept the extension `.array`: the bare array literal, without `<?php return`
- The review note of a response or request body that is not JSON says why (`LenientJsonDecoder::explain()`): the
  line of a single-quoted string, or the JSON error

- Examples can point to other data files, as API documentation points to types it describes elsewhere: a value
  that is a relative file name with a data extension (`"duration-type.json"`, `'money-type.php'`) is replaced by
  the content of that file, in JSON examples, array examples (request body and response), objects and webhook
  payloads. Resolved from the directory of the file that holds it, nested, cycles refused, a missing file is an
  error, a leading backslash keeps a string as it is; documents without such a value are untouched;
  `<type>-type.json|php` files are left out of the examples `api-forge:guide` proposes to import.
  `ExampleFormat::json()` is replaced by `document()` and `operation()` takes the resolver

- Documentation examples written as PHP arrays (`<operation>-<resource>.php`), for what the docs describe in prose
  only: `request` (`METHOD path` or URL), `query`, `headers`, `body` and `response`. `api-forge:import` turns
  them into the curl command and JSON response it reads; `import-object` and `import-webhook --payload` accept
  an array as the JSON document; `api-forge:guide` lists them with the examples to import. The file is read as
  data, never run (`PhpLiteral`: arrays, strings, numbers, true/false/null; comments allowed; anything else
  is refused with its line). `ExampleFormat` (tag `api_forge.example_format`) adds other formats of
  documentation examples; `ExampleReader` reads them

- `api-forge:yaml-to-php`: a YAML file (a descriptor) as a PHP array literal, multi-line strings as nowdocs;
  the code is checked (tokens of a literal only, then evaluated and compared with the parsed YAML, keys,
  order and types) before it is printed or written; `--output` writes a file that returns the array and
  never overwrites without `--force`; comments, which PHP data can't carry, are listed on stderr

- Hosts chosen at runtime: `environments` (other hosts of the API, e.g. a sandbox) and `base_uri_env` in
  `_api.yaml`; the generated client uses the environment variable, `base_uri` by default; the importer
  accepts the URLs of every listed host and suggests this setup for a first import from a sandbox host;
  the doctor tells the host in use

- `api-forge:guide`: the workflow, the naming of the documentation examples (`tests/Fixtures/<api>/`,
  `<operation>-<resource>.curl` / `.json`…, documented in `docs/workflow.md`), and the state of an API with
  its next step and the commands to copy (examples not imported yet, generation, doctor)

- Generated doctors: `Generated/<Namespace>Doctor.php`, regenerated with the services, checks the
  environment variables of the API and calls its probe (`doctor.probe` in `_api.yaml`, a harmless `GET`,
  guessed by the importer, validated by the loader), diagnosing unreachable hosts, rejected credentials,
  wrong base URIs, rate limits and provider errors; `api-forge:doctor` runs them with the webhook checks
- Webhook delivery inbox (development, `api_forge.webhook_inbox`): every delivery to `/webhook/{type}` is
  recorded with its origin (provider, simulated, ping) and outcome (consumed, queued then updated by the
  Messenger worker, rejected with the reason, failed); `api-forge:webhook:inbox` lists and shows them,
  `api-forge:webhook:replay` delivers one again; the doctor reports the last deliveries;
  `AbstractSignedRequestParser::describe()`
- Doctor, webhooks: event coverage (the events the application's consumer handles); `registration` in
  `_webhooks.yaml` tells the generated doctor how to read the webhooks registered at the provider, checked
  against the endpoint path and the handled events, and pinged; `ApiDiagnosis` runs the whole diagnosis of
  an API (for api-forge:doctor and bundles built on it); `api-forge:doctor --no-ping`
- Doctor contract check: the probe's response is compared with its shape in the descriptor (missing and
  new fields, types, enum values), with `ShapeChecker`, a runtime checker of values against array shapes.
  After upgrading, regenerate the services: the generated `probe()` now returns the response (a doctor
  generated before doesn't match `AbstractApiDoctor`; change its `probe(): void` to `probe(): array` with a
  `return` if the kernel can't boot to regenerate)

- `api-forge:webhook:send`: simulated webhook deliveries, signed with the routing secret, in-process or
  over HTTP, with values replaced in the payload (`--set`); no tunnel nor real event needed
- `WebhookTestTrait::sendWebhook()`: signed deliveries in functional tests
- `AbstractSignedRequestParser::deliveryHeaders()`: the headers of a delivery, as the API sends them
- `api-forge:webhook:check`: checks the webhook chain (routes, parser, secret, consumer, Messenger) and,
  with `--ping`, a public URL (tunnel); `WebhookDiagnostics`, `WebhookSender::ping()`,
  `AbstractSignedRequestParser::pingPayload()`; checks are `Dev\Doctor\Check` objects
- Descriptors: `body.id` (JSON:API) puts the resource id, the last path parameter, in the request
  document of actions like `POST orders/{id}/refund`; the importer sets it when the example document has
  an id. PATCH and PUT keep doing it by default
- `api-forge:webhook:send --url` only reports success for the endpoint's 202: another 2xx means the URL
  reaches another page (path missing)

- Example: Lemon Squeezy subscriptions, subscription invoices and license keys (object shapes reviewed
  against the attribute docs), which types the payloads of 13 more webhook events; webhook `meta` shape
  completed (`test_mode`, `webhook_id`, `custom_data`); signing scheme checked against the docs

## 0.1.0 - 2026-10-30

First release.

- `api-forge:import`: curl commands and example responses → descriptors
- `api-forge:import-object`: resource object examples → object shapes, several examples merged into one
- `api-forge:import-webhook`: events table and payload examples → `_webhooks.yaml`
- `api-forge:generate`: strict validation of the descriptors, generation of the resource services, entry
  point, webhook request parser, event constants and payload types, base consumer, and configuration
  (scoped HTTP client, webhook routing); `--check` and `--strict` for CI
- `api-forge:json-to-php`: JSON example → PHP array literal and PHPDoc array shape
- Runtime classes (`Snorky22\ApiForge\Core`): JSON and JSON:API resources, pagination, `ApiException`,
  signed webhook request parser, event consumer
- Example: Lemon Squeezy customers, orders, checkouts and webhooks, in `examples/lemonsqueezy/`
