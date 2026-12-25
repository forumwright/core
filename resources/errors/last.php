<?php

/**
 * The very last page: when our own error page couldn't be made either. Symfony includes it and hands over $statusCode and
 * $statusText. It uses nothing at all: no class, no function of ours, no file.
 *
 * @var int $statusCode
 * @var string $statusText
 */
$busy = $statusCode === 503;
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= $busy ? 'Back in a moment' : ($statusCode >= 500 ? 'Something broke' : 'That didn’t work') ?></title>
<style>:root{color-scheme:light dark}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;box-sizing:border-box;font:17px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif;background:#f6f7f9;color:#1c2330}main{max-width:30rem}h1{margin:0 0 8px;font-size:30px;line-height:1.15;letter-spacing:-.02em}p{margin:0;color:#5a6474}a{display:inline-flex;align-items:center;min-height:48px;margin-top:22px;padding:0 22px;border-radius:99px;background:#3f5580;color:#fff;font-weight:600;text-decoration:none}@media(prefers-color-scheme:dark){body{background:#0f141c;color:#e6eaf1}p{color:#a3adbd}a{background:#a9bcdf;color:#0d1526}}</style>
</head>
<body><main>
<h1><?= $busy ? 'Back in a moment' : ($statusCode >= 500 ? 'Something broke, and it wasn’t you' : 'That didn’t work') ?></h1>
<p><?= $statusCode >= 500 ? 'Please try again in a few minutes. Is this your site? The reason is in storage/logs.' : 'Go back and try it once more.' ?> (<?= (int) $statusCode ?>)</p>
<a href="">Try again</a>
</main></body>
</html>
