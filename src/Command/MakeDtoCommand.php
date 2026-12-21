<?php

namespace Snorky22\ApiForge\Command;

use Snorky22\ApiForge\Dev\Dto\DtoAnalyzer;
use Snorky22\ApiForge\Dev\Dto\DtoSourceEditor;
use Snorky22\ApiForge\Dev\Dto\DtoWriter;
use Snorky22\ApiForge\Dev\Rest\ResourceMaker;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(
    name: 'api-forge:make:dto',
    description: 'Adds fromArray(), toArray(), fromJson() and toJson() to a DTO class you wrote (typed public properties), and to the classes it uses',
    help: <<<'HELP'
        You write the class, with typed public properties and no methods:

          <comment>final class Money { public string $amount; public string $currencyCode; }</comment>

        The command asks for its name (namespace included) and adds <comment>fromArray()</comment> (the decoded JSON to the object),
        <comment>toArray()</comment>, <comment>fromJson()</comment> and <comment>toJson()</comment> (the same as JSON text, for a database column) to it, between two marker comments. The classes its properties use get theirs too.

          <info>php %command.full_name% App\\API\\Paddle\\Dto\\Price</info>

        In a shell, quote the name (<comment>'App\API\Paddle\Dto\Price'</comment>) or double its backslashes, as above: an unquoted backslash is removed
        and the class is not found.

        A property <comment>$currencyCode</comment> is the JSON key <comment>currency_code</comment>; <comment>#[Key('order-items')]</comment> says another. A property typed
        <comment>?string</comment> may be null; with <comment>= null</comment> as default, the key may also be absent. A list of objects is an <comment>array</comment> with
        <comment>@var list<Money></comment> above it. Run the command again after changing the class: only the block between the markers is
        replaced.
        HELP,
)]
final class MakeDtoCommand
{
    public function __construct(
        private readonly DtoAnalyzer $analyzer,
        private readonly DtoWriter $writer,
        private readonly DtoSourceEditor $editor,
        private readonly ResourceMaker $maker,
        private readonly string $projectDir,
        private readonly string $namespace,
        private readonly string $sourceDir,
    ) {
    }

    /**
     * The names to suggest when asking for the class: the namespaces and the classes already in the source directory of
     * the APIs, with the namespace in front ("App\API\Paddle\", "App\API\Paddle\Price").
     *
     * @return list<string>
     */
    public function suggestions(): array
    {
        $prefix = trim($this->namespace, '\\').'\\';
        $names = [$prefix];
        foreach ($this->maker->existingNames(rtrim($this->projectDir, '/').'/'.trim($this->sourceDir, '/')) as $name) {
            $names[] = $prefix.$name;
        }

        return $names;
    }

    /**
     * The classes already in the source directory of the APIs, to show before asking (the prompt suggests nothing
     * until a character is typed).
     *
     * @return list<string>
     */
    public function knownClasses(): array
    {
        return array_values(array_filter($this->suggestions(), static fn (string $name): bool => !str_ends_with($name, '\\')));
    }

    public function __invoke(
        InputInterface $input,
        SymfonyStyle $io,
        #[Argument('The DTO class, namespace included, e.g. "App\API\Paddle\Dto\Price"', suggestedValues: [self::class, 'suggestions'])] ?string $class = null,
    ): int {
        if (null === $class && $input->isInteractive()) {
            // Autocompleted with the namespaces and classes already there, in a terminal: type a letter, then Tab (or the arrows)
            if ([] !== $known = $this->knownClasses()) {
                $io->text(\sprintf('Classes in %s: %s', trim($this->namespace, '\\'), implode(', ', \array_slice($known, 0, 15)).(\count($known) > 15 ? ', ...' : '')));
                $io->text('Type the first letters, then Tab (or the arrows) to complete.');
            }
            $question = new Question('The DTO class you wrote, namespace included (e.g. App\API\Paddle\Dto\Price)');
            $question->setAutocompleterValues($this->suggestions());
            $class = $io->askQuestion($question);
        }
        $class = trim((string) $class, '\\ ');
        if ('' === $class) {
            $io->error('The class is required: the DTO class you wrote, namespace included.');

            return Command::FAILURE;
        }

        try {
            $classes = $this->analyzer->analyze($class);
            $files = [];
            foreach ($classes as $dto) {
                if (isset($files[$dto->file])) {
                    throw new \InvalidArgumentException(\sprintf('%s and %s are in the same file: one class per file.', $files[$dto->file]['class'], $dto->class));
                }
                $code = (string) file_get_contents($dto->file);
                $files[$dto->file] = [
                    'class' => $dto->class,
                    'old' => $code,
                    'new' => $this->editor->apply($code, new \ReflectionClass($dto->class), $this->writer->block($dto)),
                ];
            }
        } catch (\InvalidArgumentException $e) {
            $message = $e->getMessage();
            if (!str_contains($class, '\\') && !class_exists($class)) {
                $message .= ' The name has no backslash: the shell removes the backslashes of an unquoted argument. Quote the name (\'App\\API\\Paddle\\Dto\\Price\') or double them (App\\\\API\\\\Paddle\\\\Dto\\\\Price).';
            }
            $io->error($message);

            return Command::FAILURE;
        }

        $filesystem = new Filesystem();
        $rows = [];
        foreach ($files as $file => $change) {
            $state = $change['old'] === $change['new'] ? 'unchanged' : (str_contains($change['old'], DtoWriter::START) ? 'updated' : 'added');
            if ('unchanged' !== $state) {
                $filesystem->dumpFile($file, $change['new']);
            }
            $rows[] = [$state, $change['class']];
        }
        $io->table(['', 'Class'], $rows);
        $io->success(\sprintf('fromArray(), toArray(), fromJson() and toJson() in %d class%s.', \count($files), 1 === \count($files) ? '' : 'es'));
        $io->text(\sprintf('Use: \%s::fromArray($response[\'data\'])  (the keys that are not properties are left out).', $class));

        return Command::SUCCESS;
    }
}
