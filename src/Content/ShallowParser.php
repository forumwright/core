<?php

namespace Forumwright\Content;

use Masterminds\HTML5\Elements;
use Masterminds\HTML5\Parser\DOMTreeBuilder;
use Masterminds\HTML5\Parser\Scanner;
use Masterminds\HTML5\Parser\Tokenizer;
use Symfony\Component\HtmlSanitizer\Parser\ParserInterface;

/**
 * Reads HTML for the cleaner on PHP 8.3, which has no HTML parser of its own (8.4 does, and is quick at this). The one we
 * use there takes many times longer the deeper tags sit inside each other: 40,000 characters of <b><i> took over a second.
 * So past a depth no real text reaches, a tag is left out and its words stay.
 */
final class ShallowParser implements ParserInterface
{
    private const DEEPEST = 100;

    public function parse(string $html, string $context = 'body'): \DOMNode
    {
        $tree = new class(true, ['deepest' => self::DEEPEST]) extends DOMTreeBuilder
        {
            /** @param array<string, string> $attributes */
            public function startTag($name, $attributes = [], $selfClosing = false)
            {
                // Tags like <style> and <textarea> hold only text, and have to be read as such: they always go through.
                if ((Elements::element($name) & (Elements::TEXT_RAW | Elements::TEXT_RCDATA)) === 0) {
                    for ($deep = 0, $up = $this->current; $up !== null; $up = $up->parentNode) {
                        if (++$deep > $this->options['deepest']) {
                            return 0; // no element, and what follows is read as usual
                        }
                    }
                }

                return parent::startTag($name, $attributes, $selfClosing);
            }
        };
        (new Tokenizer(new Scanner($html, 'UTF-8'), $tree, Tokenizer::CONFORMANT_HTML))->parse();

        return $tree->fragment();
    }
}
