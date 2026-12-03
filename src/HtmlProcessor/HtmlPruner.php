<?php

declare(strict_types=1);

namespace Pelago\Emogrifier\HtmlProcessor;

use Pelago\Emogrifier\CssInliner;
use Pelago\Emogrifier\Utilities\ArrayIntersector;
use Pelago\Emogrifier\Utilities\Preg;

/**
 * This class can remove things from HTML.
 */
final class HtmlPruner extends AbstractHtmlProcessor
{
    /**
     * We need to look for display:none, but we need to do a case-insensitive search. Since DOMDocument only
     * supports XPath 1.0, lower-case() isn't available to us. We've thus far only set attributes to lowercase,
     * not attribute values. Consequently, we need to translate() the letters that would be in 'NONE' ("NOE")
     * to lowercase.
     */
    private const DISPLAY_NONE_MATCHER
        = '//*[@style and contains(translate(translate(@style," ",""),"NOE","noe"),"display:none")'
        . ' and not(@class and contains(concat(" ", normalize-space(@class), " "), " -emogrifier-keep "))]';

    /**
     * Removes elements that have a "display: none;" style.
     *
     * @return $this
     */
    public function removeElementsWithDisplayNone(): self
    {
        $elementsWithStyleDisplayNone = $this->xPath->query(self::DISPLAY_NONE_MATCHER);
        \assert($elementsWithStyleDisplayNone instanceof \DOMNodeList);
        if ($elementsWithStyleDisplayNone->length === 0) {
            return $this;
        }

        foreach ($elementsWithStyleDisplayNone as $element) {
            \assert($element instanceof \DOMElement);
            $parentNode = $element->parentNode;
            if ($parentNode instanceof \DOMElement) {
                $parentNode->removeChild($element);
            }
        }

        return $this;
    }

    /**
     * Removes classes that are no longer required (e.g. because there are no longer any CSS rules that reference them)
     * from `class` attributes.
     *
     * Note that this does not inspect the CSS, but expects to be provided with a list of classes that are still in use.
     *
     * This method also has the (presumably beneficial) side-effect of minifying (removing superfluous whitespace from)
     * `class` attributes.
     *
     * @param array<array-key, string> $classesToKeep names of classes that should not be removed
     *
     * @return $this
     */
    public function removeRedundantClasses(array $classesToKeep = []): self
    {
        /** @var \DOMNodeList<\DOMElement> $elementsWithClassAttribute */
        $elementsWithClassAttribute = $this->xPath->query('//*[@class]');

        if ($classesToKeep !== []) {
            $this->removeClassesFromElements($elementsWithClassAttribute, $classesToKeep);
        } else {
            // Avoid unnecessary processing if there are no classes to keep.
            $this->removeClassAttributeFromElements($elementsWithClassAttribute);
        }

        return $this;
    }

    /**
     * Removes classes from the `class` attribute of each element in `$elements`, except any in `$classesToKeep`,
     * removing the `class` attribute itself if the resultant list is empty.
     *
     * @param \DOMNodeList<\DOMElement> $elements
     * @param array<array-key, string> $classesToKeep
     */
    private function removeClassesFromElements(\DOMNodeList $elements, array $classesToKeep): void
    {
        $classesToKeepIntersector = new ArrayIntersector($classesToKeep);

        $preg = new Preg();
        foreach ($elements as $element) {
            /** @var list<string> $elementClasses */
            $elementClasses = $preg->split('/\\s++/', \trim($element->getAttribute('class')));
            $elementClassesToKeep = $classesToKeepIntersector->intersectWith($elementClasses);
            if ($elementClassesToKeep !== []) {
                $element->setAttribute('class', \implode(' ', $elementClassesToKeep));
            } else {
                $element->removeAttribute('class');
            }
        }
    }

    /**
     * @param \DOMNodeList<\DOMElement> $elements
     */
    private function removeClassAttributeFromElements(\DOMNodeList $elements): void
    {
        foreach ($elements as $element) {
            $element->removeAttribute('class');
        }
    }

    /**
     * After CSS has been inlined, there will likely be some classes in `class` attributes that are no longer referenced
     * by any remaining (uninlinable) CSS.  This method removes such classes.
     *
     * Note that it does not inspect the remaining CSS, but uses information readily available from the `CssInliner`
     * instance about the CSS rules that could not be inlined.
     *
     * @param CssInliner $cssInliner object instance that performed the CSS inlining
     *
     * @return $this
     *
     * @throws \BadMethodCallException if `inlineCss` has not first been called on `$cssInliner`
     */
    public function removeRedundantClassesAfterCssInlined(CssInliner $cssInliner): self
    {
        $classesToKeepAsKeys = [];

        $preg = new Preg();
        foreach ($cssInliner->getMatchingUninlinableSelectors() as $selector) {
            $matches = null;
            $preg->matchAll(
                '/
                    # the `.` of a class selector
                    \\.
                    # the class name (still escaped), captured;
                    # `[!-\\/:-@\\[-`{-~]` are the ranges of ASCII punctuation
                    (
                        # an optional leading `-`
                        -?+
                        # first character: a letter, `_`, or escaped ASCII punctuation, such as `\\[`
                        (?:[_a-zA-Z]|\\\\[!-\\/:-@\\[-`{-~])
                        # other characters: letters, digits, `_`, `-`, or escaped ASCII punctuation, such as `\\:`
                        (?:[\\w\\-]|\\\\[!-\\/:-@\\[-`{-~])*+
                    )
                /x',
                $selector,
                $matches,
            );
            \assert(isset($matches[1]));
            // Remove the backslashes, so that `sm\:w-full` matches the `sm:w-full` in the `class` attribute
            foreach ($matches[1] as $escapedClassName) {
                $classesToKeepAsKeys[$preg->replace('/\\\\(.)/', '$1', $escapedClassName)] = true;
            }
        }

        $this->removeRedundantClasses(\array_keys($classesToKeepAsKeys));

        return $this;
    }
}
