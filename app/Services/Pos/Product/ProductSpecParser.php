<?php

declare(strict_types=1);

namespace App\Services\Pos\Product;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\XPath;
use ValueError;

/**
 * Reads product specifications out of a product page's HTML.
 *
 * Every supported layout is tried, and rows found inside the page's
 * specification section win over rows found anywhere else on the page.
 *
 * @phpstan-type Spec array{group: string, sub: string, value: string}
 * @phpstan-type Candidate array{group: string, sub: string, value: string, inSection: bool}
 */
class ProductSpecParser
{
    private const string DEFAULT_GROUP = 'General';

    private const int MAX_LABEL_LENGTH = 120;

    private const int MIN_SECTION_ROWS = 2;

    private const string SPEC_WORD = '/(?<![a-z])spec(s|ifications?)?(?![a-z])/i';

    private const string LABEL_CLASS = '/^(.+?)[-_]*(label|title|name|key|term)$/i';

    private const string VALUE_SUFFIX = '[-_]*(value|val|data|desc|description|details?|info|text)';

    private const string SPEC_LIKE_STEM = '/spec|att|feature|prop|param|info|detail|tech/i';

    private const array SKIPPED_TAGS = ['script', 'style', 'svg', 'button', 'template', 'noscript', 'select'];

    private const array BLOCK_TAGS = ['br', 'p', 'li', 'ul', 'ol', 'div', 'tr', 'dd', 'dt', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    private XPath $xpath;

    /**
     * @return list<Spec>
     */
    public function parse(string $html, ?string $charset = null): array
    {
        if (trim($html) === '') {
            return [];
        }

        $this->xpath = new XPath($this->loadDocument($html, $charset));

        $named = [
            $this->fromTables(),
            $this->fromLabelledPairs(),
            $this->fromDefinitionLists(),
        ];

        $namedInSection = array_map(
            fn (array $rows): array => array_values(array_filter($rows, fn (array $row): bool => $row['inSection'])),
            $named
        );

        $best = $this->largest($namedInSection);

        if (count($best) < self::MIN_SECTION_ROWS) {
            $loose = $this->largest([$this->fromTwoColumnRows(), $this->fromColonText()]);
            $best = count($loose) >= self::MIN_SECTION_ROWS ? $loose : $this->largest($named);
        }

        return $this->mergeRepeated($best === [] ? $this->fromJsonLd() : $best);
    }

    private function loadDocument(string $html, ?string $charset): HTMLDocument
    {
        $options = LIBXML_NOERROR | \Dom\HTML_NO_DEFAULT_NS;

        try {
            return HTMLDocument::createFromString($html, $options, $charset);
        } catch (ValueError) {
            return HTMLDocument::createFromString($html, $options);
        }
    }

    /**
     * @return list<Candidate>
     */
    private function fromTables(): array
    {
        $specs = [];

        foreach ($this->elements('//table') as $table) {
            $group = $this->groupBeforeTable($table);
            $inSection = $this->specSection($table) instanceof Element;
            $previous = null;

            foreach ($this->elements('.//tr', $table) as $row) {
                if ($row->closest('table') !== $table) {
                    continue;
                }

                $cells = $this->elements('./th|./td', $row);

                // <th rowspan>Group</th><td>label</td><td>value</td>
                if (count($cells) === 3 && $cells[0]->hasAttribute('rowspan') && $this->tag($cells[1]) === 'td') {
                    $group = $this->label($cells[0]) ?: $group;
                    $previous = null;
                    array_shift($cells);
                }

                if (count($cells) === 1) {
                    $heading = $this->label($cells[0]);

                    if ($this->isLabel($heading)) {
                        $group = $heading;
                        $previous = null;
                    }

                    continue;
                }

                if (count($cells) !== 2 || $this->tag($cells[1]) === 'th') {
                    continue;
                }

                $label = $this->label($cells[0]);
                $value = $this->text($cells[1]);

                // A blank label continues the row above it
                if ($label === '' && $value !== '' && $previous !== null) {
                    $specs[$previous]['value'] .= ', '.$value;

                    continue;
                }

                if ($this->isLabel($label) && $value !== '') {
                    $specs[] = ['group' => $group, 'sub' => $label, 'value' => $value, 'inSection' => $inSection];
                    $previous = array_key_last($specs);
                }
            }
        }

        return $specs;
    }

    /**
     * Elements whose classes name them as a pair, e.g. "spec-label" with "spec-value".
     *
     * @return list<Candidate>
     */
    private function fromLabelledPairs(): array
    {
        $specs = [];

        foreach ($this->elements('//body//*[@class]') as $element) {
            foreach ($this->classes($element) as $class) {
                if (! preg_match(self::LABEL_CLASS, $class, $matches)) {
                    continue;
                }

                $section = $this->specSection($element);

                if (! $section instanceof Element && ! preg_match(self::SPEC_LIKE_STEM, $matches[1])) {
                    continue;
                }

                $valueElement = $this->pairedValue($element, $matches[1]);

                if ($valueElement instanceof Element) {
                    $this->addRow($specs, $element, $valueElement, $section);

                    break;
                }
            }
        }

        return $specs;
    }

    /**
     * @return list<Candidate>
     */
    private function fromDefinitionLists(): array
    {
        $specs = [];

        foreach ($this->elements('//dl//dt') as $term) {
            $value = $term->nextElementSibling;

            if ($value instanceof Element && $this->tag($value) === 'dd') {
                $this->addRow($specs, $term, $value, $this->specSection($term));
            }
        }

        return $specs;
    }

    /**
     * Unnamed two-column rows, read only inside the specification section.
     *
     * @return list<Candidate>
     */
    private function fromTwoColumnRows(): array
    {
        $specs = [];
        $rows = $this->elements('//body//*[self::div or self::li][count(*)=2][not(.//table or .//button or .//input or .//img)]');

        foreach ($rows as $row) {
            [$label, $value] = $this->elements('./*', $row);

            if (preg_match('/^h[1-6]$/', $this->tag($label)) || $this->elements('.//div|.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $label) !== []) {
                continue;
            }

            if ($this->elements('.//div|.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $value) !== []) {
                continue;
            }

            $section = $this->specSection($row);

            if ($section instanceof Element) {
                $this->addRow($specs, $label, $value, $section);
            }
        }

        return $specs;
    }

    /**
     * "Label: value" lines, read only inside the specification section.
     *
     * @return list<Candidate>
     */
    private function fromColonText(): array
    {
        $specs = [];

        foreach ($this->elements('//body//li[not(.//li)]|//body//p[not(ancestor::li)]') as $line) {
            if (! preg_match('/^([^:]{2,60}):\s*(\S.*)$/su', $this->text($line), $matches)) {
                continue;
            }

            $section = $this->specSection($line);

            if ($section instanceof Element) {
                $specs[] = [
                    'group' => $this->groupBefore($line, $section),
                    'sub' => trim($matches[1]),
                    'value' => trim($matches[2]),
                    'inSection' => true,
                ];
            }
        }

        return $specs;
    }

    /**
     * schema.org "additionalProperty" entries.
     *
     * @return list<Candidate>
     */
    private function fromJsonLd(): array
    {
        $specs = [];

        foreach ($this->elements('//script[@type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true);

            if (is_array($data)) {
                $this->collectJsonLdProperties($data, $specs);
            }
        }

        return $specs;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<Candidate>  $specs
     */
    private function collectJsonLdProperties(array $data, array &$specs): void
    {
        foreach ($data as $key => $item) {
            if (! is_array($item)) {
                continue;
            }

            if ($key !== 'additionalProperty') {
                $this->collectJsonLdProperties($item, $specs);

                continue;
            }

            foreach (array_is_list($item) ? $item : [$item] as $property) {
                $label = $property['name'] ?? null;
                $value = $property['value'] ?? null;

                if (is_string($label) && $this->isLabel(trim($label)) && (is_string($value) || is_numeric($value)) && trim((string) $value) !== '') {
                    $specs[] = [
                        'group' => self::DEFAULT_GROUP,
                        'sub' => trim($label),
                        'value' => trim((string) $value),
                        'inSection' => false,
                    ];
                }
            }
        }
    }

    /**
     * @param  list<Candidate>  $specs
     */
    private function addRow(array &$specs, Element $labelElement, Element $valueElement, ?Element $section): void
    {
        $label = $this->label($labelElement);
        $value = $this->text($valueElement);

        if (! $this->isLabel($label) || $value === '') {
            return;
        }

        $specs[] = [
            'group' => $this->groupBefore($labelElement, $section),
            'sub' => $label,
            'value' => $value,
            'inSection' => $section instanceof Element,
        ];
    }

    /**
     * Climbs from the label until exactly one matching value shares its row.
     */
    private function pairedValue(Element $label, string $stem): ?Element
    {
        $pattern = '/^'.preg_quote($stem, '/').self::VALUE_SUFFIX.'$/i';
        $row = $label->parentElement;

        for ($depth = 0; $depth < 3 && $row instanceof Element; $depth++, $row = $row->parentElement) {
            $values = array_values(array_filter(
                $this->elements('.//*[@class]', $row),
                fn (Element $element): bool => $element !== $label && preg_grep($pattern, $this->classes($element)) !== []
            ));

            if ($values !== []) {
                return count($values) === 1 ? $values[0] : null;
            }
        }

        return null;
    }

    /**
     * The outermost element marked, or titled, as the page's specification section.
     */
    private function specSection(Element $element): ?Element
    {
        $section = null;

        for ($node = $element; $node instanceof Element && $this->tag($node) !== 'body'; $node = $node->parentElement) {
            $names = preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $node->getAttribute('id').' '.$node->getAttribute('class'));

            if (preg_match(self::SPEC_WORD, (string) $names) || $this->isUnderSpecHeading($node)) {
                $section = $node;
            }
        }

        return $section;
    }

    private function isUnderSpecHeading(Element $element): bool
    {
        $nearest = PHP_INT_MAX;

        for ($sibling = $element->previousElementSibling; $sibling instanceof Element; $sibling = $sibling->previousElementSibling) {
            $level = $this->headingLevel($sibling);

            if ($level === null || $level >= $nearest) {
                continue;
            }

            if (preg_match(self::SPEC_WORD, $this->label($sibling))) {
                return true;
            }

            $nearest = $level;
        }

        return false;
    }

    /**
     * 1-6 for real headings, 7 for a paragraph that is entirely bold.
     */
    private function headingLevel(Element $element): ?int
    {
        if (preg_match('/^h([1-6])$/', $this->tag($element), $matches)) {
            return (int) $matches[1];
        }

        $bold = $this->tag($element) === 'p' ? ($this->elements('./strong|./b', $element)[0] ?? null) : null;

        return $bold instanceof Element && $this->label($bold) !== '' && $this->label($bold) === $this->label($element) ? 7 : null;
    }

    /**
     * The short title sitting directly above a table, or above one of its wrappers.
     */
    private function groupBeforeTable(Element $table): string
    {
        $caption = $this->elements('./caption', $table)[0] ?? null;

        if ($caption instanceof Element) {
            return $this->groupName($this->label($caption));
        }

        $node = $table;

        for ($depth = 0; $depth < 5 && $node instanceof Element && $this->tag($node) !== 'body'; $depth++, $node = $node->parentElement) {
            $previous = $node->previousElementSibling;

            if ($previous instanceof Element) {
                return $this->elements('descendant-or-self::table', $previous) === []
                    ? $this->groupName($this->label($previous))
                    : self::DEFAULT_GROUP;
            }
        }

        return self::DEFAULT_GROUP;
    }

    /**
     * The nearest heading above an element, within the specification section.
     */
    private function groupBefore(Element $element, ?Element $section): string
    {
        if (! $section instanceof Element) {
            return self::DEFAULT_GROUP;
        }

        $headings = $this->elements('preceding::*[self::h2 or self::h3 or self::h4 or self::h5 or self::h6][1]', $element);
        $heading = $headings[0] ?? null;

        return $heading instanceof Element && $section->contains($heading)
            ? $this->groupName($this->label($heading))
            : self::DEFAULT_GROUP;
    }

    /**
     * Titles such as "Specifications" or "<product name> Specification" name the section, not a group.
     */
    private function groupName(string $title): string
    {
        if ($title === '' || mb_strlen($title) > 60) {
            return self::DEFAULT_GROUP;
        }

        $namesSection = preg_match(self::SPEC_WORD, $title)
            && (str_word_count($title) > 3 || preg_match('/^((full|key|technical|product|detailed)\s+)?spec\w*$/i', $title));

        return $namesSection ? self::DEFAULT_GROUP : $title;
    }

    /**
     * @param  list<list<Candidate>>  $candidates
     * @return list<Candidate>
     */
    private function largest(array $candidates): array
    {
        return array_reduce(
            $candidates,
            fn (array $best, array $rows): array => count($rows) > count($best) ? $rows : $best,
            []
        );
    }

    /**
     * @param  list<Candidate>  $rows
     * @return list<Spec>
     */
    private function mergeRepeated(array $rows): array
    {
        $specs = [];

        foreach ($rows as $row) {
            $key = mb_strtolower($row['group'].'|'.$row['sub']);

            if (! isset($specs[$key])) {
                $specs[$key] = ['group' => $row['group'], 'sub' => $row['sub'], 'value' => $row['value']];
            } elseif (! str_contains($specs[$key]['value'], $row['value'])) {
                $specs[$key]['value'] .= ', '.$row['value'];
            }
        }

        return array_values($specs);
    }

    private function isLabel(string $label): bool
    {
        return $label !== '' && mb_strlen($label) <= self::MAX_LABEL_LENGTH;
    }

    private function label(Element $element): string
    {
        return rtrim(implode(' ', $this->lines($element)), ': ');
    }

    private function text(Element $element): string
    {
        $text = '';

        foreach ($this->lines($element) as $line) {
            $text .= ($text === '' ? '' : (preg_match('/[:,;.]$/', $text) ? ' ' : ', ')).$line;
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    private function lines(Element $element): array
    {
        $lines = array_map(
            fn (string $line): string => trim((string) preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', ' ', $line)),
            explode("\0", $this->rawText($element))
        );

        return array_values(array_filter($lines, fn (string $line): bool => $line !== ''));
    }

    /**
     * Text content with a NUL wherever the browser would start a new line.
     */
    private function rawText(Node $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if (! $child instanceof Element) {
                $text .= $child->nodeType === XML_TEXT_NODE ? $child->textContent : '';

                continue;
            }

            $tag = $this->tag($child);

            if (in_array($tag, self::SKIPPED_TAGS, true)) {
                continue;
            }

            $break = in_array($tag, self::BLOCK_TAGS, true) ? "\0" : '';
            $text .= $break.$this->rawText($child).$break;
        }

        return $text;
    }

    private function tag(Element $element): string
    {
        return strtolower($element->localName);
    }

    /**
     * @return list<string>
     */
    private function classes(Element $element): array
    {
        return preg_split('/\s+/', (string) $element->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @return list<Element>
     */
    private function elements(string $query, ?Element $context = null): array
    {
        return array_values(array_filter(
            iterator_to_array($this->xpath->query($query, $context)),
            fn (Node $node): bool => $node instanceof Element
        ));
    }
}
