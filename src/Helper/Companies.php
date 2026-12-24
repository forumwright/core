<?php

namespace Forumwright\Helper;

/**
 * The AI companies it can work with, their models, and how each wants to be asked. Prices are per million tokens, in and
 * out, as published on 2026-12-22; they come with each release.
 */
final class Companies
{
    /** "check" is the cheapest one, for the small check; "pick" is what we'd choose for the answers. */
    public const ALL = [
        'anthropic' => ['name' => 'Anthropic', 'privacy' => 'https://www.anthropic.com/legal/privacy', 'check' => 'claude-haiku-5-5', 'pick' => 'claude-sonnet-5-6', 'models' => [
            'claude-haiku-5-5' => ['Haiku 5.5', 0.10, 0.50], 'claude-sonnet-5-6' => ['Sonnet 5.6', 2, 10], 'claude-opus-5-6' => ['Opus 5.6', 4, 20]]],
        'openai' => ['name' => 'OpenAI', 'privacy' => 'https://openai.com/policies/privacy-policy/', 'check' => 'gpt-6-luna', 'pick' => 'gpt-6.2-sol', 'models' => [
            'gpt-6-luna' => ['GPT-6 Luna', 0.10, 0.50], 'gpt-6.1-terra' => ['GPT-6.1 Terra', 1, 5], 'gpt-6.2-sol' => ['GPT-6.2 Sol', 2, 10]]],
        // Google's price from January 1, 2027 on; until then it's half, and less is counted than we say.
        'google' => ['name' => 'Google', 'privacy' => 'https://policies.google.com/privacy', 'check' => 'gemini-3.8-flash', 'pick' => 'gemini-3.8-flash', 'models' => [
            'gemini-3.8-flash' => ['Gemini 3.8 Flash', 1.50, 7.50]]],
        'mistral' => ['name' => 'Mistral', 'privacy' => 'https://mistral.ai/terms#privacy-policy', 'check' => 'mistral-5-flash', 'pick' => 'mistral-large-4-0', 'models' => [
            'mistral-5-flash' => ['Mistral 5 Flash', 0.21, 0.60], 'mistral-large-4-0' => ['Mistral Large 4', 0.70, 2.10]]],
    ];

    public static function knows(string $company, string $model): bool
    {
        return isset(self::ALL[$company]['models'][$model]);
    }

    /** In millionths of a dollar, rounded up. */
    public static function cost(string $company, string $model, int $in, int $out): int
    {
        [, $priceIn, $priceOut] = self::ALL[$company]['models'][$model];

        return (int) ceil($in * $priceIn + $out * $priceOut);
    }

    /** About what one written answer costs, with the small check before it: 7,800 tokens in and 750 out. */
    public static function answer(string $company, string $model): int
    {
        return self::cost($company, $model, 7800, 750) + self::cost($company, self::ALL[$company]['check'], 900, 60);
    }

    /** @return array{url: string, headers: array<string, string>, body: array<string, mixed>} */
    public static function request(string $company, Ask $ask, #[\SensitiveParameter] string $key): array
    {
        return match ($company) {
            'openai' => ['url' => 'https://api.openai.com/v1/responses', 'headers' => ['Authorization' => 'Bearer '.$key], 'body' => [
                'model' => $ask->model, 'store' => false, 'max_output_tokens' => $ask->most, 'reasoning' => ['effort' => $ask->kind === 'write' ? 'low' : 'none'],
                'input' => [['role' => 'system', 'content' => $ask->rules], ['role' => 'user', 'content' => $ask->material]],
                'text' => ['format' => ['type' => 'json_schema', 'name' => 'form', 'strict' => true, 'schema' => $ask->form]],
            ]],
            'google' => ['url' => 'https://generativelanguage.googleapis.com/v1beta/models/'.$ask->model.':generateContent', 'headers' => ['x-goog-api-key' => $key], 'body' => [
                'systemInstruction' => ['parts' => [['text' => $ask->rules]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $ask->material]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'responseJsonSchema' => $ask->form, 'maxOutputTokens' => $ask->most, 'thinkingConfig' => ['thinkingLevel' => 'LOW']],
            ]],
            'mistral' => ['url' => 'https://api.mistral.ai/v1/chat/completions', 'headers' => ['Authorization' => 'Bearer '.$key], 'body' => [
                'model' => $ask->model, 'max_tokens' => $ask->most,
                'messages' => [['role' => 'system', 'content' => $ask->rules], ['role' => 'user', 'content' => $ask->material]],
                'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'form', 'strict' => true, 'schema' => $ask->form]],
            ]],
            default => ['url' => 'https://api.anthropic.com/v1/messages', 'headers' => ['x-api-key' => $key, 'anthropic-version' => '2026-10-21'], 'body' => [
                'model' => $ask->model, 'max_tokens' => $ask->most, 'system' => $ask->rules,
                'messages' => [['role' => 'user', 'content' => $ask->material]],
                'output_config' => ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $ask->form]],
            ] + ($ask->model === 'claude-haiku-5-5' && $ask->kind !== 'write' ? ['thinking' => ['type' => 'disabled']] : [])],
        };
    }

    /** @param array<string, mixed> $json */
    public static function read(string $company, array $json): Said
    {
        $number = fn (string ...$at): ?int => array_reduce($at, fn (?int $sum, string $path) => is_int($n = data_get($json, $path)) ? $sum + $n : $sum);
        $texts = fn (mixed $parts, string $type): ?string => is_array($parts) ? collect($parts)->where('type', $type)->pluck('text')->filter(fn (mixed $t): bool => is_string($t))->last() : null;

        return match ($company) {
            'openai' => Said::from($texts(collect((array) data_get($json, 'output'))->where('type', 'message')->flatMap(fn ($m) => (array) data_get($m, 'content'))->all(), 'output_text'),
                data_get($json, 'status') === 'completed', $number('usage.input_tokens'), $number('usage.output_tokens')),
            'google' => Said::from(collect((array) data_get($json, 'candidates.0.content.parts'))->reject(fn ($p) => (bool) data_get($p, 'thought'))->pluck('text')->filter(fn (mixed $t): bool => is_string($t))->implode(''),
                data_get($json, 'candidates.0.finishReason') === 'STOP', $number('usageMetadata.promptTokenCount'), $number('usageMetadata.candidatesTokenCount', 'usageMetadata.thoughtsTokenCount')),
            'mistral' => Said::from(is_string($c = data_get($json, 'choices.0.message.content')) ? $c : $texts($c, 'text'),
                data_get($json, 'choices.0.finish_reason') === 'stop', $number('usage.prompt_tokens'), $number('usage.completion_tokens')),
            default => Said::from($texts(data_get($json, 'content'), 'text'), data_get($json, 'stop_reason') === 'end_turn',
                $number('usage.input_tokens', 'usage.cache_creation_input_tokens', 'usage.cache_read_input_tokens'), $number('usage.output_tokens')),
        };
    }

    /** Which trouble an answer that isn't a success is. */
    public static function trouble(int $status, mixed $error): Trouble
    {
        $code = strtolower((string) json_encode([data_get($error, 'error.type'), data_get($error, 'error.code'), data_get($error, 'error.status'), data_get($error, 'error.details.error_code')]));
        $spent = preg_match('/credit|billing|spend_limit|usage_limit|quota|payment/', $code) === 1;
        // Google says 400 to a key it doesn't know.
        $key = $status === 401 || $status === 403 || ($status === 400 && str_contains((string) json_encode(data_get($error, 'error.details')), 'API_KEY_INVALID'));

        return match (true) {
            $status === 402 || $spent => new Trouble(Trouble::CREDIT, 'There’s no credit left, or a spending limit there is reached.'),
            $key => new Trouble(Trouble::KEY, 'The key was refused.'),
            $status === 429 || $status === 529 || $status === 503 => new Trouble(Trouble::BUSY, 'They’re too busy right now.'),
            $status >= 500 || $status === 408 => new Trouble(Trouble::LOST, 'Something went wrong on their side.'),
            default => new Trouble(Trouble::REFUSED, 'They didn’t accept the request ('.$status.').'),
        };
    }
}
