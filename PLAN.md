# Plan

What is left to do in RebelMedia, in the order it is worth doing.

## Before a first release

- Try it on a website with real videos, in the browsers its visitors use. Players built on
  `<video>` with their own buttons are tracked, but each kind is worth a look.
- Play a Vimeo video through in a browser and compare the time played with the report.
- Note how long tracking and archiving take on a website with much traffic. Each request about
  a video counts the rows of its visit.
- Decide on the menu icon and on the name of the page, "Video and audio".

## Next features

Pick by what the first users run into.

### The HTTP Tracking API

The media parameters of Matomo's HTTP Tracking API are read. Left to look at:

- Try it with a real tracker for apps (Android, iOS) that sends them.
- `ma_w`, `ma_h` and `ma_fs` are not stored. Store them when a report asks for the size of the
  player or for full screen.
- With Matomo's own Media Analytics active, the parameters are left to it. A setting to take
  them anyway, for a site that moves from one plugin to the other.

### Other embedded players

YouTube and Vimeo are tracked. Players of other services (Screen9, Quickchannel) the same way
when they tell what they do in messages to the page: a pattern for the address in `FRAMES` and
a function for their messages in `tracker.js`. A function for a website to report a player of
its own covers the rest.

### More about one video

The picked video has its curve, the time before play, its plays over time, its pages and its
kinds of device. A page of its own for one video, to link to, when asked for.

### Settings for the limits

These are fixed in the code. Make them settings when someone asks for another value.

| Limit | Value | Where |
|---|---|---|
| Players tracked on a page at a time | 20 | `MAX_MEDIA_PER_PAGE` in `tracker.js` |
| Players tracked while a page stays open | 256 | `MAX_INDEX` in `tracker.js`, `MediaReport::MAX_INDEX` |
| Videos and recordings stored for a visit | 200 | `ActionMedia::MAX_MEDIA_PER_VISIT` |
| Parts a video is cut in | 20 | `LogMedia::PARTS`, `PARTS` in `tracker.js` and `mediaPage.js` |
| Seconds between what is sent during a play | 15 | `SEND_EVERY_MS` in `tracker.js` |
| Periods of plays over time | 12 | `GetOverview::PERIODS_OVER_TIME` |
