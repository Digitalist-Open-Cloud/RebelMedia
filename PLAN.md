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

### YouTube and Vimeo

Most videos on the websites we host are embedded from elsewhere, and those are not tracked now.

- Both players report play, pause and time to the page through messages between frames. YouTube
  needs `enablejsapi=1` in the address of the frame; the tracker can add it and reload the frame.
- The name is the `title` of the frame, or the ID of the video. The title the service has for it
  is not known without asking the service.
- The column `player` and the parameter `rmm_y` are there for this.
- Players of other services (Screen9, Quickchannel) the same way when they have such messages. A
  function for a website to report a player of its own covers the rest.

### More about one video

The picked video has its curve, its pages and its plays over time. More to add when asked for:

- By kind of device.
- How long visitors wait before they press play. It is stored as `time_to_play` and archived as
  `sum_time_to_play`, and not shown.
- A page of its own for one video, to link to.

### Segments

"Visits that played a video" and "visits that played this video", to narrow the other reports
of Matomo. The log table is registered, so it is a matter of adding the segments.

### Settings for the limits

These are fixed in the code. Make them settings when someone asks for another value.

| Limit | Value | Where |
|---|---|---|
| Players tracked on a page | 20 | `MAX_MEDIA_PER_PAGE` in `tracker.js`, `MediaReport` |
| Videos and recordings stored for a visit | 200 | `ActionMedia::MAX_MEDIA_PER_VISIT` |
| Parts a video is cut in | 20 | `LogMedia::PARTS`, `PARTS` in `tracker.js` and `mediaPage.js` |
| Seconds between what is sent during a play | 15 | `SEND_EVERY_MS` in `tracker.js` |
| Periods of plays over time | 12 | `GetMedia::PERIODS_OVER_TIME` |
