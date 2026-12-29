<?php

namespace Forumwright\Pages;

/** Every kind of block the site has: core's, Pro's and extensions'. */
final class BlockRegistry
{
    /** @var array<string, Block> */
    private array $blocks = [];

    /** @var array<string, true> the ones extensions added */
    private array $added = [];

    /** @var array<string, \Closure(): array{name: string, line: string, picture: string, title: string, slug: string|null, look: array<string, mixed>|null, blocks: list<array<int|string, mixed>>}> */
    private array $finished = [];

    public function __construct()
    {
        foreach ([
            Blocks\Welcome::class, Blocks\Text::class, Blocks\PictureText::class, Blocks\Features::class, Blocks\Join::class, Blocks\Questions::class, Blocks\Pictures::class, Blocks\Jump::class,
            Blocks\Numbers::class, Blocks\Discussions::class, Blocks\Groups::class, Blocks\People::class, Blocks\Waiting::class,
        ] as $class) {
            $this->add(new $class);
        }
    }

    /** @param string|null $extension the id of the extension it comes from; null: core or Pro */
    public function add(Block $block, ?string $extension = null): void
    {
        $type = $block->type();
        if (! preg_match('/^[a-z][a-z0-9_-]{1,79}$/', $type)) {
            throw new \InvalidArgumentException('A block type is up to 80 lowercase letters, numbers, - and _: '.$type);
        }
        if ($extension !== null && ! str_starts_with($type, $extension.'-')) {
            throw new \InvalidArgumentException("The block type \"{$type}\" has to start with its extension's id: \"{$extension}-{$type}\".");
        }
        if (isset($this->blocks[$type])) {
            throw new \LogicException("There already is a block of the type \"{$type}\" (".$this->blocks[$type]::class.'); '.$block::class.' is left out.');
        }
        $this->blocks[$type] = $block;
        if ($extension !== null) {
            $this->added[$type] = true;
        }
    }

    /** Where the picker lists it. The Pro shelf is Pro's own: an extension's block goes with the others. */
    public function shelf(Block $block): string
    {
        $shelf = $block->shelf();

        return in_array($shelf, isset($this->added[$block->type()]) ? [Block::WORDS, Block::LIVE] : [Block::WORDS, Block::LIVE, Block::PRO], true) ? $shelf : Block::WORDS;
    }

    /**
     * A finished page to start from (Admin → Pages → New page). Made only when someone looks at them.
     *
     * @param  \Closure(): array{name: string, line: string, picture: string, title: string, slug: string|null, look: array<string, mixed>|null, blocks: list<array<int|string, mixed>>}  $page  blocks as Starters::blocks() takes them
     */
    public function finished(string $key, \Closure $page): void
    {
        $this->finished[$key] = $page;
    }

    /** @return array<string, array{name: string, line: string, picture: string, title: string, slug: string|null, look: array<string, mixed>|null, blocks: list<array<int|string, mixed>>}> */
    public function finishedPages(): array
    {
        return array_map(fn (\Closure $page): array => $page(), $this->finished);
    }

    public function get(string $type): ?Block
    {
        return $this->blocks[$type] ?? null;
    }

    /** @return array<string, Block> */
    public function all(): array
    {
        return $this->blocks;
    }
}
