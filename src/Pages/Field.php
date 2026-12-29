<?php

namespace Forumwright\Pages;

use Forumwright\Content\RichText;
use Illuminate\Support\Carbon;

/**
 * One thing you can change about a block. Said once, it makes the settings panel, the checks and the cleaning: whatever
 * a browser sends, only a value this field could have made is kept.
 */
final class Field
{
    /** @param array<string, mixed> $more what the kind needs: max, options, fields … */
    private function __construct(public readonly string $kind, public readonly string $name, public readonly string $label, public readonly array $more = []) {}

    /** One line of words. */
    public static function text(string $name, string $label, int $max = 120): self
    {
        return new self('text', $name, $label, ['max' => $max]);
    }

    /** A few lines of plain words. */
    public static function lines(string $name, string $label, int $max = 400): self
    {
        return new self('lines', $name, $label, ['max' => $max]);
    }

    /** Formatted text, in the same editor as posts and cleaned the same way. */
    public static function rich(string $name, string $label): self
    {
        return new self('rich', $name, $label);
    }

    /** Someone's own HTML: SafeHtml decides what stays. */
    public static function html(string $name, string $label): self
    {
        return new self('html', $name, $label);
    }

    /** A button: its words and where it leads. */
    public static function button(string $name, string $label): self
    {
        return new self('button', $name, $label);
    }

    public static function picture(string $name, string $label): self
    {
        return new self('picture', $name, $label);
    }

    public static function icon(string $name, string $label): self
    {
        return new self('icon', $name, $label);
    }

    /** @param array<string, string> $options value => words */
    public static function choice(string $name, string $label, array $options): self
    {
        return new self('choice', $name, $label, ['options' => $options]);
    }

    /** @param array<string, string> $options value => words */
    public static function several(string $name, string $label, array $options): self
    {
        return new self('several', $name, $label, ['options' => $options]);
    }

    public static function toggle(string $name, string $label): self
    {
        return new self('toggle', $name, $label);
    }

    public static function slider(string $name, string $label, int $min, int $max): self
    {
        return new self('slider', $name, $label, ['min' => $min, 'max' => $max]);
    }

    /** A color, or none. */
    public static function color(string $name, string $label): self
    {
        return new self('color', $name, $label);
    }

    /** A moment, kept as UTC; the editor shows it in the builder's own time zone. */
    public static function moment(string $name, string $label): self
    {
        return new self('moment', $name, $label);
    }

    /** One of the site's own things, by number: 'tag', 'group', 'course' or 'member'. */
    public static function one(string $name, string $label, string $of): self
    {
        return new self('one', $name, $label, ['of' => $of]);
    }

    /** A few of the site's own things, in order. */
    public static function many(string $name, string $label, string $of, int $max = 8): self
    {
        return new self('many', $name, $label, ['of' => $of, 'max' => $max]);
    }

    /**
     * A list of the same few fields: cards, questions, pictures.
     *
     * @param  list<self>  $fields
     */
    public static function items(string $name, string $label, string $one, array $fields, int $max = 12, int $min = 1): self
    {
        return new self('items', $name, $label, ['one' => $one, 'fields' => $fields, 'max' => $max, 'min' => $min]);
    }

    /** A whole block inside this one: one of the free ones that don't open or close a page. */
    public static function block(string $name, string $label): self
    {
        return new self('block', $name, $label);
    }

    /** @return array<string, Block> the kinds that fit inside another block */
    public static function inside(): array
    {
        return array_filter(app(BlockRegistry::class)->all(), fn (Block $b): bool => $b->feature() === null && $b->permission() === null && ! $b->opens() && $b->type() !== 'join');
    }

    /** A measure: nothing means "as it is", which the editor shows in grey ($now). */
    public static function number(string $name, string $label, float $min, float $max, float $step = 1, string $unit = '', string $now = ''): self
    {
        return new self('number', $name, $label, ['min' => $min, 'max' => $max, 'step' => $step, 'unit' => $unit, 'now' => $now]);
    }

    /** Shown only while another field has one of these values. */
    public function when(string $field, string ...$values): self
    {
        return new self($this->kind, $this->name, $this->label, ['when' => [$field, array_values($values)]] + $this->more);
    }

    /** Shown only while another field has any value. */
    public function whenSet(string $field): self
    {
        return new self($this->kind, $this->name, $this->label, ['when' => [$field, []]] + $this->more);
    }

    public function clean(mixed $v): mixed
    {
        return match ($this->kind) {
            'text' => self::words($v, (int) $this->more['max'], false),
            'lines' => self::words($v, (int) $this->more['max'], true),
            'rich' => RichText::clean(is_string($v) ? mb_substr($v, 0, 40000) : ''),
            'html' => SafeHtml::clean(is_string($v) ? mb_substr($v, 0, 40000) : ''),
            'button' => is_array($v) ? ['label' => self::words($v['label'] ?? '', 60, false), 'to' => Link::clean($v['to'] ?? '')] : ['label' => '', 'to' => ''],
            'picture' => Pictures::clean($v),
            'icon' => is_string($v) && in_array($v, ['none', ...Icons::FOR_CARDS], true) ? $v : Icons::FOR_CARDS[0],
            'choice' => is_scalar($v) && isset($this->more['options'][(string) $v]) ? (string) $v : (string) array_key_first($this->more['options']),
            'several' => array_values(array_intersect(array_map('strval', array_keys($this->more['options'])), array_filter((array) $v, 'is_string'))),
            'toggle' => (bool) $v,
            'slider' => max((int) $this->more['min'], min((int) $this->more['max'], is_numeric($v) ? (int) $v : (int) $this->more['min'])),
            'number' => is_numeric($v) && is_finite((float) $v) ? self::measure((float) $v) : null,
            'color' => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : null,
            'moment' => self::time($v),
            'one' => is_numeric($v) && (int) $v > 0 ? (int) $v : null,
            'many' => array_slice(array_values(array_unique(array_filter(array_map(fn ($i) => is_numeric($i) ? (int) $i : 0, (array) $v), fn (int $i) => $i > 0))), 0, (int) $this->more['max']),
            'block' => self::nested($v),
            'items' => array_map(fn (array $row): array => self::cleanAll($this->more['fields'], $row), array_slice(array_values(array_filter((array) $v, 'is_array')), 0, (int) $this->more['max'])),
            default => null,
        };
    }

    /**
     * @param  list<self>  $fields
     * @param  array<mixed>  $values
     * @return array<string, mixed> every field, and nothing else
     */
    public static function cleanAll(array $fields, array $values): array
    {
        $out = [];
        foreach ($fields as $f) {
            $out[$f->name] = $f->clean($values[$f->name] ?? null);
        }

        return $out;
    }

    /** @return array<string, mixed> for the editor's settings panel */
    public function toArray(): array
    {
        $more = $this->more;
        if (isset($more['fields'])) {
            $more['fields'] = array_map(fn (self $f): array => $f->toArray(), $more['fields']);
        }
        if (isset($more['options'])) {
            $more['options'] = array_map(fn ($k, $words): array => [(string) $k, $words], array_keys($more['options']), $more['options']);
        }

        if ($this->kind === 'block') {
            $more['kinds'] = array_keys(self::inside());
        }

        return ['kind' => $this->kind, 'name' => $this->name, 'label' => $this->label] + $more;
    }

    /** @return array{type: string, layout: string, c: array<string, mixed>} */
    private static function nested(mixed $v): array
    {
        $kinds = self::inside();
        $type = is_array($v) && is_string($v['type'] ?? null) && isset($kinds[$v['type']]) ? $v['type'] : 'text';
        $block = $kinds[$type];
        $layout = is_array($v) && is_string($v['layout'] ?? null) && isset($block->layouts()[$v['layout']]) ? $v['layout'] : (string) (array_key_first($block->layouts()) ?? '');

        return ['type' => $type, 'layout' => $layout, 'c' => self::cleanAll($block->fields(), is_array($v) && is_array($v['c'] ?? null) ? $v['c'] : $block->starter())];
    }

    private static function words(mixed $v, int $max, bool $lines): string
    {
        $v = is_scalar($v) ? (string) $v : '';
        $v = (string) preg_replace($lines ? '/[\x00-\x09\x0b-\x1f\x7f]/u' : '/[\x00-\x1f\x7f]+/u', $lines ? '' : ' ', str_replace("\r\n", "\n", $v));

        return mb_substr(trim($v), 0, $max);
    }

    private function measure(float $v): int|float
    {
        $v = round(max($this->more['min'], min($this->more['max'], round($v / $this->more['step']) * $this->more['step'])), 3);

        return floor($v) === $v ? (int) $v : $v;
    }

    private static function time(mixed $v): ?string
    {
        if (! is_string($v) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d/', $v)) {
            return null;
        }
        try {
            return Carbon::parse($v)->utc()->format('Y-m-d\TH:i:00\Z');
        } catch (\Throwable) {
            return null;
        }
    }
}
