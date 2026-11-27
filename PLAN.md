# Plan

What is left to do in RebelMedia, in the order it is worth doing.

## Before a first release

- Try it on a website with real videos, in the browsers its visitors use. Players built on
  `<video>` with their own buttons are tracked, but each kind is worth a look.
- Note how long tracking and archiving take on a website with much traffic. Each request about
  a video counts the rows of its visit.
- Decide on the menu icon and on the name of the page, "Video and audio".

## Next features

Pick by what the first users run into.

### The HTTP Tracking API

The media parameters of Matomo's HTTP Tracking API are read. Left to look at:

- Try it with a real tracker for apps (Android, iOS) that sends them.
- The size of the picture is not known of YouTube and Vimeo players.
- With Matomo's own Media Analytics active, the parameters are left to it. A setting to take
  them anyway, for a site that moves from one plugin to the other.

### Other embedded players

YouTube and Vimeo are followed by themselves. A website reports any other player with
`RebelMedia.add`. What the public documentation of other services says, not tried against a
real player:

| Service | Can it be followed without the script of the service? |
|---|---|
| Screen9 and Quickchannel (one service, frames from `api.screen9.com/embed/`) | No documented messages. Their `iframe-api.js` attaches to a frame and has `play`, `pause`, `ended` and `timeupdate`, so a website can pass them on to `RebelMedia.add`. Their script embed builds on a `<video>` element of the page, which may be followed as it is |
| Mediaflow (`play.mediaflow.com/ovp/`) | Yes, documented messages for play, pause and ended. The position has to be asked for, or `timeupdate` added to the address of the frame. No length |
| Kaltura | Only when the owner of the player has turned on its "Post message bridge" |
| TwentyThree, Qbrick | Their own script only |

To do, by what the websites we host use:

- Look at a real page with a Screen9 or Quickchannel player: is its script embed followed as a
  `<video>` element? Write the lines for the frame embed into the README once tried.
- Mediaflow in `FRAMES`, after a look at a real player.
- The older Quickchannel players for webcasts have no public documentation. Look at a real page.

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
