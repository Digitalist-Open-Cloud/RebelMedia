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

Every `<video>` and `<audio>` element on a page, up to 20 on a page. One that is added after the
page was loaded is tracked when it is played.

Players that are not such elements, like an embedded YouTube or Vimeo player, are not tracked.

A video or recording is named by the first of these that it has: the attribute
`data-rebel-media`, its `title`, its `aria-label`, the name of its file without the ending. Give
it a name of your own when the file name says little, or when the same video has different files
on different pages:

```html
<video controls src="/media/v-2291.mp4" data-rebel-media="How to apply for a building permit"></video>
```

To leave one out:

```html
<audio controls src="/media/jingle.mp3" data-rebel-ignore></audio>
```

A silent video that starts by itself and has no controls is taken as decoration and left out.

## The page

"Media" in the reporting menu has the page "Video and audio", for the period and the segment
picked in Matomo.

- **Of 100.** How many of 100 who saw a video or recording pressed play, and how many of 100 who
  pressed play were there halfway and at the end.
- **The list.** A row for each video or recording, the most seen first.
- **The picked one.** Pick a row to see its curve next to all videos and recordings, the pages it
  is on, and its plays in the latest twelve periods.

## What counts

- **Seen**: the page views in which at least half of the player was on the screen, or in which it
  was played. A player that is hidden by the website counts when it is played.
- **Played**: the page views in which it was started. Playing it twice in one page view is one play.
- **Time played**: the seconds of the video or recording that were played. What is jumped over
  does not count, and at double speed a second of waiting is two seconds played.
- **Still there**: a video or recording is cut in twenty parts of equal length. For each part, the
  share of the plays that played some of it. A live stream has no length and no parts.

## API

`RebelMedia.getMedia` gives a row for each video or recording, and `RebelMedia.getPages` the
pages of one of them, by the `idsubdatatable` of its row.

```
?module=API&method=RebelMedia.getMedia&idSite=1&period=month&date=today&format=json
```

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

`tests/demo` is a small website with a video, a recording far down a page and a podcast, to try
the tracker on. Open `plugins/RebelMedia/tests/demo/index.html?site=<ID>` on the address of
Matomo, with the ID of the website in Matomo to track to.
