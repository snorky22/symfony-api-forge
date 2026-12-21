<?php

namespace Snorky22\ApiForge\Dev\Dto;

/**
 * Puts the generated block in the source of a class: before its closing brace the first time, in place of the
 * previous block after. The rest of the file is never touched.
 */
final class DtoSourceEditor
{
    /**
     * @param \ReflectionClass<object> $class
     * @param string                   $block the lines of {@see DtoWriter::block()}
     *
     * @return string the new source of the file (the same when nothing changes)
     *
     * @throws \InvalidArgumentException
     */
    public function apply(string $code, \ReflectionClass $class, string $block): string
    {
        $lines = explode("\n", $code);

        $start = $end = null;
        foreach ($lines as $index => $line) {
            if (null === $start && str_starts_with(trim($line), DtoWriter::START)) {
                $start = $index;
            } elseif (null !== $start && str_starts_with(trim($line), DtoWriter::END)) {
                $end = $index;
                break;
            }
        }
        if (null !== $start && null === $end) {
            throw new \InvalidArgumentException(\sprintf('%s has the start marker of the generated methods but not the end marker (%s).', $class->getName(), DtoWriter::END));
        }

        $new = explode("\n", rtrim($block, "\n"));
        if (null !== $start) {
            array_splice($lines, $start, $end - $start + 1, $new);

            return implode("\n", $lines);
        }

        foreach (['fromArray', 'toArray', 'fromJson', 'toJson'] as $method) {
            if ($class->hasMethod($method) && $class->getMethod($method)->getDeclaringClass()->getName() === $class->getName()) {
                throw new \InvalidArgumentException(\sprintf('%s has its own %s(): remove it, api-forge writes it.', $class->getName(), $method));
            }
        }

        $closing = $class->getEndLine() - 1;
        if (!isset($lines[$closing]) || '}' !== trim($lines[$closing])) {
            throw new \InvalidArgumentException(\sprintf('The closing brace of %s must be alone on its line (line %d).', $class->getName(), $closing + 1));
        }
        $previous = trim($lines[$closing - 1] ?? '');
        $insert = '' === $previous || str_ends_with($previous, '{') ? $new : ['', ...$new];
        array_splice($lines, $closing, 0, $insert);

        return implode("\n", $lines);
    }
}
