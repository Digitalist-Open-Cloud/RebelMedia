# Changelog

## Unreleased

### Added

- Tracking of the `<video>` and `<audio>` elements of a website, and of embedded YouTube and Vimeo players: when they are seen and played, how long, and which parts.
- Apps and other players can report what they play with the media parameters of Matomo's HTTP Tracking API (`ma_id` and those that go with it).
- "Media" in the reporting menu, with the page "Video and audio": how many of 100 pressed play and stayed, a list of every video and recording, and for the one you pick its curve, the pages it is on and its plays over time.
- For the picked video or recording also how long visitors wait before they press play, and the kinds of device it is seen on.
- "Table" under "Media": the videos and recordings as a report of Matomo, to export, to email and to follow a row over time.
- The visit log shows the videos and recordings a visitor played.
- The segments "Video or recording" and "Played a video or recording".
- The API methods `RebelMedia.getMedia`, `RebelMedia.getPages` and `RebelMedia.getDevices`.
