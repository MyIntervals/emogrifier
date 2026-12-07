<?php

declare(strict_types=1);

namespace Pelago\Emogrifier\Utilities;

/**
 * Provides a common method for parsing CSS declaration blocks.
 * These might be from actual CSS, or from the `style` attribute of an HTML DOM element.
 *
 * Caches results in the parser instance.
 *
 * @internal
 */
final class DeclarationBlockParser
{
    /**
     * @var array<non-empty-string, array<non-empty-string, string>>
     */
    private $cache = [];

    /**
     * Clears the cache of parsed declaration blocks.
     */
    public function clearCache(): void
    {
        $this->cache = [];
    }

    /**
     * CSS custom properties (variables) have case-sensitive names, so their case must be preserved.
     * Standard CSS properties have case-insensitive names, which are converted to lowercase.
     *
     * @param non-empty-string $name
     *
     * @return non-empty-string
     */
    public static function normalizePropertyName(string $name): string
    {
        if (\substr($name, 0, 2) === '--') {
            return $name;
        }

        return \strtolower($name);
    }

    /**
     * Parses a CSS declaration block into property name/value pairs.
     *
     * Example:
     *
     * The declaration block
     *
     * ```css
     *   color: #000; font-weight: bold;
     * ```
     *
     * will be parsed into the following array:
     *
     * ```php
     *   [
     *     'color' => '#000',
     *     'font-weight' => 'bold',
     *   ]
     * ```
     *
     * @param string $declarationBlock the CSS declarations block (without the curly braces)
     *
     * @return array<non-empty-string, string>
     *         the CSS declarations with the property names as array keys and the property values as array values
     *
     * @throws \UnexpectedValueException if an empty property name is encountered (which cannot happen)
     */
    public function parse(string $declarationBlock): array
    {
        $trimmedDeclarationBlock = \trim($declarationBlock, "; \n\r\t\v\x00");
        if ($trimmedDeclarationBlock === '') {
            return [];
        }

        if (isset($this->cache[$trimmedDeclarationBlock])) {
            return $this->cache[$trimmedDeclarationBlock];
        }

        $preg = new Preg();

        $declarations = $preg->split(
            '/
                # skip strings and sequences in parentheses (such as `url()` with a data URL), which may contain `;`
                (?:
                    # a double-quoted string: any characters except `"` and `\\`, or a backslash escape
                    "(?:[^"\\\\]|\\\\.)*+"
                    |
                    # a single-quoted string, in the same way
                    \'(?:[^\'\\\\]|\\\\.)*+\'
                    |
                    # a sequence in parentheses, captured as group 1 so that it can contain nested parentheses
                    (
                        \\(
                        (?:
                            # characters other than parentheses and quotes
                            [^()"\']++
                            |
                            # a double-quoted or single-quoted string, as above
                            "(?:[^"\\\\]|\\\\.)*+"
                            |
                            \'(?:[^\'\\\\]|\\\\.)*+\'
                            |
                            # nested parentheses: `(?1)` matches group 1 again
                            (?1)
                        )*+
                        \\)
                    )
                )
                # `(*SKIP)(*FAIL)` causes the above match to be consumed and discarded, so that the alternation will
                # continue looking for a `;` not within a string or parentheses, to be used for splitting.
                (*SKIP)(*FAIL)
                |
                # a `;` outside of strings and parentheses, which separates the declarations
                ;
            /xs',
            $trimmedDeclarationBlock,
        );
        $properties = [];
        foreach ($declarations as $declaration) {
            $matches = [];
            if ($preg->match(
                '/^(-?+[a-zA-Z_][a-zA-Z_0-9\\-]*+|--[a-zA-Z_0-9\\-]++)\\s*+:\\s*+(.++)$/s',
                \trim($declaration),
                $matches,
            ) === 0) {
                continue;
            }

            \assert(\count($matches) >= 3);
            $propertyName = $matches[1];
            \assert($propertyName !== '');
            $propertyValue = $matches[2];
            $properties[self::normalizePropertyName($propertyName)] = $propertyValue;
        }
        $this->cache[$trimmedDeclarationBlock] = $properties;

        return $properties;
    }
}
