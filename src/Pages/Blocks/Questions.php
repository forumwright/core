<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

final class Questions extends Block
{
    public function type(): string
    {
        return 'questions';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_questions');
    }

    public function icon(): string
    {
        return 'help';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.questions';
    }

    public function layouts(): array
    {
        return ['side' => __('forumwright::pages.layout_heading_beside'), 'two' => __('forumwright::pages.layout_two_columns'), 'sign' => __('forumwright::pages.layout_sign')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::lines('line', __('forumwright::pages.field_line')),
            Field::items('items', __('forumwright::pages.field_questions'), __('forumwright::pages.field_question'), [Field::text('q', __('forumwright::pages.field_question'), 160), Field::rich('a', __('forumwright::pages.field_answer'))], 20, 1),
            Field::toggle('closed', __('forumwright::pages.field_all_closed')),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_faq'), 'line' => __('forumwright::pages.start_faq_line'), 'items' => [['q' => __('forumwright::pages.start_q_cost'), 'a' => '<p>'.e(__('forumwright::pages.start_a_cost')).'</p>'], ['q' => __('forumwright::pages.start_q_who'), 'a' => '<p>'.e(__('forumwright::pages.start_a_who')).'</p>'], ['q' => __('forumwright::pages.start_q_new'), 'a' => '<p>'.e(__('forumwright::pages.start_a_new')).'</p>']]];
    }

    public function facts(array $content): ?array
    {
        $items = array_filter($content['items'], fn (array $i): bool => $i['q'] !== '' && trim(strip_tags($i['a'])) !== '');

        return $items === [] ? null : ['@type' => 'FAQPage', 'mainEntity' => array_values(array_map(fn (array $i): array => ['@type' => 'Question', 'name' => $i['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $i['a']]], $items))];
    }
}
