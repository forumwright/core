{{-- The bot trap (see BotTrap): a field people never see, and when the form was shown. --}}
<div aria-hidden="true" style="position:absolute;inset-inline-start:-10000px;inline-size:1px;block-size:1px;overflow:hidden"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off" value=""></label></div>
<input type="hidden" name="fw_t" value="{{ \Forumwright\Moderation\BotTrap::stamp() }}">
