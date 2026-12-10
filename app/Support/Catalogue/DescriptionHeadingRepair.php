<?php

declare(strict_types=1);

namespace App\Support\Catalogue;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Turns body text that a supplier or the old shop wrapped in headings back into
 * paragraphs. Descriptions pasted from PDFs often come as one <h2>/<h3> per
 * printed line ("…idealnie przylegające,</h2><h2>trwałe, skuteczne…"), with
 * "<br>- " lines for lists; the storefront styles every heading as large bold
 * text, so the whole description shouts.
 *
 * A heading is body text when its text is longer than 100 characters, sits in
 * a list item, starts with a dash or a lowercase letter, or is the first line
 * of a sentence that continues in the next heading of the same level. Short
 * headings such as "Wskazania:" stay, and a short heading wrapped over two
 * lines becomes one heading. Converted lines keep their text alignment; lines
 * of one sentence are joined, "- " lines become a list, and empty headings and
 * paragraphs are dropped. HTML without a body-text heading is returned
 * unchanged, byte for byte.
 */
final class DescriptionHeadingRepair
{
    private const MAX_HEADING_LENGTH = 100;

    private const CONVERTED = 'data-heading-repair';

    /** "- item", "-item", "– item", "• item"; not "-10%". */
    private const BULLET = '/^[-–•]\s*(?=\p{L})/u';

    /**
     * @return array{html: ?string, converted: int, merged: int, removed: int, lists: int}
     */
    public static function repair(?string $html): array
    {
        $result = ['html' => $html, 'converted' => 0, 'merged' => 0, 'removed' => 0, 'lists' => 0];

        if ($html === null || ! preg_match('/<h[1-6][\s>]/i', $html)) {
            return $result;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="heading-repair-root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET
        );
        $root = $loaded ? $document->getElementById('heading-repair-root') : null;

        if (! $root instanceof DOMElement) {
            return $result;
        }

        $headings = [];

        foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $tag) {
            foreach ($root->getElementsByTagName($tag) as $heading) {
                $headings[] = $heading;
            }
        }

        $wrapped = self::joinWrappedHeadings($headings);
        $headings = array_values(array_filter($headings, fn (DOMElement $heading): bool => $heading->parentNode !== null));
        $bodyText = array_values(array_filter($headings, fn (DOMElement $heading): bool => self::isBodyText($heading)));

        if ($bodyText === [] && $wrapped === 0) {
            return $result;
        }

        $result['merged'] += $wrapped;

        foreach ($bodyText as $heading) {
            self::convert($document, $heading);
            $result['converted']++;
        }

        // Empty headings are only spacing junk; drop them once the description is being repaired anyway.
        foreach ($headings as $heading) {
            if ($heading->parentNode !== null && self::isEmpty($heading)) {
                $heading->parentNode->removeChild($heading);
                $result['removed']++;
            }
        }

        $result['merged'] += self::mergeBrokenLines($root);
        $result['lists'] = self::splitLines($document, $root) + self::listBulletLines($document, $root);
        $result['removed'] += self::removeEmptyParagraphs($root);

        foreach (['p', 'li'] as $tag) {
            foreach (iterator_to_array($root->getElementsByTagName($tag)) as $element) {
                if ($element->hasAttribute(self::CONVERTED) || $element->parentNode?->nodeName === 'ul') {
                    self::trimEdgeBreaks($element, first: true);
                    self::trimEdgeBreaks($element, first: false);
                }
            }
        }

        $html = '';

        foreach (iterator_to_array($root->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                self::stripMarker($child);
            }

            $html .= $document->saveHTML($child);
        }

        $html = trim(preg_replace("/\n{3,}/", "\n\n", $html) ?? $html);
        $result['html'] = $html === '' ? null : $html;

        return $result;
    }

    private static function isBodyText(DOMElement $heading): bool
    {
        $text = self::text($heading);

        if ($text === '') {
            return false;
        }

        if (mb_strlen($text) > self::MAX_HEADING_LENGTH
            || self::insideListItem($heading)
            || self::isBullet($text)
            || self::startsLowercase($text)) {
            return true;
        }

        $next = self::nextElement($heading);

        // Lines of one pasted sentence share a heading level; "<h2>Name</h2><h3>nr ID: …</h3>" is a real heading.
        return $next !== null
            && $next->nodeName === $heading->nodeName
            && ! self::endsSentence($text)
            && self::startsLowercase(self::text($next));
    }

    /**
     * A short heading the editor wrapped over two lines of the same level
     * ("<h2>Podkolanówki z wełną i kaszmirem</h2><h2>idealne na jesień i zimę</h2>")
     * becomes one heading, as long as the joined text is still heading-sized.
     *
     * @param  list<DOMElement>  $headings
     */
    private static function joinWrappedHeadings(array $headings): int
    {
        $joined = 0;

        foreach ($headings as $heading) {
            if ($heading->parentNode === null || self::insideListItem($heading)) {
                continue;
            }

            while (($next = self::nextElement($heading)) !== null
                && $next->nodeName === $heading->nodeName
                && self::text($heading) !== ''
                && ! self::endsSentence(self::text($heading))
                && ! self::isBullet(self::text($next))
                && self::startsLowercase(self::text($next))
                && mb_strlen(self::text($heading).' '.self::text($next)) <= self::MAX_HEADING_LENGTH) {
                $heading->appendChild($heading->ownerDocument->createTextNode(' '));

                while ($next->firstChild !== null) {
                    $heading->appendChild($next->firstChild);
                }

                self::removeWithWhitespace($next);
                $joined++;
            }
        }

        return $joined;
    }

    private static function convert(DOMDocument $document, DOMElement $heading): void
    {
        $parent = $heading->parentNode;

        if ($parent === null) {
            return;
        }

        // A heading that is the whole list item: keep the item, lose the heading.
        if ($parent instanceof DOMElement && $parent->nodeName === 'li' && self::text($parent) === self::text($heading)) {
            while ($heading->firstChild !== null) {
                $parent->insertBefore($heading->firstChild, $heading);
            }

            $parent->removeChild($heading);
            $parent->setAttribute(self::CONVERTED, '1');

            return;
        }

        $paragraph = $document->createElement('p');
        $paragraph->setAttribute(self::CONVERTED, '1');

        // Keep centred or right-aligned text where it was; the rest of the heading's inline style is dropped.
        if (preg_match('/text-align\s*:\s*(center|right|justify)/i', $heading->getAttribute('style'), $align) === 1) {
            $paragraph->setAttribute('style', 'text-align: '.strtolower($align[1]).';');
        }

        while ($heading->firstChild !== null) {
            $paragraph->appendChild($heading->firstChild);
        }

        $parent->replaceChild($paragraph, $heading);
    }

    /**
     * Joins converted lines that continue one sentence: the next line starts in
     * lowercase, or the previous one ends with a comma or hyphen.
     */
    private static function mergeBrokenLines(DOMElement $root): int
    {
        $merged = 0;

        foreach (['p', 'li'] as $tag) {
            foreach (iterator_to_array($root->getElementsByTagName($tag)) as $element) {
                if ($element->parentNode === null || ! $element->hasAttribute(self::CONVERTED)) {
                    continue;
                }

                while (($next = self::nextElement($element)) !== null
                    && $next->nodeName === $tag
                    && $next->hasAttribute(self::CONVERTED)
                    && self::continues(self::text($element), self::text($next))) {
                    $element->appendChild($element->ownerDocument->createTextNode(' '));

                    while ($next->firstChild !== null) {
                        $element->appendChild($next->firstChild);
                    }

                    self::removeWithWhitespace($next);
                    $merged++;
                }
            }
        }

        return $merged;
    }

    /**
     * Splits converted paragraphs on blank lines (<br><br>) and turns runs of
     * "- " / "• " lines into a list. Only direct <br> children are split.
     */
    private static function splitLines(DOMDocument $document, DOMElement $root): int
    {
        $lists = 0;

        foreach (iterator_to_array($root->getElementsByTagName('p')) as $paragraph) {
            if (! $paragraph->hasAttribute(self::CONVERTED) || $paragraph->parentNode === null) {
                continue;
            }

            $lines = [[]];

            foreach (iterator_to_array($paragraph->childNodes) as $child) {
                if ($child instanceof DOMElement && $child->nodeName === 'br') {
                    $lines[] = [];

                    continue;
                }

                $lines[count($lines) - 1][] = $child;
            }

            $filled = array_filter($lines, fn (array $line): bool => self::nodesText($line) !== '');

            if (count($filled) < 2) {
                continue;
            }

            // Blocks: a paragraph per run of text lines (single breaks kept), a list per run of "- " lines.
            $blocks = [];
            $current = null;

            foreach ($lines as $line) {
                $text = self::nodesText($line);

                if ($text === '') {
                    $current = null;

                    continue;
                }

                $isItem = self::isBullet($text);
                $kind = $isItem ? 'ul' : 'p';

                if ($current === null || $blocks[$current]['kind'] !== $kind) {
                    $blocks[] = ['kind' => $kind, 'lines' => []];
                    $current = count($blocks) - 1;
                }

                $blocks[$current]['lines'][] = $line;
            }

            // A single "- " line is not a list; listBulletLines may still join it with its neighbours.
            foreach ($blocks as $index => $block) {
                if ($block['kind'] === 'ul' && count($block['lines']) < 2) {
                    $blocks[$index]['kind'] = 'p';
                }
            }

            if ($blocks === []) {
                continue;
            }

            foreach ($blocks as $block) {
                $element = $document->createElement($block['kind']);

                foreach ($block['lines'] as $index => $line) {
                    if ($block['kind'] === 'ul') {
                        $item = $document->createElement('li');
                        self::appendLine($item, $line);
                        self::stripLeadingBullet($item);
                        $element->appendChild($item);

                        continue;
                    }

                    if ($index > 0) {
                        $element->appendChild($document->createElement('br'));
                    }

                    self::appendLine($element, $line);
                }

                $lists += $block['kind'] === 'ul' ? 1 : 0;
                $paragraph->parentNode->insertBefore($element, $paragraph);
            }

            $paragraph->parentNode->removeChild($paragraph);
        }

        return $lists;
    }

    /** @param list<DOMNode> $nodes */
    private static function appendLine(DOMElement $target, array $nodes): void
    {
        $first = true;

        foreach ($nodes as $node) {
            if ($first && $node instanceof DOMText) {
                $value = ltrim($node->nodeValue ?? '');

                if ($value === '') {
                    continue;
                }

                $node->nodeValue = $value;
            }

            $first = false;
            $target->appendChild($node);
        }

        if ($target->lastChild instanceof DOMText) {
            $target->lastChild->nodeValue = rtrim($target->lastChild->nodeValue ?? '');
        }
    }

    /**
     * Turns runs of two or more paragraphs that each start with a bullet
     * ("-po operacjach…") into one list, when at least one of them was a heading.
     */
    private static function listBulletLines(DOMDocument $document, DOMElement $root): int
    {
        $lists = 0;

        foreach (iterator_to_array($root->getElementsByTagName('p')) as $paragraph) {
            if ($paragraph->parentNode === null || ! self::isBulletParagraph($paragraph)) {
                continue;
            }

            $previous = self::previousElement($paragraph);

            if ($previous !== null && self::isBulletParagraph($previous)) {
                continue;
            }

            $run = [$paragraph];

            for ($next = self::nextElement($paragraph); $next !== null && self::isBulletParagraph($next); $next = self::nextElement($next)) {
                $run[] = $next;
            }

            $fromHeadings = array_filter($run, fn (DOMElement $line): bool => $line->hasAttribute(self::CONVERTED));

            if (count($run) < 2 || $fromHeadings === []) {
                continue;
            }

            $list = $document->createElement('ul');
            $paragraph->parentNode->insertBefore($list, $paragraph);

            foreach ($run as $line) {
                $item = $document->createElement('li');

                while ($line->firstChild !== null) {
                    $item->appendChild($line->firstChild);
                }

                self::stripLeadingBullet($item);
                $list->appendChild($item);
                self::removeWithWhitespace($line);
            }

            $lists++;
        }

        return $lists;
    }

    private static function isBulletParagraph(DOMElement $element): bool
    {
        return $element->nodeName === 'p' && self::isBullet(self::text($element));
    }

    private static function isBullet(string $text): bool
    {
        return preg_match(self::BULLET, $text) === 1;
    }

    private static function stripLeadingBullet(DOMNode $node): bool
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMText) {
                $value = str_replace("\u{00A0}", ' ', $child->nodeValue ?? '');

                if (trim($value) === '') {
                    continue;
                }

                // The old shop sometimes puts the dash alone in its own <span>.
                if (preg_match('/^\s*[-–•]\s*$/u', $value) === 1) {
                    $child->nodeValue = '';

                    return self::stripLeadingBullet($node) || true;
                }

                $child->nodeValue = preg_replace(self::BULLET, '', ltrim($value)) ?? $value;

                return true;
            }

            if ($child instanceof DOMElement && self::text($child) !== '') {
                return self::stripLeadingBullet($child);
            }
        }

        return false;
    }

    /** Drops <br> and blank text at the start (or end) of an element, looking into its first (last) child. */
    private static function trimEdgeBreaks(DOMElement $element, bool $first): void
    {
        while (($edge = $first ? $element->firstChild : $element->lastChild) !== null) {
            if ($edge instanceof DOMElement && $edge->nodeName === 'br') {
                $element->removeChild($edge);

                continue;
            }

            if ($edge instanceof DOMText && trim(str_replace("\u{00A0}", ' ', $edge->nodeValue ?? '')) === '') {
                $element->removeChild($edge);

                continue;
            }

            if ($edge instanceof DOMElement && ! in_array($edge->nodeName, ['img', 'iframe', 'table'], true)) {
                self::trimEdgeBreaks($edge, $first);
            }

            return;
        }
    }

    private static function previousElement(DOMNode $node): ?DOMElement
    {
        for ($previous = $node->previousSibling; $previous !== null; $previous = $previous->previousSibling) {
            if ($previous instanceof DOMElement) {
                return $previous;
            }

            if (trim(str_replace("\u{00A0}", ' ', $previous->textContent)) !== '') {
                return null;
            }
        }

        return null;
    }

    private static function removeEmptyParagraphs(DOMElement $root): int
    {
        $removed = 0;

        foreach (iterator_to_array($root->getElementsByTagName('p')) as $paragraph) {
            if ($paragraph->parentNode !== null && self::isEmpty($paragraph)) {
                self::removeWithWhitespace($paragraph);
                $removed++;
            }
        }

        return $removed;
    }

    private static function isEmpty(DOMElement $element): bool
    {
        if (self::text($element) !== '') {
            return false;
        }

        foreach (['img', 'iframe', 'video', 'table', 'svg'] as $tag) {
            if ($element->getElementsByTagName($tag)->length > 0) {
                return false;
            }
        }

        return true;
    }

    private static function continues(string $previous, string $next): bool
    {
        if ($previous === '' || $next === '' || self::isBullet($next)) {
            return false;
        }

        return self::startsLowercase($next) || preg_match('/[,\-–(]$/u', $previous) === 1;
    }

    private static function endsSentence(string $text): bool
    {
        return preg_match('/[.:!?;)]$/u', $text) === 1;
    }

    private static function startsLowercase(string $text): bool
    {
        if (preg_match('/^[^\p{L}\p{N}]*(\p{L})/u', $text, $match) !== 1) {
            return false;
        }

        return mb_strtolower($match[1]) === $match[1] && mb_strtoupper($match[1]) !== $match[1];
    }

    private static function insideListItem(DOMElement $element): bool
    {
        for ($node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if ($node->nodeName === 'li') {
                return true;
            }
        }

        return false;
    }

    private static function nextElement(DOMNode $node): ?DOMElement
    {
        for ($next = $node->nextSibling; $next !== null; $next = $next->nextSibling) {
            if ($next instanceof DOMElement) {
                return $next;
            }

            if (trim(str_replace("\u{00A0}", ' ', $next->textContent)) !== '') {
                return null;
            }
        }

        return null;
    }

    private static function removeWithWhitespace(DOMElement $element): void
    {
        $previous = $element->previousSibling;

        if ($previous instanceof DOMText && trim($previous->nodeValue ?? '') === '') {
            $previous->parentNode?->removeChild($previous);
        }

        $element->parentNode?->removeChild($element);
    }

    private static function stripMarker(DOMElement $element): void
    {
        $element->removeAttribute(self::CONVERTED);

        foreach ($element->getElementsByTagName('*') as $child) {
            $child->removeAttribute(self::CONVERTED);
        }
    }

    private static function text(DOMNode $node): string
    {
        return self::normalise($node->textContent);
    }

    /** @param list<DOMNode> $nodes */
    private static function nodesText(array $nodes): string
    {
        return self::normalise(implode('', array_map(fn (DOMNode $node): string => $node->textContent, $nodes)));
    }

    private static function normalise(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)) ?? $text);
    }
}
