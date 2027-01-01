{{-- What the AI helper sends out, on the privacy page. It follows the owner's switches; HelperPrivacyTest holds it against a real request. --}}
@php
    $setup = app(\Forumwright\Helper\Setup::class);
    $places = $setup->on() ? app(\Forumwright\Forum\TagAccess::class)->visible(null)->whereIn('id', $setup->places())->pluck('name')->all() : [];
@endphp
@if ($places !== [])
    @php($company = \Forumwright\Helper\Companies::ALL[$setup->company()])
    <h2 id="ai">What goes to an AI company</h2>
    <p><strong>{{ $company['name'] }}</strong> writes the answers of {{ $setup->name() }}, our AI helper. In <strong>{{ \Illuminate\Support\Arr::join($places, ', ', ' and ') }}</strong> we send each new post with the discussion it’s in, so {{ $setup->name() }} knows whether to answer and can follow up. We also send public guides{{ $setup->get('discussions') === true ? ' and public discussions' : '' }} that may hold the answer.@if ($setup->get('outside') === true) That includes what people write here from other networks.@endif</p>
    <p>We replace member names, for example with “Member 1”, and take out email addresses. The rest of a post is sent as it was written, so a name typed in the text can still be in it. Pictures are never sent, and neither are private messages. You can keep your posts out of this under Settings → Profile. Then we don’t send them, nor quotes of them in discussions. If somebody repeats your words in a sentence of their own, or our team writes them into a guide, we can’t tell. <a href="{{ $company['privacy'] }}" rel="noopener" target="_blank">{{ $company['name'] }}’s privacy policy</a></p>
@endif
