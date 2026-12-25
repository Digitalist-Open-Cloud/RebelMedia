# Changelog

## [6.0.0] - 2025-12-25

### Changed

- Requires Matomo 6.

### Added

- Tracking of the `<video>` and `<audio>` elements of a website, and of embedded YouTube, Vimeo and Quickchannel (Screen9) players: when they are seen and played, how long, and which parts.
- A website can report a player of its own with `RebelMedia.add`.
- Apps and other players can report what they play with the media parameters of Matomo's HTTP Tracking API (`ma_id` and those that go with it).
- "Media" in the reporting menu, with the page "Overview": how many of 100 pressed play and stayed, a list of every video and recording, and for the one you pick its curve, the pages it is on and its plays over time.
- For the picked video or recording also how long visitors wait before they press play, and the kinds of device it is seen on.
- For the picked video also the sizes of the picture it is played in and how many of its plays are in full screen.
- The pages "Video" and "Audio" under "Media": the same page for one kind, the videos with how many of their plays are in full screen and the recordings with the time they were listened to.
- The page "Right now" under "Media": how many are playing something at this moment, the plays of the last 30 minutes by minute, and what is playing.
- A broadcast, a video or recording without a length, shows its viewers by the clock: how many played it in each minute and when it had the most.
- "Table" under "Media": the videos and recordings as a report of Matomo, to export, to email and to follow a row over time.
- The visit log shows the videos and recordings a visitor played.
- The segments "Video or recording" and "Played a video or recording".
- The API methods `RebelMedia.getMedia`, `RebelMedia.getPages`, `RebelMedia.getDevices`, `RebelMedia.getSizes`, `RebelMedia.getViewers` and `RebelMedia.getLive`.
