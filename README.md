# Rebel Media

[![PHPCS check](https://github.com/Digitalist-Open-Cloud/RebelMedia/actions/workflows/phpcs.yaml/badge.svg)](https://github.com/Digitalist-Open-Cloud/RebelMedia/actions/workflows/phpcs.yaml)
[![Semgrep OSS scan](https://github.com/Digitalist-Open-Cloud/RebelMedia/actions/workflows/semgrep.yaml/badge.svg)](https://github.com/Digitalist-Open-Cloud/RebelMedia/actions/workflows/semgrep.yaml)
[![Test plugin with Matomo](https://github.com/Digitalist-Open-Cloud/RebelMedia/actions/workflows/matomo.yaml/badge.svg)](https://github.com/Digitalist-Open-Cloud/RebelMedia/actions/workflows/matomo.yaml)
[![PHPStan check](https://github.com/Digitalist-Open-Cloud/RebelMedia/actions/workflows/phpstan.yaml/badge.svg)](https://github.com/Digitalist-Open-Cloud/RebelMedia/actions/workflows/phpstan.yaml)

A Matomo plugin that shows whether the videos and recordings of a website get played:

- How many visitors had each of them on the screen, and how many pressed play.
- How much of it they played, and how many were there at the end.
- Where in it the viewers leave, and which parts they jump or go back to.
- Which pages it is on, and its plays over time.

![The page of videos and recordings](screenshots/media.png)

## Install

Activate the plugin. It adds itself to the JavaScript tracker, `matomo.js`, so no change to the
tracking code of a website is needed. If Matomo can not write `matomo.js`, run:

```sh
./console custom-matomo-js:update
```

A website that loads the tracker through Matomo Tag Manager is covered too.

## What is tracked

Every `<video>` and `<audio>` element on a page, and every embedded player of YouTube, Vimeo and
Quickchannel (Screen9), up to 20 on a page at a time. Players that a script adds, replaces or takes away after the page
was loaded are followed too, as on a website that changes pages without loading a new one.

A YouTube player tells what it does only when its address has `enablejsapi=1`. When it is
missing the tracker adds it, which loads the player once more. Put it in the address yourself to
avoid that. Other embedded players are not tracked.

A video or recording is named by the first of these that it has: the attribute
`data-rebel-media`, its `title`, its `aria-label`, the name of its file without the ending. An
embedded player is named by `data-rebel-media`, or else by the title YouTube or Vimeo has for the
video; the tracker waits up to two seconds for it before it sends anything about the player. A
Quickchannel player is named by the `title` of its frame.
A stream that the player puts together in the browser, as with HLS, has no file to be named by,
and is named by the title of the page. So is a file whose name has six digits in a row among
other signs, such as `p3_20261125_1246068827.mp3`: a machine made it and it says little. Give a video a name of your own when the file name says
little, or when the same video has different files on different pages:

```html
<video controls src="/media/v-2291.mp4" data-rebel-media="How to apply for a building permit"></video>
```

An embedded player that is reached through an address of your own is tracked when it is marked
with the service it is from: `data-rebel-player="youtube"`, `"vimeo"` or `"quickchannel"`.

To leave one out:

```html
<audio controls src="/media/jingle.mp3" data-rebel-ignore></audio>
```

A silent video that starts by itself and has no controls is taken as decoration and left out.

## A player of your own

A player that is neither a `<video>` or `<audio>` element nor from one of those services is reported
by the website, with the events that player has:

```js
_paq.push([function () {
    var film = window.RebelMedia.add({
        name: 'Our film',     // required
        kind: 'video',        // or 'audio'
        player: 'ourplayer',  // a name for the kind of player
        length: 120,          // seconds, when it is known
        element: document.getElementById('player')
    });

    player.on('play', function () { film.play(player.position()); });
    player.on('time', function () { film.progress(player.position(), player.length()); });
    player.on('pause', function () { film.stop(); });
    player.on('end', function () { film.stop(); });
    player.on('quality', function () { film.size(player.width(), player.height()); });
    player.on('fullscreen', function () { film.fullScreen(); });
}]);
```

With an `element`, the player counts as seen when half of it is on the screen. Without one, call
`film.seen()` when it is shown. Positions are in seconds. Call `progress` at least every five
seconds while it plays: a larger step is taken as a jump and not as time played. `size` takes the
width and height of the picture in pixels, and `fullScreen` says that the play is in full screen;
both are sent with the next `progress` or `stop`. A player whose `element` goes to full screen is
noticed without `fullScreen`. `add` gives `null` when the page has its twenty players already.

## Tracking without the JavaScript tracker

An app, or a player the JavaScript tracker does not know, can report what it plays to Matomo's
HTTP Tracking API, `matomo.php`. The plugin reads the media parameters that Matomo documents for
that API, so a tracker or player that already sends them needs no change:

| Parameter | What it is |
|---|---|
| `ma_id` | An ID for the play, the same in every request about it. Required |
| `ma_ti` | The name. Without it the video or recording is named by the file in `ma_re` |
| `ma_re` | The address of the video or recording |
| `ma_mt` | `video` or `audio` |
| `ma_pn` | The name of the player |
| `ma_le` | The length in seconds |
| `ma_st` | The seconds played so far. `0` for a video or recording that was seen and not played |
| `ma_ttp` | The seconds before play was pressed |
| `ma_ps` | The position now, in seconds |
| `ma_se` | The positions played since the last request, in steps of five seconds: `5,10,15` |
| `ma_w`, `ma_h` | The width and height of the picture in pixels |
| `ma_fs` | `1` while the video is in full screen |

Send one request when the video or recording is seen, and then one every ten seconds or so while
it plays, and when it stops:

```sh
curl "https://matomo.example.org/matomo.php?idsite=<ID>&rec=1&url=https%3A%2F%2Fexample.org%2Ffilm\
&ma_id=8C1gOQ&ma_ti=Our%20film&ma_mt=video&ma_le=100&ma_st=0"
curl "https://matomo.example.org/matomo.php?idsite=<ID>&rec=1&url=https%3A%2F%2Fexample.org%2Ffilm\
&ma_id=8C1gOQ&ma_ti=Our%20film&ma_mt=video&ma_le=100&ma_st=10&ma_ttp=4&ma_ps=10&ma_se=5,10"
```

The requests are not counted as page views. They can be sent in bulk and with the other
parameters of the API, such as `cid`, `uid` and `cdt`, as any tracking request.

When Matomo's own Media Analytics plugin is active on the same Matomo, these parameters are left
to it, and this plugin tracks only through its JavaScript tracker.

## The page

"Media" in the reporting menu has the page "Overview", for the period and the segment picked in
Matomo.

- **Of 100.** How many of 100 who saw a video or recording pressed play, and how many of 100 who
  pressed play were there halfway and at the end.
- **The list.** A row for each video or recording, the most seen first.
- **The picked one.** Pick a row to see its curve next to all videos and recordings, how long
  visitors wait before they press play, how many of its plays are in full screen, its plays in
  the latest twelve periods, the pages it is on, the kinds of device it is seen on and the sizes
  of the picture it is played in.

A broadcast, a video or recording without a length, has no parts to draw a curve of. When one is
picked its viewers are shown by the clock instead: how many were playing it in each minute, when
it had the most, and how long they watched on average. A minute is right to about 15 seconds, and
a viewer who pauses counts as gone until they play again.

"Right now" tells what is played at this moment: how many are playing something, the plays of
each of the last 30 minutes, and the videos and recordings that are playing. It updates by itself
and reads what the tracker stored, so it does not wait for the reports to be archived and does
not follow the period or the segment. A play counts as going on when its player said so less
than 45 seconds ago. A player that reports through the HTTP Tracking API can not tell a pause,
and counts as playing for 45 seconds after its last request.

The pages "Video" and "Audio" are the same page for one kind. "Video" also tells how many of 100
plays were in full screen, for all videos and for each. "Audio" tells the time that was listened
to in total.

## The table

"Table" under "Media" has the same videos and recordings as a report of Matomo's own kind. Use it
to export them, to put them in an emailed report, and to follow a row over time. Open a row to
see the pages it is on.

## The visit log and segments

The visit log shows the videos and recordings a visitor played, with how much of them.

Two segments narrow any other report of Matomo:

- **Video or recording** (`mediaName`): the visits that saw it.
- **Played a video or recording** (`mediaPlayed`): `mediaPlayed==1` for the visits that played
  one, `mediaPlayed==0` for those that saw one and did not play it.

Together they give the visits that played one video: `mediaName==Our film;mediaPlayed==1`.

## What counts

- **Seen**: the page views in which at least half of the player was on the screen, or in which it
  was played. A player that is hidden by the website counts when it is played.
- **Played**: the page views in which it was started. Playing it twice in one page view is one play.
- **Time played**: the seconds of the video or recording that were played. What is jumped over
  does not count, and at double speed a second of waiting is two seconds played.
- **Still there**: a video or recording is cut in twenty parts of equal length. For each part, the
  share of the plays that played some of it. A broadcast has no length and no parts. A stream
  whose length grows while it plays, as a broadcast with a window to go back in, is taken for one.

## API

`RebelMedia.getMedia` gives a row for each video or recording. For one of them,
`RebelMedia.getPages` gives its pages, by the `idsubdatatable` of its row, and
`RebelMedia.getDevices` its kinds of device, `RebelMedia.getSizes` the sizes of its picture and
`RebelMedia.getViewers` the viewers of a broadcast in each minute, by its name.
`RebelMedia.getLive` gives what is played right now and in the last minutes, 30 unless
`lastMinutes` says another number.

```
?module=API&method=RebelMedia.getMedia&idSite=1&period=month&date=today&format=json
```

The rates and average times come as texts, such as `66.67%`. Add `format_metrics=0` to get them
as numbers.

## Privacy

Media data goes through the tracker of Matomo, so consent, opt-out and the exclusions of the
website apply. It is stored with the visit and deleted together with it. Of the address of the
page, what follows `?` and `#` is not stored.

## Development

```sh
./console tests:run RebelMedia
./console tests:run-ui --plugin=RebelMedia
deno test --allow-read tests/js
```

`tests/demo` is a small website with a video, a recording far down a page, a podcast, embedded
players and a player of its own, to try the tracker on. Open `plugins/RebelMedia/tests/demo/index.html?site=<ID>` on the address of
Matomo, with the ID of the website in Matomo to track to.
