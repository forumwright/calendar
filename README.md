<h1 align="center"><img src="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/calendar.svg" alt="" width="112" height="112"><br>Calendar for Forumwright</h1>

<p align="center"><strong>What your community is up to, and who's coming.</strong><br>Events for everybody or for one group. Each person sees them in their own time.</p>

<p align="center"><a href="https://forumwright.com">Forumwright</a> · <a href="https://community.forumwright.com">Our community</a> · <a href="CHANGELOG.md">What changed</a> · <a href="https://community.forumwright.com/t/extensions">Help</a></p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/month-dark.webp"><img src="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/month.webp" alt="A month in the calendar: what's on right now and what's next for you on top, and below it every event in the color of its category" width="860"></picture></p>

## What you get

- **An event from one sentence.** Write "Pizza night Friday 7 PM, every other week", check what it understood, and it's on the calendar. Or pull over a free evening in the week.
- **Month, week, day, list and year**, on the phone too.
- **Going, Maybe or Can't go.** With a limit if you need one, guests people bring, and a waiting list that moves up by itself.
- **Events that repeat**, for as long as you like. Move or cancel a single date, or that one and all later ones. What's canceled can come back.
- **Everybody's own time.** When the clocks change in one country and not in another, the event says so.
- **Several hosts for one event.** Each of them can change it, look after the list and write to everyone who's going.
- **Events for one group**, seen only by the people in it. Each group has a tab with what it's planning.
- **Reminders that come on time**, in the bell and by email. With Forumwright Pro as a push, too.
- **People talk before, and show pictures after.** Both are in the event's discussion, and gather on its page.
- **In people's own calendar.** Apple, Google and Outlook can follow along, and a moved event moves there too.
- **On your homepage.** A block for the page builder shows what's coming up, as cards or as a list: everything, some categories, or one group.
- **A picture for every event.** Eight drawings in the color of the category, or one you bring.

## One event

When it is, where, who runs it, and whether there's still a place. The link to an online event shows only to people who are going. An exact address can too, for when you meet at somebody's home.

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/event-dark.webp"><img src="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/event.webp" alt="One event: a drawing across the top, when and where it is, who runs it, and beside it how many are going and the buttons Going, Maybe and Can't go" width="860"></picture></p>

## Made in a minute

The sentence never decides alone. When it isn't sure whether 7 is in the morning or in the evening, or whether 5/6 is in May or in June, it asks with two buttons. It reads English for now. In other languages you pick the day and the time below it.

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/make-dark.webp"><img src="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/make.webp" alt="A new event: the sentence “Pizza night Friday 7 PM, every other week”, and below it what it understood: the day, the time and how often" width="860"></picture></p>

## On your homepage

In the page builder, add **Calendar** and pick what it shows: everything, some categories, or one group. As cards or as a list, and more than once on a page if you like. Everybody sees only what they'd see on the calendar, in their own time.

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/home-dark.webp"><img src="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/home.webp" alt="A homepage with the calendar on it twice: three events as cards with their drawings, one of them happening now, and below them the next three lessons as a list" width="860"></picture></p>

## On the phone, in the dark

<p align="center"><img src="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/phones.webp" alt="Three phones in dark mode: the month, one event, and the list of what's coming up" width="860"></p>

## In the bell and by email

Whoever says Going is reminded a day and an hour before. Each member can pick other times, for all events or for a single one, or none at all. When an event is moved or canceled, everybody who's going hears about it.

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/told-dark.webp"><img src="https://raw.githubusercontent.com/forumwright/calendar/main/.github/pictures/told.webp" alt="The bell with a reminder and a change, and the email that reminds you of an event, with its picture" width="860"></picture></p>

## Install

Calendar needs Forumwright 0.1.1-beta or newer. In your site, open **Admin → Extensions → Browse**, look for **Calendar** and install it. Or on the command line, in Forumwright's folder:

```bash
composer require forumwright/calendar
```

Then turn it on under **Admin → Extensions**. The first page of its settings helps you pick your categories, and brings in events from another calendar if you have a file from it (.ics).

Calendar needs Forumwright's scheduled task, the cron job from the installation. Without it nobody is reminded of anything.

Members find it at `/calendar`, or in the menu.

## Who may do what

At first, only your team adds events. With one click in the calendar's settings, members can suggest them, or add them right away. In a group, whoever runs it adds its events, and can let everybody in it do the same.

The details are under **Admin → Roles and permissions**:

- **Add events to the calendar:** for everybody to see, right away.
- **Suggest events for the calendar:** they wait until your team has said yes.
- **Change and cancel everybody's events:** also saying yes or no to what members suggest.
- **Set up the calendar:** categories, settings, and bringing in a file.

You also decide whether guests can open the calendar, and who reads the names of the people who are coming. Guests of your site only ever see how many there are.

## Search engines and other crawlers

People can find your events' own pages in search engines. The month, week, day, list and year pages are left out, because there would be one for every day there is: Calendar adds them to your site's `robots.txt`. If you have a file of your own at `public/robots.txt`, your web server answers with that one, and the lines have to go in there.

Some crawlers don't mind `robots.txt` and follow "next week" forever. So for everybody who isn't signed in, the calendar begins with your first event and ends with your last one. An event that repeats without an end counts for a year. Members can go as far ahead as they like.

## What it keeps about members

The events they run, what they answered and for how many people, whom a host added, when they want to be reminded, whom they thanked, and the secret address of their own calendar if they made one.

Members find it in their own download, in the folder `calendar`. That address is the one thing it leaves out: whoever has the file could read along. When an account is erased, its answers, reminders and address go. Events stay with their other hosts. If there's no other host, your team is asked to look after them.

Nothing is sent to other sites, and nothing is loaded from them. The buttons for Google and Outlook lead there when somebody presses them.

## Its files

Pictures people bring for their events are in `storage/app/private/calendar`, and only shown to whoever may see the event. For emails there's a second folder, `storage/app/public/calendar`: the drawings, and copies of pictures from events that everybody can see. If you remove Calendar with its data, the tables go and these two folders stay: you can delete them.

## Light on your server

A repeating event is one rule, not a row for each date, so "every Tuesday, forever" takes no more room than one evening. A month with fifty events asks the database as often as a month with one. The scheduled task looks once a minute whether somebody has to hear something. It can be stopped at any moment and goes on where it was.

Tested on MariaDB, MySQL, PostgreSQL and SQLite.

## Your own dates on it

Do you write an extension that has dates of its own, such as lessons, matches or deadlines? It can [show them on the calendar](docs/dates-from-your-extension.md) in a few lines.

## Bugs and ideas

Tell us in our community: [bugs](https://community.forumwright.com/t/bugs), [ideas](https://community.forumwright.com/t/feature-requests), [help](https://community.forumwright.com/t/extensions).

## License

[MIT](LICENSE.md). The drawings are part of it.
