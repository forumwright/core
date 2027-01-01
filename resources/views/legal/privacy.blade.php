@extends('forumwright::layouts.app', ['title' => __('forumwright::legal.privacy_title')])

@php
    $site = (string) app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name'));
    $sessionHours = max(1, (int) round(min((int) config('session.lifetime', 120), \Forumwright\Console\PruneSessions::MAX_DAYS * 1440) / 60));
    $elsewhere = array_map(\Forumwright\Networks\Networks::name(...), app(\Forumwright\Networks\Networks::class)->asking());
    $fediverse = app(\Forumwright\Federation\Fed::class)->enabled();
    $outside = $fediverse || $elsewhere !== [];
@endphp

@section('content')
    <article class="mx-auto max-w-3xl fw-card p-6 sm:p-10 text-fw-text leading-relaxed [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-bold [&_p]:mt-3 [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:ps-6 [&_li]:mt-1 [&_a]:underline">
        <h1 class="text-3xl font-extrabold">{{ __('forumwright::legal.privacy_title') }}</h1>
        <p class="text-fw-muted">{{ __('forumwright::legal.privacy_intro', ['site' => $site]) }}</p>

        <h2>What we keep, and why</h2>
        <ul>
            <li><strong>Your account:</strong> your email, @handle, name, password (stored only as a one-way hash), and what you add to your profile (picture, bio, pronouns, location, website, cover color). Your email is never shown to other members.</li>
            @if (app(\Forumwright\Joining\Questions::class)->asked() !== [] || app(\Forumwright\Joining\Answers::class)->any())<li><strong>What you answered when you joined:</strong> this community asks new members something, or did. Only the people who say yes to new members read your answers, never other members. We delete them a year after you were let in, {{ \Forumwright\Joining\Answers::DAYS_TURNED_AWAY }} days after you were turned away, a year after you answered if nobody decided, and at once when you erase your account. You can read them under Settings → Your data.</li>@endif
            <li><strong>What you post and send:</strong> your profile, who you follow, and your private messages and pictures. Private messages are seen only by the people in the conversation. If someone reports a message, moderators see that message and the three before it, nothing more.</li>
            <li><strong>Sign-in sessions:</strong> while you're signed in, we keep your browser's description and your IP address, to keep you signed in and to spot several accounts run by one person. We delete them {{ $sessionHours }} {{ \Illuminate\Support\Str::plural('hour', $sessionHours) }} after you were last active, by a daily cleanup, and never keep them longer than {{ \Forumwright\Console\PruneSessions::MAX_DAYS }} days. Moderators see only how many other members shared an IP, never who.</li>
            <li><strong>Browsers you signed in with:</strong> a cookie in your browser remembers for {{ \Forumwright\Access\PasswordGuesses::DAYS }} days that you signed in there, so someone guessing your password can't lock you out of it. We keep nothing about it on our side, so it isn't in your download.</li>
            @if (($shared = app(\Forumwright\Here\Addresses::class)->shared()) !== null)<li><strong>That somebody is signed in:</strong> while you're signed in, a small cookie called fw_here says so on every address that ends in {{ $shared }}, and nothing about who you are. With it, our pages there can ask this community for your own menu and notifications.</li>@endif
            <li><strong>Your time zone:</strong> your browser tells us once, so times and emails fit your day. Only you can see it, and you can change it under Settings → Notifications.</li>
            <li><strong>Moderation records:</strong> reports you send or that are about you, moderator notes, and a log of staff actions (who did what, and why), so moderation stays fair and accountable.</li>
            @if ($outside)<li><strong>People who write or follow from another network:</strong> the name and the address or number they have there, with what they wrote here. When they delete it there, it's removed here too. Once nothing of theirs is left we forget who they were, unless they follow someone here, or someone here follows, blocked or muted them. Someone a moderator already said yes to is remembered up to {{ \Forumwright\Networks\Outsiders::KNOWN }} days after their last message that was shown, so their next one doesn't have to wait again. If a moderator removes everything they wrote, or they ask to be erased, that ends right away. Someone a moderator blocked stays blocked.</li>@endif
            <li><strong>Email:</strong> we email you to confirm your address, reset your password, and (if you leave it on) about new messages, at most once per conversation until you've read it. Every message email has a one-click unsubscribe.</li>
        </ul>

        @include('forumwright::helper.privacy')

        <h2>What you control</h2>
        <ul>
            <li>Who can message you (anyone, people you follow, or nobody), whether others see when you're online, typing or have read their messages, and whether you get message emails: all in your settings.</li>
            <li>Blocking someone stops them messaging you and ends follows both ways.</li>
            @if ($elsewhere !== [])<li>This community is connected to {{ \Illuminate\Support\Arr::join($elsewhere, ', ', ' and ') }}. Nothing of yours goes there unless you said yes, and changing that to no in your settings takes back what's there.</li>@endif
            @if ($fediverse)<li>Your public posts and replies also go to the fediverse, such as Mastodon: to servers where people follow you, a group you post in or this community, and to people there you answer. This is on from the start, without asking you first. You can turn it off at any time under Settings → Profile → Your posts elsewhere. That also takes back what's already there, where those servers let us.</li>@endif
            <li>You can download the data this site has about you, and erase your account, under Settings → Your data. You don't have to ask anyone.</li>
        </ul>

        <h2>When you erase your account</h2>
        <ul>
            <li><strong>Gone for good:</strong> your name, @handle, email, password, profile, professional profile and their pictures; who you follow and who follows you, your connections, blocks, mutes and settings; your group memberships, course progress, notifications and sign-in sessions; notes moderators made about you; and any download of your data. This happens right away; pictures and other files can take a little longer. A paid membership is canceled.</li>
            <li><strong>Your posts and replies, as you choose:</strong> either they stay, shown as from "Deleted member", or their words, titles, pictures and polls are deleted and threads only show that something was there.</li>
            <li><strong>What stays, without your name:</strong> private messages, for the people you sent them to (once everyone in a conversation is gone, it's removed); votes, reactions and poll answers, so the counts stay right; what other people wrote, even if they quoted or @mentioned you; what moderators decided, without their notes about you; groups and courses you started; {{ app(\Forumwright\Settings\Settings::class)->get('kb.any', false) ? 'knowledge base articles you wrote; ' : '' }}and, if you paid for something, the record of the sale. A scrambled fingerprint of your @handle stays too, so nobody else can take it; it can't be turned back into the name.</li>
            <li><strong>Copies elsewhere:</strong> if your posts were shared with other social networks, we ask each to delete its copy. Most do, but we can't make them. The site's own backups keep a copy until newer ones replace them.</li>
            <li>If staff delete your account, the same happens, and your posts stay as from "Deleted member".@if ($outside) For someone from another network, we keep only their address or number there, so their next message can't bring them back.@endif</li>
        </ul>

        <x-forumwright::slot name="legal.privacy.after" />

        <h2>What we don't do</h2>
        <ul>
            <li>No advertising trackers, no selling or renting your data, and no third-party analytics in this software.</li>
            <li>We don't read private messages, apart from a reported message as described above.</li>
        </ul>

        <h2>Questions</h2>
        @php($operator = config('forumwright.operator'))
        @if (filled($operator['name'] ?? null) && filled($operator['postal'] ?? null))
            <p>{{ __('forumwright::legal.privacy_operator', ['host' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: $site, 'name' => $operator['name'], 'postal' => $operator['postal']]) }}
            @if (filled($operator['contact'] ?? null)) {{ __('forumwright::legal.privacy_operator_contact') }} <a href="mailto:{{ $operator['contact'] }}">{{ $operator['contact'] }}</a>.@endif</p>
        @else
            <p>{{ __('forumwright::legal.privacy_contact', ['site' => $site]) }}</p>
        @endif
    </article>
@endsection
