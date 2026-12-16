<?php

namespace Snorky22\ApiForge\Command;

use Snorky22\ApiForge\Dev\Rest\ResourceMaker;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(
    name: 'api-forge:make:resource',
    description: 'Writes a hand-written REST resource class, asking for what it needs',
    help: <<<'HELP'
        Asks for the path, the HTTP client and the actions, then writes the class with TODOs for the shapes:

          <info>php %command.full_name%</info>
          <info>php %command.full_name% Paddle\\Prices --actions=list,get,update --envelope=data --no-interaction</info>

        The class name is relative to api_forge.rest.namespace (App\API by default), and written in its directory
        (api_forge.rest.source_dir, src/API).

        When the class exists, the command offers the actions it does not have yet, and adds those chosen (use
        statements, interfaces, traits, annotations); the rest of the file is kept as it is:

          <info>php %command.full_name% Paddle\\Prices --actions=get,create</info>
        HELP,
)]
final class MakeResourceCommand
{
    private const CHOICES = [
        'list' => 'GET {path}',
        'get' => 'GET {path}/{id}',
        'create' => 'POST {path}',
        'update' => 'PATCH {path}/{id}',
        'delete' => 'DELETE {path}/{id}',
    ];

    private const GLOBAL_KEY = 'global';
    private const PER_CALL = 'per-call';
    private const BEARER = 'bearer';
    private const OTHER = 'other';

    public function __construct(
        private readonly ResourceMaker $maker,
        private readonly string $projectDir,
        private readonly string $namespace,
        private readonly string $sourceDir,
        private readonly string $configDir = 'config/packages',
        private readonly string $generatedConfigDir = 'config/packages',
    ) {
    }

    public function __invoke(
        InputInterface $input,
        SymfonyStyle $io,
        #[Argument('Class name, relative to api_forge.rest.namespace (App\API), e.g. "Paddle\Prices"')] ?string $class = null,
        #[Option('Endpoint of the resource from the docs, "https://" optional, e.g. "api.paddle.com/prices"')] ?string $endpoint = null,
        #[Option('Path of the resource, relative to the base URI (default: from the endpoint, or the class name)')] ?string $path = null,
        #[Option('Service id of the scoped HTTP client (default: from the namespace, "paddle.client")')] ?string $client = null,
        #[Option('Comma-separated actions: list, get, create, update, delete (default: list,get)')] ?string $actions = null,
        #[Option('Key wrapping the responses, e.g. "data" (default: none)')] ?string $envelope = null,
        #[Option('URL of the API docs for this resource')] ?string $docs = null,
        #[Option('Environment variable holding the API key, sent as "Authorization: Bearer", or in the header of --key-header (default: from the client, "PADDLE_API_KEY")')] ?string $keyEnv = null,
        #[Option('Project directory to write into (default: this project)')] ?string $output = null,
        #[Option('The client reads the environment variable only: no key provider class (default: one is written next to the resources, asked when the variable is empty)')] bool $noKeyProvider = false,
        #[Option('The client carries no API key: each call gives its own with withOptions(), e.g. the key of the user (no variable, no key provider)')] bool $keyPerCall = false,
        #[Option('Header carrying the API key instead of "Authorization: Bearer", e.g. "x-api-key" (default: Authorization: Bearer)')] ?string $keyHeader = null,
    ): int {
        $interactive = $input->isInteractive();
        if (null === $class && $interactive) {
            // Autocompleted with the namespaces and classes already there (in a terminal)
            $question = new Question(\sprintf('Class name, relative to %s (e.g. Paddle\Prices)', $this->namespace));
            $question->setAutocompleterValues($this->maker->existingNames($this->sourceRoot($output)));
            $question->setValidator(self::required(...));
            $class = $io->askQuestion($question);
        }
        if (null === $class || '' === trim($class, '\\ ')) {
            $io->error('The class name is required.');

            return Command::FAILURE;
        }
        if (null !== $keyHeader && !$this->maker->isHeaderName($keyHeader = trim($keyHeader))) {
            $io->error(\sprintf('"%s" is not a header name (letters, digits and hyphens), e.g. "x-api-key".', $keyHeader));

            return Command::FAILURE;
        }
        $class = trim($class, '\\ ');
        if (!preg_match('/^[A-Z]\w*(\\\\[A-Z]\w*)*$/', $class)) {
            $io->error(\sprintf('"%s" is not a class name: segments starting with a capital letter, separated by "\".', $class));

            return Command::FAILURE;
        }

        $file = $this->sourceRoot($output).'/'.str_replace('\\', '/', $class).'.php';
        if (file_exists($file)) {
            return $this->addActions($io, $interactive, $file, $this->namespace.'\\'.$class, $actions, $envelope, $endpoint, $output, $keyEnv, !$noKeyProvider && !$keyPerCall, $keyPerCall, $keyHeader);
        }

        // First steps: where the API key comes from, and how it is sent. Not asked when an option answers them, or when
        // the client of the API is declared already (its configuration is not written again).
        if ($interactive && null === $this->declaredClientFor($class, $client, $output)) {
            if (!$keyPerCall && !$noKeyProvider && null === $keyEnv) {
                $keyPerCall = self::PER_CALL === $io->askQuestion(new ChoiceQuestion(
                    'Where does the API key come from?',
                    [
                        self::GLOBAL_KEY => 'One key for the application, in an environment variable (.env.local)',
                        self::PER_CALL => 'Each call gives its own key, e.g. the key of the user: the client carries no key',
                    ],
                    self::GLOBAL_KEY,
                ));
            }
            if (null === $keyHeader) {
                $sent = (string) $io->askQuestion(new ChoiceQuestion(
                    'How is the API key sent?',
                    [
                        self::BEARER => 'Authorization: Bearer <key>',
                        'x-api-key' => 'x-api-key: <key> (Exa, Anthropic, …)',
                        'api-key' => 'api-key: <key>',
                        'x-auth-token' => 'x-auth-token: <key>',
                        self::OTHER => 'Another header: you type its name',
                    ],
                    self::BEARER,
                ));
                $keyHeader = match ($sent) {
                    self::BEARER => null,
                    self::OTHER => $io->ask('Name of the header', 'x-api-key', function (?string $value): string {
                        $value = trim((string) $value);
                        if (!$this->maker->isHeaderName($value)) {
                            throw new \InvalidArgumentException('Letters, digits and hyphens only, e.g. x-api-key.');
                        }

                        return $value;
                    }),
                    default => $sent,
                };
            }
        }

        if (null === $endpoint && $interactive) {
            $endpoint = $io->ask('Endpoint of the resource, from the docs, e.g. api.paddle.com/prices (empty: none)', null, function (?string $value): ?string {
                return null === $value || '' === trim($value) ? null : $this->maker->normalizeEndpoint($value);
            });
        } elseif (null !== $endpoint) {
            try {
                $endpoint = $this->maker->normalizeEndpoint($endpoint);
            } catch (\InvalidArgumentException $e) {
                $io->error($e->getMessage());

                return Command::FAILURE;
            }
        }
        $defaultPath = (null === $endpoint ? null : $this->maker->pathOf($endpoint)) ?? $this->maker->defaultPath($class);

        if ($interactive) {
            $path ??= $io->ask('Path of the resource, relative to the base URI of the API', $defaultPath, self::required(...));
            $client ??= $io->ask('Service id of the scoped HTTP client', $this->defaultClient($io, $class, $output), self::required(...));
            if (null === $actions) {
                $question = new ChoiceQuestion('Actions (comma-separated)', self::CHOICES, 'list,get');
                $question->setMultiselect(true);
                $question->setMaxAttempts(3);
                $actions = implode(',', (array) $io->askQuestion($question));
            }
            $envelope ??= $io->ask('Key wrapping the responses, e.g. "data" (empty: none)');
            $docs ??= $io->ask('URL of the API docs for this resource (empty: none)');
        }

        $path ??= $defaultPath;
        $client ??= $this->defaultClient($io, $class, $output);
        $list = array_values(array_filter(array_map('trim', explode(',', $actions ?? 'list,get'))));

        try {
            $code = $this->maker->make($this->namespace.'\\'.$class, trim($path, '/'), $client, $list, '' === $envelope ? null : $envelope, '' === $docs ? null : $docs, $endpoint);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        (new Filesystem())->dumpFile($file, $code);
        $io->success(\sprintf('Written: %s', $file));
        if (null !== $other = self::otherCase(rtrim($output ?? $this->projectDir, '/'), trim($this->sourceDir, '/'))) {
            $io->warning(\sprintf('The directory is "%s", not "%s": the file system ignores the case here, a case-sensitive one (Linux) would not find the class. Rename the directory, or set api_forge.rest.source_dir.', $other, trim($this->sourceDir, '/')));
        }
        $this->writeClientConfiguration($io, $interactive, $output, $client, $endpoint, trim($path, '/'), $keyEnv, !$noKeyProvider && !$keyPerCall, $file, $this->namespace.'\\'.$class, $keyPerCall, $keyHeader);
        $io->text(\sprintf('Next: fill the TODOs of %s (the keys you use).', basename($file)));

        return Command::SUCCESS;
    }

    /**
     * The scoped client of the API when a configuration file declares it already (the one asked with --client, else
     * the one of the API of the class), else null.
     */
    private function declaredClientFor(string $class, ?string $client, ?string $output): ?string
    {
        if (null !== $client) {
            return null !== $this->maker->declaringFile($this->configDirectories($output), $client) ? $client : null;
        }

        return $this->maker->declaredClient($this->configDirectories($output), $class);
    }

    /**
     * The client of the API: the one declared already (by a generated file too), else from the namespace.
     */
    private function defaultClient(SymfonyStyle $io, string $class, ?string $output): string
    {
        if (null !== $declared = $this->maker->declaredClient($this->configDirectories($output), $class)) {
            $io->text(\sprintf('The scoped client "%s" is declared already for this API: it is the default.', $declared));

            return $declared;
        }

        return $this->maker->defaultClient($class);
    }

    /**
     * The configuration directories where a client may be declared: the one of this command, and the one of the
     * generated code.
     *
     * @return list<string>
     */
    private function configDirectories(?string $output): array
    {
        $root = rtrim($output ?? $this->projectDir, '/');

        return array_values(array_unique([$root.'/'.trim($this->configDir, '/'), $root.'/'.trim($this->generatedConfigDir, '/')]));
    }

    private function sourceRoot(?string $output): string
    {
        return rtrim($output ?? $this->projectDir, '/').'/'.trim($this->sourceDir, '/');
    }

    /**
     * The class exists: asks for its endpoint when it does not record one, and adds the actions it does not have
     * yet, chosen among them.
     */
    private function addActions(SymfonyStyle $io, bool $interactive, string $file, string $class, ?string $actions, ?string $envelope, ?string $endpoint, ?string $output, ?string $keyEnv, bool $keyProvider, bool $keyPerCall, ?string $keyHeader = null): int
    {
        $code = $original = (string) file_get_contents($file);
        try {
            $implemented = $this->maker->implementedActions($code);
        } catch (\InvalidArgumentException $e) {
            $io->error(\sprintf('%s: %s', $file, $e->getMessage()));

            return Command::FAILURE;
        }
        $missing = array_values(array_diff(array_keys(ResourceMaker::ACTIONS), $implemented));
        $recorded = $this->maker->endpointOf($code);
        $io->text(\sprintf('%s exists, with: %s; endpoint: %s.', basename($file), [] === $implemented ? 'no action' : implode(', ', $implemented), $recorded ?? 'none'));

        // The endpoint, when the class does not record one (or when given as an option)
        try {
            $endpoint = null === $endpoint || '' === trim($endpoint) ? null : $this->maker->normalizeEndpoint($endpoint);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        if (null === $endpoint && null === $recorded && $interactive) {
            $endpoint = $io->ask('Endpoint of the resource, from the docs, e.g. api.paddle.com/prices (empty: none)', null, function (?string $value): ?string {
                return null === $value || '' === trim($value) ? null : $this->maker->normalizeEndpoint($value);
            });
        }
        if (null !== $endpoint) {
            $code = $this->maker->withEndpoint($code, $endpoint);
        }

        // The actions
        $list = [];
        if ([] === $missing) {
            $io->text('It has all the actions.');
        } else {
            if (null === $actions && $interactive) {
                $question = new ChoiceQuestion('Actions to add (comma-separated, empty: none)', array_intersect_key(self::CHOICES, array_flip($missing)));
                $question->setMultiselect(true);
                $question->setMaxAttempts(3);
                $question->setValidator(static fn (?string $answer): array => self::choices($answer, $missing));
                $actions = implode(',', (array) $io->askQuestion($question));
            }
            if (null === $actions) {
                $io->note(\sprintf('Give the actions to add with --actions (missing: %s).', implode(', ', $missing)));
            }
            $list = array_values(array_filter(array_map('trim', explode(',', $actions ?? ''))));
            if ([] !== $already = array_values(array_intersect($list, $implemented))) {
                $io->note(\sprintf('Already there, left as they are: %s.', implode(', ', $already)));
            }
            $list = array_values(array_diff($list, $implemented));
        }

        if ([] !== $list) {
            // The key wrapping the responses: as the class says it, else asked
            $found = $this->maker->envelopeOf($code);
            if (false !== $found) {
                $envelope = $found;
            } elseif (null === $envelope && $interactive) {
                $envelope = $io->ask('Key wrapping the responses, e.g. "data" (empty: none)');
            }
            try {
                $code = $this->maker->addActions($code, $class, $list, '' === $envelope ? null : $envelope);
            } catch (\InvalidArgumentException $e) {
                $io->error($e->getMessage());

                return Command::FAILURE;
            }
        }

        $client = $this->maker->clientIn($code) ?? $this->maker->defaultClient($class);
        $endpoint ??= $recorded;
        if ($code === $original) {
            $this->writeClientConfiguration($io, $interactive, $output, $client, $endpoint, $this->maker->pathIn($code), $keyEnv, $keyProvider, $file, $class, $keyPerCall, $keyHeader);
            $io->success('Nothing to change in the class.');

            return Command::SUCCESS;
        }
        (new Filesystem())->dumpFile($file, $code);
        $changes = [];
        if ([] !== $list) {
            $changes[] = implode(', ', array_values(array_intersect(array_keys(ResourceMaker::ACTIONS), $list)));
        }
        if (null === $recorded && null !== $endpoint) {
            $changes[] = 'the endpoint';
        }
        $io->success(\sprintf('Added %s to %s', implode(' and ', $changes), $file));
        if ([] !== $list) {
            $io->text('Fill the new TODO shapes (array<string, mixed>) with the keys you use.');
        }
        $this->writeClientConfiguration($io, $interactive, $output, $client, $endpoint, $this->maker->pathIn($code), $keyEnv, $keyProvider, $file, $class, $keyPerCall, $keyHeader);

        return Command::SUCCESS;
    }

    /**
     * The answer of a multiselect question on actions, empty allowed.
     *
     * @param list<string> $allowed
     *
     * @return list<string>
     */
    private static function choices(?string $answer, array $allowed): array
    {
        $chosen = array_values(array_filter(array_map('trim', explode(',', (string) $answer))));
        if ([] !== $unknown = array_diff($chosen, $allowed)) {
            throw new \InvalidArgumentException(\sprintf('Unknown or present action(s): %s. Choose among: %s.', implode(', ', $unknown), implode(', ', $allowed)));
        }

        return $chosen;
    }

    /**
     * Writes the configuration of the scoped client, unless a file of the configuration directory declares it; fills
     * in the base URI of a file written without it. A new client also gets the key provider of its API, next to the
     * resources (and the env var processor that asks it, once for every API), unless $keyProvider is false.
     *
     * @param string $classFile the file of the resource the command works on, which says where the API's classes are
     * @param string $className its fully qualified name, which says their namespace
     */
    private function writeClientConfiguration(SymfonyStyle $io, bool $interactive, ?string $output, string $client, ?string $endpoint, ?string $path, ?string $keyEnv, bool $keyProvider, string $classFile, string $className, bool $keyPerCall = false, ?string $keyHeader = null): void
    {
        $directory = rtrim($output ?? $this->projectDir, '/').'/'.trim($this->configDir, '/');
        $file = $directory.'/'.$this->maker->clientFile($client);
        $baseUri = null === $endpoint || null === $path ? null : $this->maker->baseUri($endpoint, $path);
        if (null !== $endpoint && null === $baseUri) {
            $io->warning(\sprintf('The endpoint "%s" does not end with the path "%s": write the base URI of the client by hand.', $endpoint, $path ?? ''));
        }

        if (null !== $declared = $this->maker->declaringFile($this->configDirectories($output), $client)) {
            $content = (string) file_get_contents($declared);
            if (null !== $baseUri && $declared === $file && null !== $filled = $this->maker->withBaseUri($content, $baseUri)) {
                (new Filesystem())->dumpFile($file, $filled);
                $io->text(\sprintf('Base URI of the scoped client "%s" filled in: %s.', $client, $file));
            } else {
                $io->text(\sprintf('The scoped client "%s" is declared in %s.', $client, $declared));
            }

            return;
        }
        if ($keyPerCall) {
            (new Filesystem())->dumpFile($file, $this->maker->clientConfiguration($client, $baseUri, null, false, true, $keyHeader));
            $io->success(\sprintf('Written: %s (the scoped client "%s"%s, with no API key)', $file, $client, null === $baseUri ? ', its base URI to fill in' : ''));
            $io->text(\sprintf('Give the key with each call: $client->withOptions(%s). For another base URI (a sandbox), set %s in .env.local.', $this->maker->keyOption($keyHeader), $this->maker->envVariable($client, 'BASE_URI')));

            return;
        }
        if (null !== $keyEnv && !$this->maker->isEnvName($keyEnv)) {
            $io->warning(\sprintf('"%s" is not an environment variable name (capitals, digits and underscores): "%s" is used.', $keyEnv, $this->maker->envVariable($client)));
            $keyEnv = null;
        }
        $keyEnv ??= $interactive ? $io->ask(\sprintf('Environment variable holding the API key, sent as "%s"', $this->maker->keySent($keyHeader)), $this->maker->envVariable($client), function (?string $value): string {
            $value = trim((string) $value);
            if (!$this->maker->isEnvName($value)) {
                throw new \InvalidArgumentException('Capitals, digits and underscores only, e.g. PADDLE_API_KEY.');
            }

            return $value;
        }) : $this->maker->envVariable($client);
        (new Filesystem())->dumpFile($file, $this->maker->clientConfiguration($client, $baseUri, $keyEnv, $keyProvider, false, $keyHeader));
        $io->success(\sprintf('Written: %s (the scoped client "%s"%s)', $file, $client, null === $baseUri ? ', its base URI to fill in' : ''));
        if ($keyProvider) {
            $this->writeKeyProvider($io, $output, $client, $keyEnv, $classFile, $className);
        }
        $this->askForKey($io, $interactive, $output, $keyEnv, $this->maker->envVariable($client, 'BASE_URI'), $keyHeader);
    }

    /**
     * The key provider of the API, next to its resources (never overwritten), and the registration of the env var
     * processor that asks the providers, once for every API (unless a YAML file of the configuration has it).
     */
    private function writeKeyProvider(SymfonyStyle $io, ?string $output, string $client, string $variable, string $classFile, string $className): void
    {
        $root = rtrim($output ?? $this->projectDir, '/');
        $registration = $root.'/'.trim($this->configDir, '/').'/'.ResourceMaker::KEY_PROCESSOR_FILE;
        if (!$this->maker->keyProcessorRegistered([...$this->configDirectories($output), $root.'/config'])) {
            (new Filesystem())->dumpFile($registration, $this->maker->keyProcessorConfiguration());
            $io->text(\sprintf('Written: %s (the env var processor of `%%env(api_key:…)%%`, once for every API).', $registration));
        }

        $provider = \dirname($classFile).'/'.$this->maker->apiKeyProviderName($client).'.php';
        if (is_file($provider)) {
            $io->text(\sprintf('The key provider %s exists already: left as it is.', basename($provider)));

            return;
        }
        $namespace = substr($className, 0, (int) strrpos($className, '\\'));
        (new Filesystem())->dumpFile($provider, $this->maker->apiKeyProvider($namespace, $client, $variable));
        $io->success(\sprintf('Written: %s (asked for %s when it is empty: fill its TODO)', $provider, $variable));
    }

    /**
     * Offers to store the API key in .env.local (git-ignored), where the client reads it: asked hidden, empty to do it
     * later by hand.
     */
    private function askForKey(SymfonyStyle $io, bool $interactive, ?string $output, string $variable, string $baseUriVariable, ?string $keyHeader = null): void
    {
        $root = rtrim($output ?? $this->projectDir, '/');
        $file = $root.'/.env.local';
        if ($interactive) {
            $question = new Question(\sprintf('API key, stored in .env.local as %s (hidden; empty: you set it yourself)', $variable));
            $question->setHidden(true);
            $key = trim((string) $io->askQuestion($question));
            if ('' !== $key) {
                (new Filesystem())->dumpFile($file, $this->maker->withEnvVariable(is_file($file) ? (string) file_get_contents($file) : '', $variable, $key));
                $io->text(\sprintf('%s written in %s.', $variable, $file));
                $ignore = is_file($root.'/.gitignore') ? (string) file_get_contents($root.'/.gitignore') : '';
                if (!str_contains($ignore, '.env.local')) {
                    $io->warning('.env.local is not in .gitignore: add it, so that the key is not committed.');
                }
                $io->text(\sprintf('Requests carry "%s". For another base URI (a sandbox), set %s in .env.local.', str_replace('<key>', '<'.$variable.'>', $this->maker->keySent($keyHeader)), $baseUriVariable));

                return;
            }
        }
        $io->text(\sprintf('Set its API key in the environment, e.g. in .env.local: %s=... (and %s for another base URI, e.g. a sandbox). api-forge:call refuses to send a request while it is empty.', $variable, $baseUriVariable));
    }

    /**
     * The directory as it is on disk when its case differs from the configured one ("src/Api" for "src/API"), or null.
     */
    private static function otherCase(string $root, string $relative): ?string
    {
        $actual = [];
        foreach (explode('/', $relative) as $segment) {
            $entries = scandir($root.'/'.implode('/', $actual)) ?: [];
            $found = array_values(array_filter($entries, static fn (string $entry) => 0 === strcasecmp($entry, $segment)));
            $actual[] = \in_array($segment, $found, true) || [] === $found ? $segment : $found[0];
        }

        return implode('/', $actual) === $relative ? null : implode('/', $actual);
    }

    private static function required(?string $value): string
    {
        if (null === $value || '' === trim($value)) {
            throw new \RuntimeException('A value is required.');
        }

        return trim($value);
    }
}
