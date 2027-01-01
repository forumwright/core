# Changelog

What changed for people who run or use a Forumwright community. Newest first.

## 0.1.2-beta.778

**Please install this version soon.** We read all of Forumwright for weak spots, and closed every serious one we found.

### New

- **New members read when things open for them.** “You can't send messages yet” now says in how many hours that changes, instead of only that their role doesn't allow it. The same goes for links, pictures, connecting and starting groups.
- **Change the words of your welcome banner right where they stand.** A pencil beside the headline, for you and whoever may change the site, opens a headline for members, one for visitors and the line under them. Where the discussions are your front page, visitors and search engines now read your tagline, too.
- **The menu editor, made simple.** One window adds a link to the menu and to the footer at once: something on your site, or a web address. A line at the top always says whether your changes are live, with the button beside it.
- **Your footer can have your logo, a few words and a last line,** for your company or an imprint. Email and web addresses in them become links. Write :year, and it’s always this year.
- **Choose what comes with a product after people have bought it** (Pro), and give it to those who already have it, too.
- **Give one buyer a free year** (Pro), under Payments → Buyers. Good for a thank-you.
- **More pages can stand behind an address of your own** (Pro), like example.com/about. That site gets its own sitemap, and www leads to the address you typed.
- **Built pages can do more** (Pro): a table with a total and notes, a price that says for how long, and a card with a list of ticks.
- **One-click updates in Docker.** Admin → Updates now does it there too: a signed download, a backup before it, a check afterward, and an Undo. **Do you run Forumwright in Docker?** Update once more by hand, with `docker compose pull && docker compose up -d` (this can take a minute). After that, there's a button for it under Admin → Updates. PHP and the web server still come with a new image, and the admin says when it's time for one. To keep it as it was, get the new `compose.yaml` as in the next point, and put `FW_CODE=image` in the `.env` next to it.
- **A second address with HTTPS in Docker**, for a built page on an address of its own (Pro). Point the domain at your server, put `FW_PAGES_DOMAIN=example.com` in the `.env` next to your `compose.yaml`, and run `docker compose up -d`. Installed before this version? Get the new `compose.yaml` first. Did you change yours? Then keep it, and take over only the new one’s `FW_CODE` line and its `caddy` part. Otherwise: `curl -fsSL https://forumwright.com/compose.yaml -o compose.yaml`.
- **`docker compose run --rm app repair && docker compose restart app`** puts a fresh copy of Forumwright in place when an update was stopped halfway, or when a file is broken.
- **For extension authors:** the event `fw-editor-ready` tells you when an editor stands, and `textarea.fwEditor` is the editor. An extension can say which files its own form takes from members.

### Changed

- **Messages in a chat stay where they are.** The reactions come over the edge of a message, and nothing moves when you point at it.
- **“Waiting for an answer” lists real questions.** What you or your team started isn't in it anymore, and each tag has a switch for it. While no tag has it on, every tag counts.
- **Links in the menu's list move with buttons, too,** not only by dragging. The less common settings are folded under “Icon and more”, and the search for links also finds guides and the pages of your website.
- **If an update fails, your site comes back by itself,** also when another program uses the same database.
- **A restore never touches another program's tables without asking.** If your database has some, the Backups page names them. New sites get a table prefix from the start, so everybody can see whose table is whose.
- **Pro tells you early when a payment can soon no longer be refunded.** With UPI, Bizum, BLIK and bank debits that comes sooner than with cards.
- **A license key for Pro can end early,** after a refund for example. Your site reads that in the file it looks at for updates anyway, and tells nobody anything about itself.
- **Removing an extension with everything it saved** takes its settings, too.
- **A community always keeps an owner.** The last one can't leave, be suspended or lose the role by accident.
- **A new site with Composer installs also when the spreadsheet library that comes with the admin has an open security notice.** Forumwright never opens a spreadsheet with it. Composer still stops at a notice about any other library.

### Fixed

- **A link to somebody's page on YouTube, Medium or Mastodon** no longer notifies the member here who has the same name.
- **Discussions with many links in their replies open faster.**
- **Something sent to an address with a slash at its end arrives whole** on servers with Apache. Until now, the slash was taken off and what was sent got lost.
- **What search engines read about a built page** (Pro) is as new as what people see, also in the parts that fill themselves.
- **A buyer's number reads 17,** not 0017.
- **A mistake in one extension's files** stops that extension, not your site.
- **The “!” in the admin's lists** can be seen again.
- **Docker: dates, numbers and country names in every language.** Until now, some of them stayed in English there.
- **An update that doesn't fit on the disk cleans up after itself**, and says that the disk may be full.
- **The queue lets go of the old version after an update**, also when it runs as a service of its own.
- **If somebody keeps their posts out of AI,** quotes of those posts stay out, too. The AI helper now reads a quote only when it can see in the same discussion who said it.
- **The latest questions on a course's page** are only from lessons you can open.

### Security

- **Who sees and does what is checked more strictly,** in groups, courses, private messages, profiles, payments and in the admin. If you gave somebody a role with rights over members, they now act only on members below them.
- **Signing out everywhere really ends everything:** notifications on your devices and replies by email, too. Suspended members are signed out at their next page.
- **After five wrong codes at two-factor sign-in, the member gets an email.** After twenty in a day it waits until the next day.
- **A backup is opened more carefully.** Still, only restore backups you made yourself.
- **One more library is updated** after security notices: the one for spreadsheets that comes with the admin. Forumwright never opens a spreadsheet with it.
- **A library for passkeys is updated** after a security notice that came out on December 31.

## 0.1.1-beta.623

### New

- **A page you built can be the front page of another address** (Pro), like example.com beside community.example.com. It has your community's menu and footer. Members who are signed in see their own menu there, and “Open the community” where visitors see “Join”. An owner sets it up under Admin → Pages, and can say which privacy page the footer leads to.
- **“How writing works” has a second example** (Pro): a reply that writes itself, in your own words.
- **A few small words can stand under a list of points** on a built page.
- **Old links to a part of a page keep working** when you give the part a new name.
- **For extension authors: a block can be different for each visitor.** `Block::perVisitor()` says so, and only there `Audience::viewer()` tells who is looking.
- **For extension authors: three new places** around a page on its own address: `own.head`, `own.footer` and `own.footer.line`.

### Changed

- **The top bar shows more of your menu beside your logo.** Until now it kept room for a very wide one, so links went under “More” too early.

### Fixed

- **Your own posts and your team's are never held as spam anymore.** The check looked at how long somebody has been here, not at what they may do. So your first post with a few links could wait for you to let it in. Whoever may decide on held posts is left alone now, and may write as much in an hour as a trusted member.
- **“Picture and text” without a picture has no empty frame anymore.**

## 0.1.1-beta.610

### Changed

- **Tabs that don't fit go to a second row.** Nobody has to scroll sideways anymore to find one, in the settings, on profiles, in groups, in the search and in the course builder.
- **On a tablet held upright, the top bar fits the window** for signed-in members, too.
- **When a device already has your passkey,** the page tells you that all is well and leads back to your list. That's often so on a Mac when you made the passkey on your iPhone: devices with the same Apple or Google account can share one.

### Fixed

- **After you restore a backup, the pages of your extensions are right at once,** in Docker too. Until now the page of an extension that wasn't in the backup could show an error, and one that was on again could be missing, until the next restart.

### Security

- **Livewire is updated because of a serious fault.** It could let someone run their own code on a server. On a Forumwright site, as far as we know, only people who can create or teach a course, or open the admin, could have reached it. Please install this version soon.
- **Five more libraries are updated** after security notices: the ones that read Markdown, check email addresses and clean what people write, and two small ones that come along with others. We checked each fault and found no way to use it against a Forumwright site.

## 0.1.1-beta.600

### Changed

- **All emails have a new design, with your logo at the top.** A band in color shows at a glance what it's about: news from people, your account, your money, or something that needs a look. Below it are who wrote, their words and one button. If you added your logo before this version, open your admin once: its picture for emails is made by itself.
- **Emails show people's pictures,** where visitors can see them on your site too. Everybody else has their first letter.

## 0.1.1-beta.596

### Changed

- **A professional profile holds up to 100 skills,** not 40. Visitors see the first ten, the rest is a tap away. When you bring your resume, the page says how much room there is and picks only what fits.
- **What Pro has** is up to date in the admin of a community without it: calls, certificates, the page builder and highlights are in the list.

### Fixed

- **When many people answer, vote or follow at the same moment, everybody gets through.** Until now, on MySQL and MariaDB, some got an error, and what they wrote wasn't saved. It was the same for new discussions, likes, group chats and starting a course.
- **Whoever has finished a course stays finished,** also when a lesson is added later. If the last lesson somebody still had open is taken away, they're finished, too. A module they've begun stays open, and a lesson that's ticked twice keeps its first day.
- **The jobs in your resume keep their own companies.** Some got the one from the job above them, and names of groups were taken for skills.
- **An extension you tried from a folder can be installed from the list** without turning it off first.
- **What a new member adds to a post later** goes through the same check as a new post.
- **When a change can’t be saved,** its words and the message stay in its own form. They also stood in the field for a new reply.
- **A recovery code you use to add a passkey or an app** is used up now, like when you sign in with one.
- **Turning an extension off** no longer gives somebody on one of its pages an error for a moment.
- **A profile opens at its top on a phone.** On small screens the page had already moved down a little.
- **Bluesky:** when we'll look for your account again on the same or the next day, your settings say "today" or "tomorrow" with the time, by your own clock.

## 0.1.1-beta.578

### New

- **A new block: Jump to.** A row of links to the parts of a page, or anywhere else. It can sit on the edge of the block above. Every part can have an address of its own (yoursite.com/page#about-us), and every button can lead to one. A link to a part somebody can't see isn't shown to them.
- **More for cards and questions on your pages.** Cards: up to four in a row, without an icon if you like, with a small line above the title, one of them marked, and a checklist under them. Questions: all closed at first, answers slide open, and a layout with a big moving question mark.
- **A new kind of opening, and a glow** (Pro). “Big opening” can show a picture in a browser window with a phone in front of it. “Glow” is a new background for every block.
- **A new block: In a search** (Pro). It shows newcomers how a discussion here looks in a search engine, beside your words.
- **A new block: How writing works** (Pro). Your editor shows itself on a page, with its shortcuts beside it: the same short demo new members see, so it’s always right.
- **Screens can stand on a dark stage** (Pro), with rings and lights in your colors, and words that change with the switch. In every layout a second picture can lie over the first, as a phone or a card, and three phones can stand side by side.
- **Cards on your pages can have a picture** instead of an icon, and a small mark beside the title, like “New”. In words, `==New==` makes the same mark in gold.
- **Pictures of their own for dark mode and for phones.** Every picture on a built page can bring them, under “Other versions”. Visitors get the one that fits, and only that one is downloaded. The one for phones has a part of its own that always shows.
- **Bold words and links in lists of points** on built pages: write `**bold**` or `[words](address)`.
- **Five more icons for cards**: a lock, a shield with a tick, a card, a plug and an arrow back.
- **Built pages say for search engines exactly what you typed**: the title without your community’s name behind it, the description without being cut. If you typed a title for search engines, your community’s name no longer stands behind it. Add it yourself if you want it. A picture chosen for shared links can have its own description, and its size goes with it.
- **Blocks that come in line by line** (Pro). A new choice under “Comes in”: words rise one after another, pictures tip up, cards follow each other. People who ask their device for less motion see everything at once. A page can also show how far somebody has read, as a thin line at the top of the window.
- **Pictures on your pages load faster.** New uploads are also kept as AVIF, usually 10 to 40% smaller, if your server can make it. If it can't, they stay as they were. You don't have to do anything.
- **Members can bring their resume.** “Read my resume” on an empty professional profile, or under Settings → Professional: a PDF, a Word file or LinkedIn’s archive. Jobs, schools, skills, languages and certificates come up for a look first; nothing is on the profile before “Add to my profile”. The browser reads the file, so it never reaches your server.
- **And make a new one.** “Make a resume” turns a professional profile into a PDF, in US Letter or A4. Members pick what’s on it and in which order, and can leave single jobs out. The design is called Plain, and it’s free.
- **A phone number and an address go on the PDF only.** They never come to your server. The device remembers them if the member ticks the box, until they sign out.
- **Letters for many languages:** Latin, Greek, Cyrillic, Arabic and Hebrew. A resume in Arabic or Hebrew runs from right to left. Chinese, Japanese and Korean aren’t in yet; the page says which letters are missing.
- **Pro: three more designs,** Gallery, Studio and Grid, in six colors or your site’s own.
- **Pro: course certificates on a resume,** with their seal and a code. A phone that scans it opens the page where anyone can check the certificate. Downloading a resume with one fixes the name on that certificate; the page says so first.
- **Pro: when a resume is hard to read, an AI can try.** Off until you switch it on, and it needs the company, key and limit of your AI helper. Members see the exact words before they go, and agree each time.
- **Where it’s set:** Admin → Professional profiles → Resumes. Who may: Roles and permissions, “Use a resume”. After the update, everybody who could edit their own profile can.
- **Passkeys: sign in with your fingerprint, face or screen lock.** Off until the owner turns them on: Admin → Who gets in → Offer passkeys. Then members add one under Settings → Email and password → Two-factor and passkeys, if they like. No password and no code, on the site and in the admin; or use one after your password instead of a code. Your first passkey turns two-factor on, so your password alone no longer signs you in: save the recovery codes you get. Passkeys need https and belong to your community's address.
- **Switched off again, nobody can make a new passkey, and whoever has one still signs in with it.** Nobody is locked out by that switch.
- **Help for someone who lost their phone and their codes.** As the owner, open them under Members and choose Reset two-factor sign-in. Their old password stops working too, and they get an email with a link for a new one, so a stolen password isn't enough to talk you into it. **Locked out yourself?** Put a file named `reset-two-factor.txt` with your email address in it into the site's `storage` folder, then sign in with your password. It works once.
- **The admin's sign-in page has a link for a forgotten password,** and shows an owner who lost phone and codes the way back in.
- **For owners:** thinking of another domain? Admin → Backups says how many members have only passkeys. `php artisan forumwright:reset-authenticator` still works, and removes passkeys too. If you may move within your own name, such as from forum.example.com to example.com, put `FW_PASSKEYS=example.com` in `.env` before anybody adds one: then they work on both. `FW_PASSKEYS=off` is the emergency brake: it stops every passkey at once, and whoever has nothing else then needs their password and a recovery code.
- **For extension authors: two new places.** `course.band` stands in a course’s band for people who haven’t joined, and with Pro `pro::certificate.beside` stands beside a certificate on its holder’s own page.
- **For extension authors: with `APP_DEBUG` on, a part of your extension that fails says so on the page,** with its place, the reason and the line. On a live site it's still left out, and the log has it.
- **For extension authors: a group's tab can answer "not found".** `abort(404)`, `findOrFail()`, `abort(403)` and a redirect in it are the page's answer now.

### Changed

- **Professional profiles take what resumes say:** a job with only a year, or without dates, and skills without a level. Those show no bar.
- **For extension authors:** a design for resumes can come from an extension (`Profiles\ResumeDesigns`), and there’s a new place in the views, `resume.read`.
- **A library we use for dates was updated.**

### Fixed

- **A new community isn't asked about copies of posts on Mastodon** when nothing was ever sent there.
- **"Your email is confirmed" is said once** in a community that's closed to visitors.
- **The installer says in plain words when the two passwords aren't the same.**
- **One file is "1 file",** and a course with one lesson says "1 of 1 lesson".
- **Profile pictures stand where initials do.** The ring around a big one was slightly egg-shaped, and the green dot hung a little below the picture.
- **"Earlier versions" in the page editor is as high as what's in it,** not as high as the screen.
- **The menus at the top also shut on a site with strict rules about scripts** (a Content-Security-Policy without `unsafe-eval`). Pages without other moving parts load one script less.
- **A member's page in the admin** no longer stops responding after some buttons, such as Sign out everywhere.
- **On SQLite, people who save something at the same moment take turns.** One of them could get an error until now.
- **A phone's photo works as a profile picture or cover on small hosts, too.** Taken upright, it needed more memory than many have, and the page answered with an error.
- **Photos taken upright stand upright in messages and on professional profiles.**
- **Large photos upload faster:** the browser makes them smaller first, everywhere, not only in posts. One that's still too large for your site says so.
- **A course's cover no longer says where the photo was taken.** Covers you already have are cleaned after the update.
- **Whoever has finished a course reads "Look at it again" instead of "Continue".** On phones, the instructor's picture stands beside the name.
- **For extension authors: with Pro, the address a listener gives `CourseFinished` counts for a course without a certificate, too.** Pro put nothing in its place.

## 0.1.1-beta.521

### Fixed

- **In Safari 26, windows that opened empty show what's in them:** the bell's list and the menu builder's link search on a computer, and the page editor's windows on a phone.
- **A course's progress ring begins at the top in Safari, too.**
- **Under a card, everything stands on one line again:** the upvote, the reactions, the faces of who replied and the words beside them. Reactions are level with their numbers under posts and replies, too.
- **On a new site from Composer, emails are in the log file until you set up an email service,** as the setup says. Until now they were written nowhere.

## 0.1.1-beta.517

### Changed

- **Forumwright is in beta.** Things still change often, and your posts are kept. Updates come as before, with one click, Docker or Composer.
- **For extension authors: `^0.1.1` asks for the beta or newer.** An extension with `^0.1` keeps running on both.
- Where an extension needs another Forumwright or PHP, it says so in words: "Needs Forumwright 0.1.1 or newer" instead of "^0.1.1".

### Fixed

- **In the menu on phones, the button to join stands on one line.**
- **The address of a deleted group can be freed, however long it is.** Under Members, “Free up a @handle” took no more than 40 characters. It also says now that it’s for groups too.
- **The invitation dialog says when the email comes:** with the daily one, unless they chose otherwise.
- **On Android, the line above the house on the sign-in page can be read.** In Chrome, a strip or a piece of the page could lie over it.
- **“Are you in Chicago right now?” stays out of the way while you write.** It no longer lies over the reply box, a chat or the round chat button of a phone, and comes back afterward.
- **Moderators can decide on a reported invitation.** Both buttons answered “The selected type is invalid”. The list of reports in the admin shows its words, too.
- **A group’s link opened before your account may join keeps its promise.** Whoever still waits for a yes, or has to confirm their address, finds the invitation afterward.
- **People who signed up with a group’s link and haven’t come yet don’t count toward the 100 open invitations.** Nobody could take those back.
- **A group’s link that’s used up says so,** instead of a day on which it ends.
- **After you open your community, only those who were members that day get the “We’re open” email.**
- Links from emails and answers to scripts say the same whether something exists or not.
- **In a closed community, somebody who was suspended or turned away reads that at the door,** not that they’re early or almost there.
- **“This page isn’t open to you” names you only when you’re signed in.**
- **Right after you close your community, the page no longer says “It’s open”.**
- After you rename your site, its emails carry the new name at the top, at the bottom and as the sender. A sender’s name you chose yourself stays. If you renamed it before this update and the sender still has the old name, change it once under Admin → Email.
- **Two-factor sign-in that somebody sets up on the admin's own page is in “Who did what”,** as it already was when they did it in their settings.
- **Roles and permissions say what's true about large pictures.** “Upload pictures and files” sent you to Site settings for the limits, and there are none.
- **On SQLite, older lines of “Who did what” are sorted now.** The page said “a few minutes” for good, and what staff wrote about members who were erased before stayed in those lines.
- **On SQLite, people with a _ in their name are found.** Whoever looked for jonas_s found nobody: when mentioning someone, starting a message, and in the admin. Erasing the account of such a member now also clears their name and address from older lines of “Who did what” and from failed jobs. If you erased one on SQLite before this version, some of that may still be there.
- **A link from an extension has the extension’s icon in the menu,** as the menu builder shows it.
- **Calls: a relay that failed its test isn’t used until a test gets through.** Members who hide their IP address hear at once why a call can’t work, instead of waiting half a minute, and never get a direct call instead. If you send every call through the relay, no call goes until then. The page says so.
- **The settings for push notifications name your community** instead of Forumwright.
- **Keeping a held or reported post is no longer logged with a reason nobody chose,** such as Spam. What the reporter wrote stays on the report.
- **A message such as “Saved.” no longer goes missing** after a quick click.

## 0.1.0-alpha.493

### New

- **Ask people something before you let them in.** Admin → Who gets in → Questions, for the owner only. Up to five questions on the sign-up form: a long or a short answer, pick one, pick several, or a box to tick with a link. You see the form beside it while you write. One question stands below the password, more get a step of their own. Off until you write the first one.
- **Only your team reads the answers:** in Moderation, before you say yes, and on the member's admin page. They delete themselves a year after your yes and 30 days after a no, and you can delete them sooner. Members find their own under Settings → Your data and in their download, and erasing an account takes them along. Your privacy page says so by itself.
- **Not asked:** people you brought over, whoever comes to buy something, and whoever comes with an invitation to a group. If you say yes to each new member, you still do, and you read why there are no answers.
- **Delete a group.** On Manage, as its owner or as the site's staff: you see how many members, posts and replies go with it and how many people pay, then type its name. It's gone for everyone at once, on other networks too, and nobody else gets its address. Subscriptions end by themselves. While a course opens through the group, it says which one and waits. The same while something for sale gives people the group, or somebody still pays for it (Pro).

### Changed

- **An extension that says what it needs is heard.** Its own sentence, such as “The calendar needs a newer Forumwright”, now stands openly on the Extensions page and after an installation that failed, instead of behind “See the error” or with a note that it’s for the developer. Real errors stay folded away as before.

### Fixed

- **The page of a course that opens through a group works on sites without Pro.** So does deleting such a course, and deleting a group.
- **The door of a closed community has one color down to the edge of the screen on iPhones.**
- **The list for a link in the sign-up questions and the lists in the installer are as tall as the fields beside them.** Safari made them much shorter, on the iPhone and on the Mac.
- **After a yes or a no to a new member, Moderation says what happened to them,** and so does its Decided tab. Approving several under Members says how many are in.
- **Somebody you turned away no longer stands in Moderation as waiting,** nor in any count. If you lift the suspension, they wait for your yes again.
- **Deleting a lesson or a module asks with “Delete”.** The button said “Delete this course”, though only the lesson or the module went.
- **Opening your community from the server puts “New members” back to what it was,** as the button in the admin does.
- **“Also open to strangers” stays unfolded while you tick.**
- **The home page of a closed community no longer shows visitors buttons** that only lead to the door.
- **A yes to a new member stands in the log once,** without a reason nobody chose.
- **Deleting a member’s answers in the admin no longer ends in a page error.**
- **Safari picks up the repair for going back to old pages,** also where it had stopped looking for updates.

## 0.1.0-alpha.479

### New

- **Invite people into your groups.** By name: pick them, add a few words, and they get a notification and an email. Or by link, for people without an account too: you choose until when it works and for how many. Nobody's in without saying yes themselves, and nobody is told when someone says no. Whoever you invite is in without asking first, also in a private group. Under Manage you see who's invited, take invitations back, and let every member invite if you like.
- **Arrange the footer yourself:** under Admin → Appearance → Menu there's Header and Footer now. Columns of links, a line at the bottom for your imprint or terms, and the same drafts and earlier versions as the menu. Without one of your own, nothing changes.
- **For extension authors: a tab in every group,** with `Extend\Group`. It stands right after Posts, with a number beside it if you like, and your view has the whole width below the group’s head. Somebody who may not see a private group doesn’t learn that it exists.
- **Notifications from extensions.** An extension can tell members something of its own: in the bell, by email and as a push (Pro). Every kind has its own row under Settings → Notifications, so members can turn it off. Blocks, mutes and the limits for emails hold for these too. Something urgent, like a reminder, may come right away even with a daily or weekly email, and its row says so.
- **For extension authors:** `Extend\Notification`, `Tell` and `Lines`. You say what it's about, and make the words when somebody looks. Up to 500 members at once, for the bell only.
- **An imprint in a closed community:** open the page to strangers under Admin → Who gets in, put it into your footer's line, and it's linked at the front door.

### Changed

- **When an extension says itself why it can’t start,** you read just its sentence under Admin → Extensions, without a technical word in front.
- **Notification emails have a link to change what you get,** beside the one that stops them all.

### Fixed

- **Going back after signing out doesn't show your pages anymore.**
- **In Safari, going back could show a page from days ago without its colors and layout.** Now you get today's.
- **New members get an email when you let them in.** The sign-up form promised one, and none ever went out. It goes to everybody you say yes to, and to whoever gets in by buying something. If they hadn't confirmed their address yet, it comes as soon as they do.
- **“Delete all” and “Mark all as read” only touch what the list shows.** Notifications you turned off for the site and only get by email went with them, without a word.
- **Saving your notification settings keeps what you chose for an extension that's off at that moment.**
- **A renamed tag, group or section keeps its link in the menu.** Renamed while your community was closed, it stayed hidden from visitors after you opened it.
- **Fields for a day, a time or a month fit on an iPhone.** They ran over the edge of their card, in the course builder, in professional profiles, in the admin and in extensions, and were a little taller than the others.
- **`<` and `>` arrive in emails as they were typed.** A `<3` in a title, a name or a message read `&lt;3`.
- **No stray backslashes in emails** when the name of a community has a dot, a dash or the like: in the subject of two of them, on two buttons and at the top of one.
- **Names are found however you type them, on PostgreSQL too.** Small letters found nobody whose name begins with a capital: when mentioning someone, starting a message, and in the search for people and groups, a course's students and the access checker.
- **A call asks again for a picture that doesn't come.** If the other one's camera is on and nothing has arrived for five seconds, it asks once more by itself.
- **For extension authors: an extension can use what another one offers, whoever was turned on first.** In a folder under extensions/, `class_exists()` in extend.php only found the classes of those turned on before it.
- **For extension authors: `chat.actions` says nobody in a conversation of several people on the messages page, too.** `$other` was the first of the others there.

## 0.1.0-alpha.460

### Before you update

- **Do you show your community inside another website, in a frame?** From now on browsers refuse that, or a stranger could put your sign-in page into a page of theirs. For your own website, add a line to `.env`: `FW_FRAMED_BY=https://example.com`, several with a comma. Signing in inside a frame works only when both sites share a domain.

### New

- **Voice and video calls** (Pro). Call someone from your chat with them. It rings on their open pages, and on phones and computers where they turned notifications on. Mute, camera, screen sharing on computers, and the chat beside the call; keep browsing while you talk. Settings → Calls says who can call you: the people you're connected with, unless you choose otherwise. People and chats you muted don't ring. Sound and picture go straight between the two of you, not through this site. Some strict networks block that, so owners can add a relay in Admin → Calls, and with one, members can hide their IP address on calls. Before a relay is removed, the owner sees how many members that affects. Calls need a site on https. Pages that can't be part of a call (a checkout, another site, the admin area) open in a tab of their own, and signing out asks first.
- **For extension authors: every admin page begins with a band.** `use HasHero;` gives any page its own, also one with a view of its own. A page that brings none gets a plain one, with the extension's icon, color, name and description. `forumwright:check-look` fails for such a page and says what to write, and the gallery at /toolkit has a whole settings page to copy.
- **Close your community to visitors.** Admin → Who gets in, for the owner only. “Only for members” is for good: members go on as always, and everybody else has to sign in. “Until I open it” is for getting ready: only you and the people you name get in. Before anything happens, you read what changes, and you can look at your site as a visitor.
- **What visitors of a closed community still see:** a page with your name and tagline (before an opening day, a line of your own), the way to sign in or join, and your privacy page. What they don't see: discussions, groups, courses, articles, members, pictures or your menu. A link to any of them gets the same answer as one that never existed, so the answer gives nothing away. Search engines and link previews get no more than that either, but search results can take weeks to forget your old pages.
- **Open single pages to strangers all the same.** Your terms or your home page: tick them one by one. When you close it for good, a course you sell, too: there they see what it's about, what it costs and the free lessons, but not who takes it.
- **You say yes to each new member.** That's ticked when you close it for good. Without it, anyone with an email address could make an account and walk in. Somebody who buys a course, or something that comes with a group or a role, gets in without waiting (Pro).
- **You decide about copies on other networks.** Leave your posts on Mastodon, Bluesky, Discord and Telegram, or have them deleted. You have ten minutes to change your mind; after that they're gone for good, even if you open again. Most Mastodon servers delete when they're asked, but nobody can make them. While you're closed, nothing new goes out.
- **An opening day.** One press opens your community, for everybody or only for your members, and sends the emails you've read before. People you brought over from your old community get a link to set their password; it works for two weeks. If your email provider only takes so many an hour, the rest goes out later.
- **Locked out?** On the server, `php artisan forumwright:door open` opens it. Restoring an older backup doesn't open a closed community.
- **For extensions:** their pages are closed along with yours, without doing anything. One that has to stay reachable says so and why (`Extend\Routes::openWhenClosed`), and the owner reads it.
- **A section of your knowledge base can come last in search.** For articles most people don’t need, such as guides for developers. In Admin → Knowledge base, edit the section and switch on “Comes last in search”. People still find its articles, below the others, and they stay out of “Just updated” and the AI helper’s answers. Give the section a few words, such as “build an extension”: whoever uses one of them gets its articles like any other. You can also pick a tag, such as one for developers, where the AI helper always uses them.

### Changed

- **The code from your app goes by itself.** When you sign in, it's checked as soon as the sixth digit is there, typed or filled in by your phone. On an iPhone it took two taps so far.
- **Browsers protect your community better, on every host.** Nobody can put your pages into a frame of theirs, other sites no longer learn which page a visitor came from, files are only taken for what they are, and nothing on your pages can ask for a visitor's location. Camera and microphone stay possible, for your own pages only.
- **Site settings are in groups:** your community, joining, the app, links in posts, and what stands around the site. Reactions, Professional profiles and Highlights have their settings in cards too, like the other pages.
- **The email to people you brought over says to try their old password first.** Until now it said that passwords can't move, but from some platforms they do.

### Fixed

- **VoiceOver goes into what you open.** On an iPhone it read on behind the account menu, the “…” menus and answers that fold out, the first time they opened on a page. It also reads the names of those buttons now.
- **The pictures of the reactions aren't cut off in the admin anymore.**
- **An extension can add an address without the usual sign-in and form protection again,** for a service that calls it. It ended in an error.
- **The “…” menu of a chat on a phone stays open.** It closed by itself within four seconds, whenever the chat looked for new messages, so muting or blocking someone took luck.
- **The sign-in pages have one color down to the edge of the screen on Android.** There was a strip at the bottom.

## 0.1.0-alpha.442

### New

- **Fine tuning for your pages** (Pro). Exact sizes, spacing, fonts and colors, also separately for dark mode, for a whole page or one block. It’s one closed group in the editor, and what you leave empty stays as it is. A color nobody could read is corrected, and the editor tells you to what.
- **Three small things for every page:** a line above a heading, plain ticks in lists, and links in the line under a heading: write `[words](address)`.
- **A new block for your pages: Screens** (Pro). Words beside or above up to four pictures, with buttons to switch between them. Each picture can stand in a browser window or a phone.
- **See who did what.** A new page in the admin lists what your team changed or decided, newest first: members, roles, posts, tags, groups, articles, extensions, and settings such as email, calls, the menu and who gets in. Pick an area, who did it, whom it's about or a day. Nobody reads there about a tag or group they can't open, and what a setting was changed to isn't shown. A member's own page in the admin leads to everything about them. What was done under Payments shows to the owner only.
- **Links to your community show its name.** On Discord, WhatsApp, Facebook and the like, a shared link now has a picture with your icon, name, tagline and address on your color, in any language. You don't have to do anything: it's made the next time you open the admin, and again when you change one of them. Admin → Appearance shows it. A picture you uploaded there stays.
- **Links open up where they stand.** An address on a line of its own becomes a card with the page's title, words and picture, right there in the post. A link inside a sentence stays a link, and its page opens below the paragraph. Up to five in a post, and lists of discussions show the first one small. Until now there was one card, at the end.
- **Links to your own places open up, too.** A discussion shows its numbers and people, a solved one its answer; a group, a course with your own progress, an article, a member or a page you built show themselves. They're drawn anew each time and only for people who may open them: for everybody else it stays a plain link. Extensions can add their own (`Extend\Embed`).
- **A page can bring its own numbers.** Up to six of them become a ring on its card, with a short list beside it, and they're looked at again while people read the post. Links to YouTube videos have a card now, too.
- **See the card while you write.** Paste a link and its card is there within seconds. Large, small, just a link, or taken out: one press each, also later when you edit. Every card says which site it leads to.
- **Cards in messages, lessons and articles, too.** A private message shows one small card below it, on the messages page and in the chat window, and an address that looks meant for one person (a password reset, an invitation) is never opened. In lessons and articles a page opens where its address stands alone on a line, also inside a step. Emails about a discussion name the page and where it leads.
- **You decide about cards.** Admin → Site has a switch for all of them, one for new members (off: their links stay links), and a list of sites that never get one. A moderator can add a site right from a post's menu. Links in old and imported posts get their cards as people read them, a few a minute.
- **Two-factor sign-in has its own page in your settings.** Settings → Email and password → Two-factor sign-in: turn it on, move to a new phone, make new recovery codes or turn it off. The old phone keeps working until the new one has shown a right code. Moving and turning it off sign out your other devices, and an email tells you what changed. If you can open the admin, it has to stay on.
- **Your last recovery code no longer locks you out.** After signing in with it, your password is enough for 15 minutes to set up a new phone or make new codes.
- **Arrange your own menu.** Admin → Appearance → Menu: drag links into the order you like, put them into groups, give them names and icons, and add pages, tags, groups, courses or any address. A group opens as a list or as a wide panel. You see your real header while you do it, as a visitor, a member or a moderator sees it, and nobody else sees a change until you put it live. The last 20 menus can come back.

### Fixed

- **Dates about payments follow the right clock too** (Pro). Buyers and members read their own day, on their pages and in emails; the admin has the community’s. Near midnight they could be a day off. A day somebody promised, or the last day of a code, stays that day everywhere.
- **The last day to change your mind counts to its end** (Pro). A buyer who read “until September 13” could find the button gone that same evening. Now it stays until that day is over, wherever they are.
- **Admin → Highlights looks like the other pages now** (Pro). The band at its top was missing. It says whether highlights are on, and roughly how many there are in all, but only once at least ten members have made some. Who highlights, or what, is never shown.
- **VoiceOver goes into the Menu on phones.** The first time it opened on a page, VoiceOver read on behind it. On error pages, too.
- **The picture that opens the account menu says whose account it is,** for screen readers.

## 0.1.0-alpha.423

### Changed

- **The number of members only counts people who have confirmed their address,** in the sidebar and beside the sign-in form, as the front page has always done. It can be a little smaller than before. Nobody has gone.

### Fixed

- **A discussion’s title can’t put a link or a picture into the emails your community sends anymore.** The same goes for a group’s name in the email to somebody whose account was suspended (Pro).
- **Screen readers say where the messages link leads.** On phones, where its word is hidden, it was only “link”. Now it says Messages, and how many conversations you haven't read.
- **An old link to confirm an email address says so,** and has a button for a new one. It said that the page isn’t open to you.
- **A reply isn’t lost anymore when it can’t be sent.** Your session had ended, the connection was gone, or the server had an error: what you wrote is still in its box and says so. The same goes for new discussions, threads, edits and questions on a lesson.
- **Until somebody approves a new member, only they themselves and the team see them.** They were already listed under the newest members, counted, found in the search, and their profile was open.
- **The download and the Docker image only have what a community needs.** Files of our own server and our checks were in there. For Docker, look into `deploy/selfhost/`.

## 0.1.0-alpha.413

### Before you update

- **Choose your community's time zone** under Admin → Site. Until you do, it's UTC, as before.
- **If your host allows only a few emails an hour:** daily and weekly emails now go out in the morning instead of all through the day. What doesn't fit goes out later the same day.
- **On a very big community this update takes about half a minute longer.**

### New

- **Signing in and joining look like your community.** The form is on one side, and your community on the other: a house in your color with your newest members in its windows, your own picture, or just your color. Choose it under Admin → Appearance. On phones it’s a strip above the form. Who’s here shows only when “Newest members” is on.
- **An eye to look at your password** while you type it, and a line that turns green once it’s long enough.
- **A handle that’s taken comes with two that are free.**
- **A time zone for each member, and one for your community.** It's taken from each member's browser once. When they're somewhere else, we ask before anything changes, and they can choose another under Settings → Notifications. Only they can see it. Set your community's own under Admin → Site: it counts for guests, and for members whose time zone we don't know yet.
- **For extension authors: a field to pick a time zone,** `<x-fw::time-zone>`. People type a city or a country and see what time it is there. It's in the gallery at /toolkit, and `ZoneRule` checks what it sends.

### Changed

- **A link for a new password that ran out says so right away,** with a button for a new one. So far you found out after choosing a password.
- What’s wrong in these forms stands beside its field, in plain words.
- **Daily and weekly emails arrive around 8 in the morning,** where each member is. They used to come a day after the last one, at any hour. What's new after 8 is in the next morning's email.
- **A course part that opens on a day opens at midnight in your community's time zone,** for everybody at the same moment. It was midnight UTC. The days you chose stay the same.

### Fixed

- **Notes to owners and notices before a renewal wait for a full host too (Pro).** Every owner gets a note once, also when the host stops halfway. A notice that never left is sent again while there’s time. And if an email to a buyer doesn’t arrive, a typo in their address for example, you read it beside the purchase, and can send it again or copy their link. That also holds when their host takes the email first and reports later that it couldn’t be delivered, if bounce reports are on under Admin → Email.
- **The chat bubble no longer hides a small button.** On a phone, at the top of a discussion, it could lie exactly on the “···” of the first post. It moves up a little there, so you see both. On the iPhone its shadow no longer ends in a straight edge.
- **The editor keeps its name for screen readers.** On a new discussion, an article and in the course builder it could lose it after the first change on the page. Alt+F10 also reliably takes the keyboard to the formatting buttons.
- **A narrow window on a computer no longer scrolls sideways.** The formatting bar you hadn't opened yet made the page wider than the window, also with strong zoom.
- **Erasing an account also removes what your team wrote about that person in the log.** The reason typed when hiding a post, and notes on some decisions, used to stay. After the update, the scheduled task (cron) does the same for accounts erased earlier. Where a post is already gone, nothing says whose it was, so those old reasons and notes go too. What was decided, by whom and when stays.
- **Times in messages and chat are on the reader's own clock.** They were in UTC. The dates in the admin are in your community's time zone; those about payments are still in UTC.
- **Your color is easy to read everywhere.** Marked links, the initials in profile pictures and gray words were too faint on the soft shade of many colors, most of all in dark mode and in a header in your color. If yours was one of them, its shade for text is now a touch darker in light mode or lighter in dark mode, and what's marked in a colored header is darker than the header. A color that was easy to read stays exactly as you picked it.

## 0.1.0-alpha.396

### New

- **Error pages that look like your community.** A wrong address, a page that isn’t open to you, too many tries, an error: each has a page of its own now, in your color, with your logo, by day and at night, in the admin too. It says in plain words what happened and what to do. A wrong address comes with a search that already has the words from it, and “too many tries” counts down.
- **You see what went wrong, right there.** As the owner you get the reason on the broken page itself. If an extension caused it, the page names it, and you can turn it off with one button. Everybody else gets a short number they can tell you, and the same number stands in the log.
- **Connect Stripe with one key (Pro).** Admin → Payments: paste your key and press Connect. It says whose account it is, checks that selling, refunding and canceling are allowed, opens a payment page and closes it again, and sets up Stripe’s messages to your site. If something is missing, nothing is saved, and one sentence says what to do. Before a key goes, it asks about people who can still get their money back. When your site moves to a new address, Stripe’s messages follow. Setting up sites with a script? `php artisan forumwright:connect-stripe --by=handle` takes the key through a pipe and does the same.

### Changed

- **Private stays private for members, too.** Whoever opens a discussion in a private group, or behind a closed tag, now gets the same “nothing at this address” as for something that doesn’t exist. So far, a member who was signed in read that it wasn’t open to them, and knew that it was there.
- **Open pages are much lighter on your server.** Every page somebody has open asks a few times a minute whether anything is new. That now takes about 4 questions to the database instead of 18, and says the same as soon as before. You'll notice it most on shared hosting with many people around.
- **The admin's side menu is your community's own.** What an extension brings to the admin is behind its Settings button on the Extensions page, also while an update waits, and its page has the way back at the top. What waits in an extension stands on its row and counts at Extensions. Staff who can't open the Extensions page keep the extension in their menu. With many extensions, what needs somebody stands first and a field finds the rest by name. The search in the admin (Ctrl K) finds the admin's pages and each extension's settings, and the return key opens the first.

### Fixed

- An extension that broke while your site was starting could take the whole site down, the admin included. It’s turned off now, and the next page works again.
- **Invitations after an import reach everybody, however small your host's limit is.** They used to stop for good once the host took no more, and some people counted as invited who never got an email.
- **Emails about new messages, paid groups, your download and replies by email wait for the host too,** for a day at most, instead of getting lost after three tries.
- **Buyers get their email even if your host is full when they pay (Pro).** For a guest it has the only link to the purchase. It waits up to three days for the host. So does the word to suspended members who still pay.
- **If live connections stop, open pages notice.** They go back to asking by themselves within 15 seconds; before, it could take up to two minutes until something new showed.
- **The chat bubble on phones keeps out of the way.** It steps aside while you type, while you read on, and wherever it would sit on a button such as "Post reply" or "Next lesson". Scroll up and it's back.
- **The "/" and @ menus fit above the keyboard.** On phones they ran behind the keyboard and the toolbar; now they open where there's room and scroll. The toolbar stands clear of the browser's own bars, and its edge fades when there are more buttons.
- **The picture editor (Pro) names the right button.** It said “Close (×)” to add a picture as it is; the button is called Cancel.
- **Icons in your menus.** Every line of the account menu and of the Menu on phones has one, so the words stand in one column. Extensions can bring theirs; a line without one gets a quiet page.
- **Menus are readable again on pages with the header over the first picture.** On a light site their words were white on white.

## 0.1.0-alpha.374

### New

- **Delete a course.** Builder → Details and access, at the bottom. It says who loses what, and you type the course's name. Its lessons, videos, files and questions go for good; certificates people earned stay. A course people bought and still have can't be deleted: unpublish it, and they keep it.
- **Sell something by itself (Pro).** Admin → Payments → Products: a workshop, a print, a plan. Say what it costs, what buyers agree to and what they get: nothing automatic, a group or a role. Each product has its own page, and people pay on Stripe's, also without an account. Every buyer gets a number, and an email with their invoice. Sell a limited number, until a last day, only in some countries, or to companies only. It can be a pre-order: buyers see your date, can get their money back by themselves, and if you like, everybody is refunded when you miss it. Admin → Payments → Buyers lists who bought, pays them back, says when a refund failed, and gives you the list as a CSV file. In Stripe, add `checkout.session.async_payment_failed`, `refund.failed` and `refund.updated` to your webhook.
- **How a purchase was paid (Pro).** Some ways to pay, such as Cash App and Pix, can give money back for 90 days only. Payments → Buyers says until when, and you get an email two weeks before if you’ve promised it for longer. In the last month before a promised date you read every week how much your Stripe balance needs.
- **The terms as your buyers accepted them (Pro).** The words at the box can have links in them, like “I accept the [terms](…) and the [refund policy](…)”. If a link leads to an article of your knowledge base, its text is kept as it read that day, and buyers find it on their purchase page.
- **Stripe can sell a product for you (Pro).** Under “Who sells it”, choose “Stripe, and it handles the tax”: Stripe sells it in its own name, works out sales tax and VAT, reports it and pays it. It costs 3.5% more, and it’s for digital things only. Buyers read who sells it before they pay. Off unless you choose it.
- **The key of another Stripe account isn't taken while people still pay into the old one (Pro).** The same for a test key, and for disconnecting. The page says how many people that is and offers to end their payments first. A new key for the same account goes in at once. If a wrong key gets in another way, such as a restored backup, nobody is told that they've canceled when they haven't, and you get an email.
- **Products paid every month or every year (Pro).** Buyers read that it renews automatically before they pay, and cancel whenever they like: members under Settings → Billing, guests on the page their email links to. They keep it until the end of the time they've paid for. Who lost that email asks for the link again on the product's page. Under Payments → Buyers you see when each one renews or ends and what it has brought in, and can end one yourself.
- **Discount codes (Pro).** Admin → Payments → Codes: percent or an amount off, for products, groups and courses, for everything or only some, so many times, until a day. With a subscription it counts for the first payment, or for every one if you say so. Buyers type it under “Have a code?” or follow a link that has it, and read the new price and the later one before they pay. A restricted Stripe key needs write access to Coupons for it.
- **An email about 30 days before a yearly payment (Pro),** for products and for paid groups: when, how much, and how to stop it.
- **A billing page for your members (Pro).** Settings → Billing shows what they pay for, the next payment, every payment since this update and its invoice. They can cancel there and stay until the day they paid for, or change their mind before it. Their card and address they change on Stripe's page, one click away. When a card fails, they're told right away. For that page a restricted Stripe key needs write access to Customer portal; everything else works without.
- **Sales tax and VAT (Pro).** Admin → Payments has a switch for Stripe Tax: Stripe works out the tax from the buyer's address and puts it on the invoice. It's off until you switch it on. First you say whether your prices include tax or it's added, and what Stripe charges for it is on the page. It counts for new payments; subscriptions that already run stay as they are. Test connection now also lists what your Stripe key may read.
- **Suspended members who still pay (Pro).** Suspend someone who pays for a group and the dialog says so, and offers to end those memberships with it. Leave them, and the member gets an email with a link that cancels without signing in. Payments lists suspended members who still pay. The email about a failed card has the same link.
- **Invoices for one-time payments (Pro).** Admin → Payments can have Stripe make one for courses and for groups paid once, and ask companies for their name and tax number. Both are off at first: Stripe charges for each such invoice (0.4% of the payment, at most $2). Subscriptions have invoices already.
- **One customer for each member in Stripe (Pro).** Whoever pays for a second group or a course is the same customer in your Stripe account, with one card and one set of invoices. Worth adding to your webhook in Stripe: `invoice.paid`. Without it, renewals are added to the list once a day.
- **More instructors for a course.** Its owner adds them by @handle, in the same place. They edit the lessons, answer questions and see the students; the price and deleting stay with the owner.

### Changed

- **The setup helps when your `.env` file is lost.** If it finds your community already there, it leads to the guide that gets it going again.
- **Plainer words about what's private.** Highlights, notes and posts that came by email say that the site shows them only to you. Whoever runs the server also has its database, so “only you can see this” promised a little too much.

### Fixed

- **Refunding a member of a paid group while their renewal is due (Pro)** now ends the subscription. In the hour before a renewal, and as long as their card failed, a refund of their last payment changed nothing: they stayed in and could be charged again. A refund of an older month still changes nothing.
- **"Members of a group" without a group** says what's missing in plain words. On iPhones the price in a course's settings has its space back, and on phones the "Leave group" menu isn't cut off anymore.
- **A copy of your site leaves the real one's payments alone (Pro).** With a live Stripe key at another address than before, Admin → Payments asks once: did this site move, or is it a copy? Until you've said, nothing is changed at Stripe.
- **Removing someone from a course lasts.** In a free course they could simply start it again. In a paid one they got back in by opening the page after paying once more, or by winning a dispute with their bank. Now they stay out until you let them back in, and they're told in the bell and by email. On phones the list of students shows the button without scrolling sideways.
- **When the server's disk is full, what you had stays.** Pictures, banners, covers, logos, lesson videos and files: a new one takes the old one's place only once it's saved in full. If it can't be saved, whoever uploads it reads that. Before, the old one could be gone and the new one broken. A file that never arrives, because it's too large or the disk is full, is explained too.
- **“Look again” pressed twice** says that the last look was less than a minute ago, and looks by itself when the minute is over.
- **The course builder on a phone:** the words beside a cover or a video aren’t squeezed under the button anymore.
- **A page doesn’t lose its address silently.** When an extension starts to answer at the address of one of your pages, Admin → Pages says so and lets you give the page another one.
- **Search engines can read what a knowledge base article is:** its title, its author and where it belongs. One word in what the page tells them was wrong, so they couldn't use any of it.
- **Emails for passwords and new accounts don't get lost anymore when your host takes no more emails.** Many hosts allow only so many an hour. The link then waits and goes out as soon as the host takes emails again, before digests and other notifications. Admin → Email shows since when and how many are waiting.
- **Digests aren't skipped when your host's limit is reached.** Everybody after the limit used to miss that day's email. Now they get it later.
- **One tap is enough to write on an iPhone.** Tapping the reply box, or Reply under somebody's reply, brings up the keyboard right away. Before, you often had to tap a second time. On a slow line you can start typing before the editor is there: every letter stays, and nothing jumps.
- **Pro's pages are there again beside an extension with a page of its own.** With an extension like Badges turned on, Payments, Highlights, Search, the Advanced tab under Appearance and the pages for connecting networks were gone from the admin. Nothing was lost: they're back with this version, with the settings they had.

## 0.1.0-alpha.339

### Before you update

- **This is a security update.** If people you don't know can open your site, install it soon.
- **Docker, and you have a version before 0.1.0-alpha.305?** Read “Before you update” there first: it’s about extensions you copied into `extensions/` by hand.

### New

- **Build your home page.** Admin → Pages has a finished home page for your community: change the words, the pictures and the order right on the page, then publish. Twelve blocks, some of them live, like new discussions and who's here. Visitors see it and members go straight to Discussions, unless you choose otherwise. Nothing changes until you publish one.
- **Build any page** (Pro). Event, landing, about and home pages to start from, fourteen more blocks such as a countdown, a schedule and prices, a look of their own, and dates to publish and take down. If Pro ends, your pages stay up.
- **Extensions have three more places:** beside people's names, on a card under the head of a profile, and in the main menu. Badges uses all three: a badge beside each name, a shelf on profiles and a link in the menu. When the menu has no more room, the last links go under More.
- **Look again for updates of your extensions:** a button on Admin → Extensions → Updates, so a version that's just out needn't wait. Opening Updates also looks by itself when the last look was over an hour ago, and an extension that wasn't found is looked up again after a minute. Browse knows a new version after an hour at most, not six.
- **One small menu when you select words.** Quote puts them above your reply (in a lesson it's Ask), and React opens the reactions for just those words. On a phone it's a bar at the bottom, so your phone's own handles and Copy menu stay free.
- **Highlights for readers** (Pro). Members mark words in lessons and discussions in four colors, add a private note, and find everything again under My highlights, by course or discussion, with search, print and download. The site shows them to nobody else. If you turn highlights off or Pro ends, they keep what they have. Admin → Highlights.
- **See when someone is writing a reply (Pro).** A row at the end of a discussion says who's writing, and their reply takes its place when it lands, without moving what you're reading or typing. The readers bar shows it too, and "Priya is replying to you" appears under your own reply. Nobody ever sees what's being written. Members who turned off "Show when I'm typing" don't show. It needs no extra services.

### Changed

- **“Welcome back” at the top of the discussions,** with your community's name, your tagline and how many members, groups and posts today there are. It's there for members when the discussions are the front page, as it already was with the feed.
- **The numbers at the top of the front page are counted once a minute** for everybody instead of on every visit, which matters on a big community. They count what every member can see.
- **The settings for the fediverse name only what we've tried both ways:** Mastodon. Other services that speak ActivityPub should work too, but we haven't tried them both ways yet.

### Fixed

- **Groups that guests can't open are closed to everything outside, too.** If you took “See groups and threads” away from Guests, for one group or for all: the addresses of those threads, with their titles, still stood in the sitemap that search engines read, other servers could still look up the group's name, and a shared cache in front of a site could keep pictures from its posts. The threads themselves stayed closed to visitors. Private groups and closed tags were never affected.
- **Extensions you add with `composer require` can be turned on.** What an extension needs is read from its `composer.json`, where every package says it. Until now it had to stand there a second time, and the message named the wrong file.
- **New replies arrive at the top when you sort by Newest,** where they belong. They used to be added at the bottom.
- **The readers bar leaves out people you muted or blocked,** and people who blocked you (Pro).

## 0.1.0-alpha.320

### Before you update

- **Your community's name takes the place of Forumwright's logo,** at the top left of every page, if you haven't uploaded a logo of your own. To have a logo there, add yours under Admin → Appearance.
- **Docker, and you have a version before 0.1.0-alpha.305?** Read “Before you update” there first: it’s about extensions you copied into `extensions/` by hand.

### Changed

- **At the top left stands your community, not ours.** Until you add a logo, it's the name of your community, with its first letter as a small mark in your accent color.
- **A new community has a tag from the start: General.** Every discussion needs one, so until now nobody could post on a new site, not even its owner. Rename it, or add your own beside it. Where there's no tag, whoever may make one gets a button that leads there. Bringing a forum over? Its own boards take the place of General, unless you've used it.

### Fixed

- **Push notifications (Pro) that can't be sent anymore after a lost `.env` file** show the same note under Admin → Backups, also on a site that never used the fediverse.
- **On phones the round chat button no longer covers “Post reply” and “Post discussion”.** It steps aside while one of them is under it, and the end of each page can be scrolled above it.
- **Admin → Updates** no longer calls an older version the newest one, right after a new version came out on Packagist.

## 0.1.0-alpha.311

### Before you update

- **Docker, and you have a version before 0.1.0-alpha.305?** Read “Before you update” there first: it’s about extensions you copied into `extensions/` by hand.

### Changed

- **The install stops before it starts when the database belongs to another program.** The database page says so, and asks for an empty one or a table prefix. Until now it wrote its settings and stopped in the middle, with the database's own words. An install that was cut off still goes on where it stopped.
- **The install doesn't set up a community that's already there.** Did you move the database to another server and open the install by mistake? It made a second owner and gave the community another name. Now it stops and says what's missing: the `.env` file, or the storage volume with Docker.
- **The install shows what went wrong on phones too.** The page goes to the message. It stood at the end of the form, where nobody saw it.
- **An install that's cut off at its very end can go on.** It stopped at the owner's name, which was already there.
- **Lost your `.env` file, and made a new one?** Then nothing went out to the fediverse anymore, and nobody told you. Admin → Federation and Admin → Backups say so now, with a button that makes new keys. Until now it only showed after a restore.
- **Docker: the install says why it can't use its database.** It showed an empty form.
- **Five libraries are updated,** one of them because of a security notice (eloquent-power-joins). It’s about something Forumwright doesn’t use.

## 0.1.0-alpha.305

### Before you update

- **Docker keeps the extensions you copied into `extensions/`.** Until now an update removed them, and the queue and the scheduler never had them. **If you copied any in, save them before this update,** in the folder with your `compose.yaml`: `docker compose cp app:/var/www/app/extensions ./my-extensions`, then `ls my-extensions`. The second line has to show your extension's folder. Only then go on with the update. After it, put them back with `docker compose cp ./my-extensions/. app:/var/www/app/extensions/` and `docker compose restart`. After this they stay. Did you mount a folder of your own there? Nothing changes for you.

### New

- **Install with Composer.** `composer create-project forumwright/forumwright my-site --stability=alpha` makes a new site, and `composer update forumwright/core -W` updates it: the database is backed up first and visitors see “back in a moment”. It has everything but Pro, which comes with the zip file and the Docker image. Sites from those change nothing.
- **Install extensions from the admin.** Admin → Extensions finds them on Packagist, marks which ones work with your version, and installs, updates, turns off and removes them. No command line is needed, also on hosting that forbids starting programs. Each change is tried out for you alone first; if your site stops answering with it, everything is put back, the database included. You can add places where you bought an extension, with a key. Known security problems are shown, and before a Forumwright update you see which extensions keep working. Only an owner can install, update or remove; whoever may change settings can turn them on and off.
- **A toolkit for extensions.** People who write extensions get 17 ready-made parts, such as buttons, forms, icons, tables, menus and dialogs, and a small message for "Saved". They take on your community's colors, dark mode, phones and reading direction by themselves, so an extension looks like the rest of your site. Admins find the gallery under Extensions. Developers can run `php artisan forumwright:check-look` on their own pages to find what would look out of place.
- **The editor shows itself the first time someone writes.** A little editor beside the box plays the shortcuts in about ten seconds: `##` becomes a heading, selected words bring up the bar, `-` starts a list and `/` opens the menu. Phones get their own version for the bar above the keyboard. Typing closes it, and once closed it doesn't come back on any device. Want to see it again? Type `/` and pick **Show me how**. Members who have written here before don't get it.
- **More of the fediverse and Bluesky, free for everyone.** People there can start a discussion by mentioning your community: pick a tag under Federation in the admin. It's off until you do, someone's first one waits for a moderator, one person can start three a day, and all of them together 30 an hour.
- **Edits travel both ways.** What someone corrects on Mastodon is corrected here, and what your members edit here is corrected there. An edit is checked for spam again, and one that makes a post private takes it away here.
- **Members who aren't on Bluesky can answer there too,** through the community's account with their name in front. It's off until you turn it on under Federation in the admin. Each member is asked once, someone new only after their first post was approved, and nothing goes out before they say yes. If you correct a title or an answer within five minutes, Bluesky is told once.
- **Decide who's in your group and who runs it.** Press ••• beside a name under Members: make someone a moderator or a second owner, hand the group over in one step, or remove them. When you remove someone, you can also keep them out until you allow it again; the list is under Manage. Moderators can remove plain members.
- **Hear about your groups.** People who run a group are told when someone asks to join: one line for each group, with how many wait, and it goes once all are answered. You're told when your request is answered, when you're given a role and when you're removed. Turn it on or off under Settings, Notifications, for the site and email, and for push with Pro.
- **A request to join can be taken back.**
- **Reactions show up there as one like** from the community, without anyone's name. It goes away when the last reaction does.
- **"Ha" and "Watching this" stay here.** They can be about someone's trouble, so they no longer go out as a like, on any network. A like that went to Discord or Telegram for one of them goes away the next time someone reacts to that post.
- **Answers from the fediverse follow your tags.** Where a new member of your community can't answer, such as in a tag where only staff reply, answers from other servers no longer come in either.
- **See when someone reacted.** The list of who reacted has the time beside each name: “2h”, “3d”, then the date. Point at it for the full date and time, in your own time zone.

### Changed

- **The admin's first page follows the same rules as the rest of the site.** Staff see discussions only from places they may read. Who's online is named only when that member lets them see it, and that goes for the owner too. On a member's page in the admin, staff still see when they were last active. The numbers still count everybody.
- **The Email page needs “Change the site's settings” now,** reading it too: it lists members whose email bounced. Did you give somebody “Open the admin” only? Then they don't see it anymore.
- **The admin has your site's own accent color,** the one from Appearance. Its main buttons, chosen options, switches and links are the same strong color with white words in light mode, and a lighter one with dark words in dark mode. A very pale accent is darkened there until white words read well, as on the rest of your site.
- **Notes about a member (admin):** you can only add one about somebody below your own role, like everything else on that page. You can still read the others.
- **Decide who can charge for a group or course (Pro).** Admin → Roles and permissions has "Charge for groups and courses". Admins have it at first; the site's owner always does. Without it, someone who runs a group or course can take the price off, but can't set or change one. Groups and courses that already have a price keep it and go on selling. **Did moderators or members set prices on your site?** Give their role the permission if they should go on doing so.
- **Take out someone who paid (Pro).** The list of paying members has Remove, also for "Once, for good". It's the same dialog as under Members, so you can keep them out too, and it says what becomes of their money: their payments stop, and nothing is refunded by itself; you do that in Stripe. A moderator sees that someone pays, not how much.

### Fixed

- **Admin pages load once.** On sites people can install as an app, browsers asked for each admin page twice, and messages like “Updated.” were lost in the copy nobody sees. They show up now, and the server does half the work.
- **Your own color and logo in three more places.** The Search buttons on the groups page and in the knowledge base have your accent color now, and the live preview under Appearance shows your own logo. They were blue, and it was ours.
- **Erasing an account reaches extensions that are off or removed.** What an extension kept about a member stayed behind when it wasn't running. Forumwright now remembers what each one said about members' data.
- **The sitemap has the home page, the groups and the knowledge base in it.** It began with the tags.
- **Discord and Telegram (Pro) after a restore without the old APP_KEY.** The page says that the saved token can't be read and asks for it again. Paste it, and your channels work as before. Until now the page failed, and a new token couldn't be saved.
- **Search with OpenSearch, Elasticsearch or Typesense (Pro) finds file names and addresses.** “docker-compose.yml”, “php.ini”, “my.site.com”, a path or an email address are found, and the text that has exactly that comes first (with Typesense not always for a version, like “php 8.3”). Until now many of them found nothing. After the update your index is built again once, by itself, and members can search all the while; Admin → Search shows how far it is. If your engine is too full for that, the index you have stays in use, and the page says what’s missing and when it’s tried again.
- **The only owner of a group who presses Leave is told what to do.** Before, nothing happened.
- **Two owners who step down at the same moment can't leave a group without one.**
- **Unpublishing a course no longer takes it away from its students.** Everyone who has it, bought or free, keeps it with their progress, under Courses, marked "Closed to new students". The dialog says how many people that is. Nobody else can open the course, its preview videos or its files. This counts for courses you unpublished earlier too: to take one away from someone, use **Remove access** under Students.
- **Adding a moderator to a group:** the message from a failed try goes away once it works.
- **A group nobody runs shows up in Admin.** That can happen when its only owner deletes their account.
- **People from the fediverse and Bluesky are forgotten once nothing of theirs is left here.** Their name and address stayed until now, also after “Remove all”. It happens within a day or two. Whoever follows someone here, or is followed, blocked or muted here, stays known, and so does someone a moderator said yes to, for 90 days.
- **Posts reach every server in the fediverse, also when some don't answer.** Several slow ones together could use up the time a delivery has. It was stopped then, and the servers after them never got the post. The same happened when the server restarted at the wrong moment.
- **The privacy page says what goes to the fediverse.** Your members' public posts go there from the start, and they can turn that off in their settings. The page now says so, and what your site keeps about people who write or follow from there.
- **Imports of big communities are much faster.** Adding members took most of the time: 5,000 of them now take seconds instead of about 20 minutes. Members from Flarum were quick already.
- **An import that's stopped at a bad moment always goes on.** It could bring a post twice, lose a poll's votes, or get stuck for good at a member without an email address.
- **Boards that had no color of their own get one when they come over.** They were all gray. Boards that are here already keep theirs.
- **After an import, “Tags and categories” says how many came.** For most forums it said 0.
- **Discord and Telegram (Pro): the field for the bot's token has its full height again.**
- **A mention at the end of a line counts.** “Thanks @ben”, and then a new line: Ben's name is a link now, and Ben hears about it. Until now a mention needed a space or a sign after it. That goes for the AI helper too.
- **A yes to someone from another network stays with them.** After you approved their first message, theirs show up at once, also when that discussion is deleted later. Until now they waited again. Removing something of theirs as spam, or blocking them, takes the yes back.
- **Turning charging off no longer lets people keep paying unnoticed (Pro).** It says how many subscriptions still run, and you choose: let them run or end them. Leaving a group stops the payments also after charging was turned off, and says so.
- **A refunded or disputed group payment ends access (Pro),** as it does for courses, and the subscription ends too. Win the dispute and someone who paid once is let back in. **Check your webhook in Stripe:** it needs `charge.refunded`, `charge.dispute.created` and `charge.dispute.closed`, and a restricted key needs to read charges, disputes and invoices. Admin → Payments says so when something is waiting.
- **Members are told when their paid membership changes (Pro),** in the bell and by email: when it ends, also when their card failed or it was canceled in Stripe, when they're removed, and when one more payment slipped through.
- **A refund takes away only what was paid for (Pro).** Someone who was in a group before they paid, or runs it, stays in. Someone you gave a course to, or who had it for free, keeps it. If a course came with a group they've left since and they buy it, they now get in.
- **Kept out of a group, and paid all the same (Pro)?** When their payment page was still open, nothing is charged again, they hear why, and the payment stands at the top of your list of payers, so you can refund it.
- **Search finds “the camera” on MariaDB and MySQL.** One very common word, or one of two letters, was enough to find nothing at all: “camera” worked, “the camera” or “my camera” didn’t. Sites on PostgreSQL or with a search engine weren’t affected.
- **Your own picture at the top right of the admin.** It showed two letters, also when you have one.
- **The admin doesn't ask an outside website (ui-avatars.com) for your initials anymore.** That website drew those two letters, so on every page of the admin it was told your initials and your IP address. Forumwright draws them itself now, and nothing in the admin comes from another website.
- **Someone who answers from Mastodon isn't counted as a member anymore.** The home page counted them and showed them among the newest, and they came up when you looked for someone to message, who would never have read it. The admin's Members list has only your own members now; pick **Other networks** under From to see the others. They get no emails either: we would have written to an address that doesn't exist. What they answered, and their page with it, stays as it was.

## 0.1.0-alpha.251

### Security

- **A gap with rights in the course pages is closed.** All versions before this one are affected. Can other people make courses on your site? Then look through **Students** in each course for anybody who shouldn't be there.

### New

- **Every admin page starts with how things stand.** One band at the top, the same size on every page: what's on, what needs you, a few numbers from your own community and the page's main button. It reads well in light and dark, on a phone and right to left. Extensions can use it for their own pages.
- **An AI helper that answers new questions from your own guides.** It's off until you switch it on in Admin → AI helper, and you pick the tags it answers in. It reads new posts there and replies with links to the guides it used. When it isn't sure, it asks for one detail or brings in a person. At first your staff approve each answer; you can let it post by itself later. Its replies are marked as AI, and members can keep their own posts out of it. You need your own key from an AI company: Anthropic (Claude), OpenAI, Google or Mistral. They bill you directly, and new posts in those tags are sent to them, with members' names, email addresses and passwords taken out as far as we can recognize them. The page shows what an answer costs about. In our own test it was about 2 cents. You set the most it may cost per month, and it stops before it goes over.
- **Change a post's pictures when you edit it.** Drag them into another order, or use the arrows, take one off, or add more, up to four. A mark says which ones the list shows, so the one you want is really seen there. Nothing happens before you save. You can set the order while writing a new post too.
- **Go from picture to picture.** Open one in a discussion and move through all the others on the page, from the post and its replies: with the arrows, the arrow keys or a swipe. You see who posted each one, and a link takes you to that post or reply. On a computer there's a row of small pictures too. Your phone's Back button closes the viewer.
- **Discord and Telegram feel live (Pro).** Where a queue worker runs, what's written here goes out within seconds. Where the scheduler runs all the time (Docker, `schedule:work`), answers from Discord come in within seconds while people talk. With a cron line everything stays once a minute, as light as before. Admin → Networks says which one your site has.
- **Discord (Pro): when the bot can't see a channel, the page says which permission is missing.**
- **Moderators see what waits for them.** A number on your picture at the top says how many things wait in Moderation, and a discussion with replies nobody has approved yet says so at the top, for those who may approve them: "1 reply from Discord waits for you". Both follow without reloading the page.
- **Your notifications open right under the bell.** Mark one as read, or all of them with the check mark at the top. Delete the ones you're done with: Undo is there for seven seconds, and Delete all asks first. On a phone the list slides up from the bottom. The full page has the same buttons.
- **Looking at your notifications no longer marks them as read.** The number on the bell goes down when you open one, mark it as read or delete it. Emails leave out what you've already seen in the list.

### Changed

- **A post with more pictures than its card shows says so:** “+1” on the last one.
- The footer's “Powered by Forumwright” leads to the support community now, and whoever may open the admin sees the version beside it. Nobody else can read the exact version anymore, also not on `/nodeinfo`: it told which sites still miss a security update.
- **Change the direction right in Admin → Networks (Pro).** Click "Both ways" beside Discord or Telegram and pick "Only out" or "Only in", for all its channels or, in the opened row, for one. Each choice says what it does. A network's own page has the same buttons, with a name over every field.
- **A name inside a quote doesn't notify anyone,** and doesn't call the AI helper. It's still a link, and whoever wrote those words told them already. A name you type outside the quote works as before, and so do replies.
- **Change a discussion's tags.** Edit has them now: a new main tag, other extra ones, and the prefixes that go with them. Authors can pick the tags they may start a discussion in. Moderators can do it for others. If others have answered in a tag guests can't read, only a moderator can move the discussion.
- **No more underlines when you point at titles, names and rows.** They change to your site's color instead. Links inside a sentence are always underlined now, so they can be told apart without color.
- **Delete a tag that's in use.** Admin → Tags asks where its discussions go. They move in the background, a few at a time, and the tag goes away when it's empty. If the new tag is closed to guests, copies on other networks are taken back. When the AI helper answers there, the question says so.

### Fixed

- **People on Mastodon who follow your community or a group see its new discussions now.** They got nothing until now, on GoToSocial neither: both look for a plain boost, and we only sent the kind that Lemmy reads. It works for discussions from this update on. Nobody has to do anything, and older ones aren't sent again. Following a single member always worked. Tried with a real Mastodon and a real GoToSocial.
- **“Also goes to” looks right again when you start a discussion.** With Discord, Bluesky or another network connected, picking a tag showed bare checkboxes and loose check marks under the text.
- **Deleting your own discussion takes its title too.** Only the text went; the title stayed on the page, in its address and in link previews. Now the title, pictures, poll and reactions go as well, and the pictures of a deleted reply. What members deleted before is cleaned up in the background after the update.
- **Courses on MariaDB 10.6 to 10.9: lessons that open some days after joining open now.** There, the day a student joined moved to today with every visit, so those lessons never opened. The update puts each day right.
- **Search works on SQLite.** It answered with “Server Error” there, in the knowledge base too, and the AI helper couldn't read anything. Now it finds the same as on the other databases. The installer says what SQLite is good for, and how to move to another database later.
- **Admin → Networks: the roads end at each network.** On a wide screen they started beside your site and ran on under the networks' names.
- **Discord and Telegram (Pro): opening a channel again starts from now.** After you switched it from "Only out" back to "Both ways", or disconnected a network and connected it again, everything people had written there in between came in at once. After an outage nobody chose, your site still catches up.
- **Discord (Pro): what's edited or deleted there follows here while a channel is "Only out" too.** Many deletions at once still wait for your answer.
- **Discord and Telegram (Pro): two tags in one channel each keep their own direction.** Answers came into both when one of them was open.
- **Discord (Pro): connecting again after a disconnect works with the channels you had.** The test said "This channel isn't connected any more."
- **Discord (Pro): a discussion from Discord that you deleted for good isn't looked at there anymore.** Your site kept reading its thread for as long as people wrote in it.
- **Discord and Telegram (Pro): a settings page left open in another tab doesn't undo your changes.** Every change there saved the whole list as that tab still had it.
- **Discord and Telegram (Pro): you pick which channel the test uses.** It always took the first one. The page now also says when everyone there will see the test.
- **Admin → Roles gives the role you're editing its room back.** The form was squeezed into a narrow column beside empty space, and lists on the member page and in the access checker were in a typewriter font.
- **Admin → Networks opens a network only when you click it.** Discord was open by itself every time.
- **Photos from a phone are the right way up.** Ones taken upright could be posted lying on their side. Photos already posted stay as they are: add them again to turn them.
- **Knowledge base: a long list of articles beside the one you're reading** looked cut off at the bottom. It now fades where there's more, keeps its heading in place, and opens at the article you're on.
- **Admin: Enable and Switch off for extensions, and Use, Export and Delete for saved themes, work again.** Pressing them did nothing.
- **`FW_TRUSTED_PROXIES` in `.env` works.** It was ignored, so behind Cloudflare every visitor could count as one person, and somebody's wrong passwords could lock out everyone. Give the addresses of your proxies, or the word `cloudflare`. The admin's first page names anything in it that can't be used. Docker: also put the new `compose.yaml` in place.

## 0.1.0-alpha.207

### Fixed

- **Links in emails always use your site’s own address**, the `APP_URL` in `.env`, also when your site can be reached under several names. The admin’s first page tells you when you’re on a different address from that one: check it after this update. Links in emails you already sent keep working. The same goes for what search engines, feed readers and other networks get.

## 0.1.0-alpha.206

### New

- **Certificates for your courses (Pro).** Open a course's builder and pick Certificate: choose a layout and a color, sign it, add your logo, and everyone who finishes is given one with their name on it. They can download it as a PDF, share it and show it on their profile, and anyone can check it's real by its number. Members who finished before can fetch theirs from the course's page. Certificates already given never change, and keep working even without Pro.

### Fixed

- **A lesson that isn't open yet can't be marked as done.** The button was hidden, but a direct request still counted, so a course could be finished early.
- Updating by hand: `php artisan migrate` clears the pages the version before had prepared, so discussions don't show "Server Error" afterwards.
- **A brand-new site could answer "Server Error" on every page** when several people or bots opened it at the same moment, before the setup: its settings file (`.env`) came out broken. It's now written in one go. Is a site you haven't set up yet stuck like this? Delete its `.env` file and reload the page.
- **Docker: Admin → Updates knows its version.** It said "This copy: development" and kept offering the version you already had.

## 0.1.0-alpha.201

This update closes several security holes: in imports, in the admin, and in places members can reach. Please update soon.

### Check after the update

- **Imported a forum before?** Look at the tags the dashboard lists, and at who has the Moderator and Admin roles.
- **Did someone edit a long imported post** (over about 3,000 words)? Its end may be gone. Your old forum or an earlier backup still has it.
- **An import that stopped halfway?** Open Admin → Import and press **Carry on**.
- **Deleted or moved a closed tag that had tags inside, or have tags three levels deep?** Check who can see those in Admin → Tags.
- **Added a role and then saved a staff-only tag?** Check who can see it.
- **Does an extension set its own rules for a role in a staff-only tag?** This update resets those; set them again.
- **Gave a role "Open the admin"?** Decide under Roles whether it may also "Change the site's settings".
- **Took "Edit and delete their own posts" or "Report posts to moderators" away from a role?** That counts from now on.
- **Does your community talk with the fediverse?** Look through the answers from other servers, and remove any that weren't meant for everyone.
- **Did someone else give you your SVG logo?** Upload it again, so it's cleaned.
- **Ever thought somebody else had your password?** Change it now: that signs out every other device.

### Before you update

- During this update a visitor may see an error page for a moment. Reloading a little later is enough. Later updates show the maintenance page all the way through.
- **Very big communities on 0.1.0-alpha.120 to alpha.124:** if your host cuts off slow pages, the one-click update may put your old version back while it prepares the database. Nothing is lost, and your site keeps working. If that happens, update by hand with the steps in the install guide. This version fixes it for every update after.
- Members who had already turned off sharing have their earlier posts taken back from other servers in the first hour after the update. They weren't shown the new warning about this, so you may want to tell them first.
- **The update page says "Call to undefined function set_time_limit()", or a backup says "Undefined array key 0"?** Update by hand once, with the steps in the install guide. After that, one click works.
- **Did you pick a font** under Appearance or in the theme editor? It wasn't loaded until now, so your site's text changes with this update.

### Security

- **An import keeps private areas private.** Until now, tags, forums, categories and spaces that guests couldn't read on your old community came over open to everyone, from Flarum, phpBB, XenForo, Discourse and Circle alike. Now only admins see them at first, and you decide who else may. The import page names them before it starts, and at the end each has a button to let moderators in too. If the old community doesn't clearly say that guests can read an area, it counts as private. Discussions that an earlier import left open close when you run it again; the page says how many first. **Did you import with an earlier version?** After the update, the dashboard lists the tags to check. Nothing changes on your site by itself; if you run the import again first, it moves what was private into tags only admins can see.
- **Moderators of one forum don't become moderators of your whole site.** An import from XenForo or Circle gave everyone who looked after one forum or space there the Moderator role here, and XenForo admins with a few permissions the Admin role. Now only those who had it for the whole community get it, and the import page names the others. **Did you import from one of these before?** Look through the members with these roles under Roles. The import doesn't take a role away.
- **A tag can be for admins only.** The new choice is beside Staff in a tag's permissions. Reports about posts in it go to admins only as well.
- **Reports no longer show the wrong private message.** For a report on a post or a reply, Admin → Reports showed moderators the start of a private message that happened to have the same number, or said "The message is gone." It shows the reported post now, with a link to it.
- **Nobody else can finish your setup.** A new site first asks for a code that only you can see, in your site's `storage` folder. Until now, whoever opened the address first could finish the setup and become the owner. The one-line install shows an address with the code in it.
- **Forumwright tells you when strangers can open your files.** On some hosts a domain points at the main folder, and anyone could read your settings and database password. The setup checks it, and your site asks itself once a week: you see it under Your site in the admin, with what to do.
- **A new password signs out every other device.** You get an email about it too, with what to do if it wasn't you. New under Settings → Email and password: change your password while you're signed in. When this update is in, change yours if you ever thought somebody else had it.
- **A password from your old forum stops working when you choose a new one.**
- **Nobody can keep guessing one account's password.** After 20 wrong ones in 15 minutes that account waits, from whatever address they come. A browser you signed in with before has a count of its own, so a stranger can't lock you out. No email on your site? `php artisan forumwright:reset-link you@example.com` shows a link to choose a new password.
- **Signing in asks for your authenticator code.** If you set up an authenticator app for the admin, the site's own sign-in page asks for its code too, or for one of your recovery codes. "Keep me signed in" works as before. Lost both? See "I lost my authenticator app" in the install guide.
- **Opening the admin and changing the site's settings are two permissions now.** The Admin role keeps both. If you gave another role "Open the admin", it no longer opens the settings pages until you also allow "Change the site's settings" under Roles. Updates, like Backups, are the owner's. Nobody but an owner can give others what they can't do themselves: not by allowing it, by lifting a Never, by handing out a role that can, or by opening a tag that's closed to them. Changing a member's email address and managing other people's groups need "Change the site's settings" too.
- **Tags inside a closed tag stay closed when that tag goes.** Deleting it, moving one out of it, or having tags three levels deep, as imported forums do, could open them to everyone. They now keep who can see them, start discussions and reply until you choose something else. Did you ever delete or move a staff-only or members-only tag that had tags inside, or import a forum with areas three levels deep? Check who can see those in Admin → Tags.
- **Titles in closed places stay there.** The Muted page under Settings could show a member the title or name of something they can't open: a discussion in a staff-only tag or a private group, one waiting for approval or hidden, or the tag or group itself. So could reporting a discussion, a course lesson that isn't out yet, notifications, and answers sent by email that wait for a yes. All of them check again each time now. What you muted and can't open anymore stays in the list without its name, so you can still unmute it. There's nothing to repair: just update. We can't tell whether anyone saw such a title.
- **A tag's feed shows only what visitors can read.** A discussion in a closed tag that also carried an open tag as an extra was in that open tag's feed, with its title and first lines.
- **Letting a member's role run out sooner counts as taking it away.** Only people who may take a role away can shorten it, and the last owner's role can't end by itself.
- **"Edit and delete their own posts" and "Report posts to moderators" count now.** Those two did nothing: whatever you set under Roles, everyone could. If you once took one away from a role, it takes effect with this update. Private messages and profiles can always be reported.
- **Import and Payments are the owner's.** Other admins no longer see them. A saved import password is only used for the server, database and login it was saved for.
- **Private files stay private.** Upload fields in the admin accept only new files, or the picture that's saved already. Files that aren't meant for the web, such as backups, have no web address, and new backups get names nobody can guess.
- **Erasing an account erases all of it.** A member's own words, details, files, sign-ins, devices and settings go, and so does what moderators wrote about them. Their paid memberships are canceled in Stripe, and that is tried again until Stripe confirms it. Settings → Your data says what goes and what stays before anyone presses the button. If they own a group, its longest-serving moderator takes over and is told.
- **Private answers from the fediverse stay private.** When someone on Mastodon or another server answered a discussion for their followers only, or only for the people they mentioned, everyone could read it here. Now only answers meant for everyone come in; the others are never saved. We can't tell which of the answers you already have were private, because that wasn't kept. If your community talks with the fediverse, look through the answers from other servers and remove any that weren't meant for everyone.
- **Push notifications are only sent to public addresses** (Pro).
- **One bad post can't stop an import.** A post made to use up the server's memory is converted like any other now, and one whose formatting really can't be read comes over as plain text. The import page lists those.
- **A site never opens on half a database.** If an update failed and the database then couldn't be put back in full (a full disk, or a host that stopped it), the site opened anyway and the page said all was well. It now stays closed, names the backup everything is in, and tries again from it. The same goes for a restore you start yourself. Nothing opens it by mistake meanwhile, and its page has a “Try again now” button.
- **Losing the moderator permission closes staff-only tags at once.** A role that could no longer moderate posts could still read and post in staff-only tags until each tag was saved again. Tags follow the role right away now, and this update puts right any that were left behind. If an extension added its own rules for a role to a staff-only tag, this update resets those.
- **Staff-only tags stay staff-only.** After you added a role, a staff-only tag showed as "Members" in the admin, and saving it opened it to members. If you added a role and then saved a staff-only tag, check who can see it in Admin → Tags.
- **Uploaded logos and custom CSS are cleaned.** An SVG logo keeps only its drawing. Logos you uploaded before stay as they are: upload an SVG again if someone else gave it to you. Custom CSS can't bring in other stylesheets.

### New

- **A knowledge base.** Write articles with numbered steps, notes, warnings, tables, colored code, and a second picture for dark mode. Group them in sections, and choose who can read each one: everyone, members, staff or admins. Drafts save themselves, earlier versions can be put back, and readers say whether an article helped. Search finds articles too, above the posts, and each person only finds what they may read. It's under Knowledge base in the admin, and people see it once you publish something.
- **Pro: Discord and Telegram.** Connect your own bot under Networks in the admin and pick which tag goes to which channel or group. New public discussions go there under the member's name, and what people answer there comes back, marked with where it's from. Edits and removals follow both ways. Each member is asked first: nothing of theirs goes there until they say yes. A moderator can check someone's first message, block them, or remove everything they wrote.
- **Search has filters.** Narrow results by tag, by who wrote it and by date. On a phone they open under the tabs. Results show who wrote each one and how many replies it has.
- **Pro: bring your own search engine.** Connect OpenSearch, Elasticsearch or Typesense under Search in the admin. Members get results as they type, typing mistakes are put right, and they can filter by group and by answered questions. The page tests the connection, builds the index in short runs from the one-minute cron job, and shows how it's doing. If the engine stops answering, search goes back to the database by itself, and the cron job turns the engine on again once it answers. If your cron job has stopped, search stays on the database for up to a day after such a failure: everything is still found, but typing mistakes aren't put right. From the command line, `php artisan forumwright:search-engine` connects one, says how it's doing, and goes back to the database. The engine gets a copy of every post and reply, private groups included, so only the owner can connect one. Private messages are never sent.
- **Tags inside tags are easy to find.** A tag's page lists the tags directly inside it, and its path leads back up, however deep they go. The page and the number beside a tag include everything below it. When you choose a tag, on a phone or for a new discussion, it says which tag it's inside.
- **Reactions, and they're alive.** Hover or press React on a post or a reply and eight little characters stand ready: they watch your pointer, and the one you pick jumps into the post. One reaction each, changed or taken back any time.
  - **A big one a day.** Hold a reaction until the ring closes, then let go.
  - **React to exact words.** Select a few words in a post and react to just those. Others can join in, and when the author edits those words away, the reactions on them go too.
  - **On a phone,** press React, slide, and let go. By keyboard: Enter, the arrows, Enter, and hold Enter for a big one. If your device asks for less motion, everything stays still.
  - Rest on a number to see who. The author gets one notification for all of them, with its own switch in the notification settings.
  - Upvotes stay beside them: upvotes say what's useful and decide the order, reactions say how it felt.
  - Admin → Reactions picks which ones your members get (up to 8), and turns the big ones, the exact words, or all of it off.
- **Everything is in the popup when you select text.** Turn a line into a heading, a list, a checklist, a quote or code, add underline, and type a link right there. On phones and tablets it sits above the keyboard.
- **Checklists.** Lines with a box you can tick, in posts, replies and lessons. Type `/check` or use the popup.
- **Highlighting (Pro).** A marker in yellow, green, blue and pink. The colors stay readable in light, dark and your own theme. If Pro ends, everything already highlighted stays.
- **Reply by email.** Members answer a notification from their inbox, and it's in the discussion, under the reply it answers, with their pictures and without the quoted text. Turn it on in Admin → Email → By email: any mailbox (IMAP), Postmark, Mailgun, Amazon SES or Mailwright, and a test shows whether replies arrive. Email goes up at once only when it really came from the member's own address. Anything else waits, and the member says whether it was them. Postmark, Mailgun and Amazon SES are new here: some replies may wait for a yes even when all is well, so tell us if yours do. Each discussion gets its own email, and a mail app keeps them in one conversation.
- **Start a discussion by email (Pro).** Write to the community's address, or to a tag's own. With a mailbox, it goes up at once when your mail server checks DMARC and the sender passes; otherwise the member confirms it first.
- **Set up email in the admin.** Admin → Email, for the owner: pick your web host's mail, Postmark, Mailgun, Amazon SES or Mailwright, and send yourself a test that shows every step, with a plain reason when one fails. It looks up SPF, DKIM and DMARC on your domain and gives you the exact record to add. The installer has the same step, and you can skip it. A site that is set up in `.env` keeps working as it is.
- **Emails stop going to addresses that don't exist.** We learn it from your mail server or from the sending service's bounce reports. The member is asked for a new address, and you can write to them again with one click. People who mark an email as spam stop getting digests and notifications, and still get password emails. Admin → Email shows what was sent, what bounced and who was stopped.
- **Members can change their email.** Settings → Email, with their password, and a link to the new address before anything changes. The old address is told. An owner or admin can change it for someone who can't sign in any more.
- **Posts that stop being public are taken back.** When someone turns off sharing, deletes a post or their account, or a group goes private, the servers that got a copy are asked to delete it.

### Faster

- **Big communities open quickly.** With 10,000 members and a million posts and replies, the front page, the feed, profiles, search and the moderation queue took from half a second to over a minute. Pages now take about a tenth of a second, and search under half a second. The update prepares your posts for this once: seconds on most sites, a minute or two on a very big one.
- **Notification emails go out in short batches,** so a thousand digests due at the same moment no longer hold up everything else on shared hosting. Whoever has waited longest goes first, so everyone gets theirs even when mail is slow.

### Fixed

- **Imports started in the admin run to the end.** One that needed more than about 40 seconds stopped there, while the page kept saying it was running. If yours did, open Admin → Import after the update and press **Carry on**: it goes on where it stopped and brings nothing twice.
- **Very long posts come over too.** On MySQL and MariaDB, one post over 64 KB stopped an import for good. They now come over in full; the longest ones as plain text, and the import page lists those. Their authors can edit them too.
- **Editing a long imported post no longer cuts it.** The editor cut a post at 20,000 characters (about 3,000 words) when it opened. So if someone edited and saved a longer imported post, everything after that may be gone. The old forum still has the full text, and so does a backup from before that edit. Posts nobody edited are whole.
- A tag three levels deep, as an imported forum can have, can be edited in the admin again.
- The path above a discussion and the search results no longer name a tag that's closed to you.
- The tag card beside a discussion says what the tag is about. The number it had counted closed discussions too.
- **A backup that was cut off while you copied it** no longer breaks Admin → Backups, the nightly backup's clean-up or the last step of an update. It's in the list with its name, and says that it can't be opened. One your browser renamed, like "… (1).zip", says which name it needs.
- **Restored a backup without the old site's `APP_KEY`?** Admin → Backups now shows how to put the old key beside the new one, so everything can be read again and nobody is locked out, and what's left to do if you don't have it; it stays there until that's done. A button there makes new keys for the fediverse and push notifications once the old one is gone for good. Until then nothing breaks: a member's account can always be erased, other servers still find your members, and the notification settings open.
- **Moved your site and nobody gets in?** Without the old site's `APP_KEY`, authenticator codes can't be checked, and signing in showed an error page. Now it says what to do, `php artisan forumwright:reset-authenticator you@example.com` works then too, and Admin → Backups tells you to copy the key before you need it.
- **The ··· menu of a short discussion shows all of its entries.** The end of it was cut off, with Report and Delete in it.
- **"Open member" in Moderation opens the member** instead of a "not found" page.
- **On Docker, the Updates page no longer promises a backup and an undo** that Docker updates don't have.
- **The import page opens after an import.** It showed an error as long as imported members hadn't signed in yet, so nobody could invite them or run it again.
- **Long names and descriptions no longer stop an import.** A category with a description over 255 characters, or a name over 60, ended it.
- **Docker: starting or updating the containers together no longer makes one of them fail.** Each keeps its compiled pages to itself; they used to share one folder and could delete each other's.
- **Suspended members read why.** The reason you give when suspending someone now shows when they try to sign in, as its field always said.
- **No Join button while sign-ups are closed.** It led to an error page. The sign-up page now says so in plain words.
- **A new site says which folder it can't write to.** It was an empty error page.
- **Backups, digests and clean-ups run on every host.** When your host runs cron jobs every 5 or 15 minutes only, most daily and hourly tasks were skipped. A missed one now runs at the next turn, once. The admin shows the whole line to add, with your site's folder in it.
- **The setup tells MySQL and MariaDB apart by itself.** Picking the wrong one stopped it at the last step, with half of the tables made.
- **The setup says when MySQL can't be used** because `pdo_mysql` is off, and the one-line install also shows your server's number, for when its name doesn't open.
- **The admin shows the version you really have.** It said 0.2.0-alpha.
- **Runs on PHP 8.3 again.** The download said it needs PHP 8.3 or newer, but stopped with an error on anything older than 8.4.1. It runs on 8.3 now, and every change is tested there. If a server's PHP is too old, the site says so on a plain page, and so do scheduled tasks, instead of showing an error.
- **A member's download is complete.** It now has everything the site keeps about them: privacy settings, roles, sign-ins, connections, groups, courses, reactions, notifications, polls, reports they sent, what went to other networks, their cover and certificate pictures, and (Pro) what they paid for. A README says what's in each file, what isn't and why. A member with many thousands of posts no longer needs hundreds of megabytes of memory.
- **An erased member's @handle isn't given to someone else**, so old mentions never point at a stranger. The owner can free one under Admin → Members. This starts with accounts erased after this update.
- Extensions: say where your tables are in the member's download (`inDownload` / `notInDownload` in `Extend\PersonalData`) and add your file with the `ExportingAccount` event.
- **The fonts you pick are the fonts people see.** A font chosen in Admin → Appearance, or in the theme editor (Pro), was never loaded, so visitors got their device's own. Pages now load the chosen fonts from your own site, with Polish, Turkish, Vietnamese, Russian and Greek letters where the font has them; the admin says where it doesn't. If you picked Editorial, Friendly or a font in the theme editor, your site's text changes with this update. If you never did, nothing changes: the default is each device's own font, now called that, and Instrument Sans is a choice of its own.
- **Updates in the browser finish on big communities.** Many hosts give up on a page that says nothing for a minute. The last step now keeps the connection awake while the database is brought up to date, and if the host gives up anyway, the update page waits for it to finish. A database update that's cut off can simply be run again.
- **Updates and backups work on hosts that switch off `set_time_limit`.** The page stopped with "Call to undefined function set_time_limit()". If you see that message, update by hand once; after that, one click works.
- **A picture missing from the build no longer stops a page.** If you update by hand and `public/build` is still the old one, pages with reactions show without the pictures instead of an error. Replace `public/build` together with the code.
- **A backup of a site with extensions can be restored,** also when an extension's files are gone.
- **Restoring a backup from an older version brings its database up to date.** It used to stay as old as the backup, and pages that needed the newer one failed.
- **After a restore, Admin → Backups says so.** A restore signs you out, so its message was never seen. It also tells you when a backup from another server still needs that server's `APP_KEY`.
- **Paying again for a group never leaves two subscriptions running** (Pro). The one before is ended in Stripe, even when Stripe was down when the member left. Admin → Payments shows any that are still being canceled. An old payment page no longer lets anyone back in.
- **Undo gives you a working site again.** After undoing an update, pages could stay on "Server Error", because the previous version kept using pages the newer one had prepared. This can happen in every version up to 0.1.0-alpha.124, and then nobody can sign in either. They're made again now. Did it happen to you? Delete everything inside `storage/framework/views` (not the folder itself) and wait two minutes. Nothing of yours is in there.
- **An update or undo that's cut off halfway leaves your site whole.** If the disk fills up, a file can't be moved or the server stops PHP, the old files go back in place before the site opens again. If that can't be done either, the site stays closed, and the update's page goes on from there when you reload it. A new update can't start before the last one is finished.
- **Updates work on hosts whose disk has no file locks.** There, the update page would have said "already at work" forever.
- **Visitors see the maintenance page all through an update or an undo.** On hosts that keep PHP's old code in memory, they could get an error page for a moment.
- **A failed first step no longer leaves your site in maintenance.** Maintenance starts only when the files are swapped.
- **A notification keeps the time it happened.** Opening your notifications, or getting them by email, changed the time on all of them to that moment.
- **The sitemap works for any size of community.** A very big one ran out of memory on small hosting. It now comes in parts, and lists every public discussion instead of the newest 50,000.
- **Backups work when your database user can see other databases.** On MySQL and MariaDB the backup stopped with "Undefined array key 0", and so did one-click updates, which make a backup first. Nothing was changed or lost. If you're on 0.1.0-alpha.120 and see that message, update by hand once, or give your site a database user of its own.
- **Using the site a lot no longer locks you out of your settings.** Votes, live updates and searches counted toward the limit on changing your email address, downloading your data or erasing your account, so those could answer "Too many requests" for a minute.
- **Right-to-left sites:** the / menu and the list of people to mention open at your cursor.
- **The number on Messages sits on its icon,** like the one on the bell. In dark mode both are easier to read.
- **Small phones:** the header no longer runs past the edge of a 360-pixel screen when you're signed in.
- **The settings tabs no longer cut off the first one,** and all settings pages are the same width.
- **One-click updates finish.** The last step was turned away by the site's own maintenance page, so an update put the old version back. On many hosts PHP also kept running the old version for a while after the files were changed. Both are fixed, also for sites updating from an earlier version. If an update does fail, the site you had keeps working.
- **The plain-text half of emails reads well.** It showed stars, backslashes and brackets in mail apps that don't show HTML.
- **A picture that's too large for your server's memory is refused.** It used to end in an error page.
- **Approved posts now reach people.** When a moderator approves a post or reply that was waiting, everyone it mentions or answers is told, it appears on open pages, its links get previews, and it goes out to the fediverse and Bluesky if its author shares there. It is dated when it was approved, so it isn't buried under what was posted while it waited. Posts approved before this update stay as they are, and nobody is told about them now.
- **The timeline on a profile is readable for any career.** Long stretches with nothing in them fold into a short break, so a current job is no longer a sliver at the edge. Names that don't fit in a bar sit beside it, and the years line up with the bars.
- **A reply waiting for a moderator no longer moves its discussion up.** It isn't counted in the number of replies either, until it's approved. One that is turned down never counts, and leaves no "removed" note behind for readers.
- **Moderators only see and decide what they're trusted with.** Someone who may only moderate members could also keep or remove posts, and read held posts and reported private messages, in the moderation queue. Posts, replies and messages now need "Approve, hide and move posts"; members and reported profiles need "Approve, warn and suspend members". The queue can no longer be used to suspend someone who isn't waiting for approval or who ranks above the moderator.
- **A moderator who is blocked in a tag or group no longer sees what's reported or waiting there.** That goes for the moderation queue, its number, past decisions and Admin → Reports.
- **The moderation queue opens again when someone is waiting for approval.** It showed an error page as soon as a new member was in it.
- **Reported profiles can be closed in the moderation queue.** They showed as gone, without a way to decide on them.
- **A stopped background worker no longer holds everything up for a day.** When a host ends it the hard way, the next one starts within 15 minutes. The same goes for email digests and the other regular jobs: they're back within minutes, or a couple of hours for the nightly clean-ups. Jobs that take long are never done twice.
- **The typing dots move on the Messages page too.**
