import { assertEquals } from "jsr:@std/assert@1";

const player = (attributes = { src: "/media/intro.mp4" }, extra = {}) => ({
  tagName: "VIDEO", duration: 100, currentTime: 0, paused: true, playbackRate: 1, muted: false, autoplay: false, controls: true, currentSrc: "",
  getAttribute: (name) => attributes[name] ?? null,
  hasAttribute: (name) => name in attributes,
  querySelector: () => null,
  ...extra,
});

// A frame with the player of another service. `posted` is what the page asked it.
const frame = (attributes) => {
  const element = {
    tagName: "IFRAME", posted: [], listeners: {},
    getAttribute: (name) => attributes[name] ?? null,
    hasAttribute: (name) => name in attributes,
    addEventListener: (type, listener) => { element.listeners[type] = listener; },
  };
  element.contentWindow = { postMessage: (message) => element.posted.push(typeof message === "string" ? JSON.parse(message) : message) };
  return element;
};

// Runs tracker.js in a faked browser. Returns what to fire events with and the requests sent.
function load({ players = [], siteId = 1, onScreen = true, title = "", shared = "" } = {}) {
  const listeners = {};
  const requests = [];
  const timers = [];
  const watched = [];
  const env = { siteId, requests, now: 1000 };
  const tracker = {
    getSiteId: () => env.siteId,
    getTrackerUrl: () => "https://m.example/matomo.php",
    trackRequest: (request) => requests.push(Object.fromEntries(new URLSearchParams(request))),
  };
  const listen = (type, listener) => { listeners[type] = listener; };
  class IntersectionObserver {
    constructor(callback) { env.scrollTo = (target) => callback([{ target, isIntersecting: true }]); }
    observe(target) { watched.push(target); if (onScreen) env.scrollTo(target); }
    unobserve() {}
  }
  const window = { addEventListener: listen, Matomo: { getAsyncTrackers: () => [tracker] }, IntersectionObserver, location: { origin: "https://example.org" } };
  const document = {
    readyState: "complete", visibilityState: "visible", title, body: {}, addEventListener: listen,
    querySelectorAll: () => players, contains: (element) => players.includes(element),
    querySelector: () => (shared ? { getAttribute: () => shared } : null),
  };
  class MutationObserver {
    constructor(callback) { env.pageChanges = callback; }
    observe() {}
  }
  window.MutationObserver = MutationObserver;
  const src = Deno.readTextFileSync(new URL("../../tracker.js", import.meta.url));
  new Function("window", "document", "setTimeout", "Date", src)(
    window, document, (callback) => timers.push(callback), { now: () => env.now },
  );
  env.document = document;
  env.window = window;
  env.fire = (type, target, after = 0) => { env.now += after; listeners[type] && listeners[type]({ target }); };
  // Plays a player from one second of it to another, a second at a time.
  env.play = (target, from, to) => {
    target.currentTime = from;
    env.fire("play", target);
    for (let second = from + 1; second <= to; second++) {
      target.currentTime = second;
      env.fire("timeupdate", target, 1000);
    }
  };
  // A message to the page from the player in a frame, after some time.
  env.tell = (from, data, after = 0) => { env.now += after; listeners.message({ source: from.contentWindow, data: JSON.stringify(data) }); };
  env.wait = (times = 1) => { for (let i = 0; i < times && timers.length; i++) timers.shift()(); };
  env.last = () => requests[requests.length - 1];
  return env;
}

Deno.test("a video on the screen is sent as seen", () => {
  const env = load({ players: [player(), player({ src: "/media/episode-14.mp3?v=2" }, { tagName: "AUDIO", duration: 1710.4 })] });

  assertEquals(env.requests, [
    { ca: "1", rmm_n: "intro", rmm_i: "0", rmm_k: "v", rmm_y: "html5", rmm_l: "100", rmm_s: "0", rmm_w: "0", rmm_t: "0", rmm_b: "0" },
    { ca: "1", rmm_n: "episode-14", rmm_i: "1", rmm_k: "a", rmm_y: "html5", rmm_l: "1710", rmm_s: "0", rmm_w: "0", rmm_t: "0", rmm_b: "0" },
  ]);
});

Deno.test("a video further down the page is seen when the visitor gets to it", () => {
  const video = player();
  const env = load({ players: [video], onScreen: false });
  assertEquals(env.requests.length, 0);

  env.scrollTo(video);
  assertEquals(env.requests.length, 1);
});

Deno.test("a video is named by its attribute, its title, its label or its file", () => {
  const env = load({ players: [
    player({ "data-rebel-media": "Welcome", title: "A title", src: "/a.mp4" }),
    player({ title: "A title", src: "/a.mp4" }),
    player({ "aria-label": "A label" }),
    player({}, { currentSrc: "https://cdn.example/v/Council%20meeting.webm#t=10" }),
    player({}, { querySelector: () => ({ getAttribute: () => "permit.webm" }) }),
    player({}),
  ] });

  assertEquals(env.requests.map((request) => request.rmm_n), ["Welcome", "A title", "A label", "Council meeting", "permit", "unnamed"]);
});

Deno.test("a played video is sent with the time and the parts that were played", () => {
  const video = player();
  const env = load({ players: [video] });

  env.play(video, 0, 12);
  env.fire("pause", video);

  assertEquals(env.requests.length, 3);
  assertEquals(env.last(), { ca: "1", rmm_n: "intro", rmm_i: "0", rmm_k: "v", rmm_y: "html5", rmm_l: "100", rmm_s: "1", rmm_w: "0", rmm_t: "12", rmm_b: "7" });
});

Deno.test("the time that was jumped over is not played", () => {
  const video = player();
  const env = load({ players: [video] });

  env.play(video, 0, 5);
  video.currentTime = 90;
  env.fire("timeupdate", video, 250);
  env.play(video, 90, 100);
  env.fire("ended", video);

  assertEquals(env.last().rmm_t, "15");
  // The first part and the last two.
  assertEquals(env.last().rmm_b, String(0b11 << 18 | 0b11));
});

Deno.test("how long the visitor waited before playing is sent in seconds", () => {
  const video = player();
  const env = load({ players: [video] });

  env.fire("play", video, 6400);

  assertEquals(env.last().rmm_w, "6");
});

Deno.test("a long play is sent while it goes on", () => {
  const video = player({ src: "/long.mp4" }, { duration: 1000 });
  const env = load({ players: [video] });

  env.play(video, 0, 40);

  assertEquals(env.requests.map((request) => request.rmm_t), ["0", "0", "15", "30"]);
});

Deno.test("a played video is sent when the visitor leaves, and nothing is sent twice", () => {
  const video = player();
  const env = load({ players: [video, player({ src: "/other.mp4" })] });
  env.play(video, 0, 3);

  env.fire("pagehide");
  env.fire("visibilitychange");
  env.document.visibilityState = "hidden";
  env.fire("visibilitychange");

  assertEquals(env.requests.length, 4);
  assertEquals(env.last().rmm_t, "3");
});

Deno.test("a live stream has no length and no parts", () => {
  const stream = player({ title: "Live" }, { duration: Infinity });
  const env = load({ players: [stream] });

  env.play(stream, 0, 4);
  env.fire("pause", stream);

  assertEquals([env.last().rmm_l, env.last().rmm_t, env.last().rmm_b], ["0", "4", "0"]);
});

Deno.test("decoration and players that are marked to be ignored are not tracked", () => {
  const background = player({ src: "/bg.mp4" }, { muted: true, autoplay: true, controls: false });
  const marked = player({ "data-rebel-ignore": "" });
  const env = load({ players: [background, marked] });

  env.play(background, 0, 3);
  env.play(marked, 0, 3);

  assertEquals(env.requests, []);
});

Deno.test("a player that is added later is tracked when it is played", () => {
  const added = player({ title: "Added" });
  const env = load();

  env.play(added, 0, 2);
  env.fire("pause", added);

  assertEquals([env.last().rmm_n, env.last().rmm_s, env.last().rmm_t], ["Added", "1", "2"]);
});

Deno.test("no more than twenty players on a page are tracked", () => {
  const env = load({ players: Array.from({ length: 25 }, (_, i) => player({ title: "Video " + i })) });

  assertEquals(env.requests.length, 20);
});

Deno.test("what is tracked waits for a tracker that knows its website", () => {
  const env = load({ players: [player()], siteId: 0 });
  assertEquals(env.requests.length, 0);

  env.siteId = 3;
  env.wait();

  assertEquals(env.requests.length, 1);
});

Deno.test("a YouTube player is asked to tell what it does, and is tracked by what it tells", () => {
  const youtube = frame({ src: "https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?rel=0", title: "YouTube video player" });
  const env = load({ players: [youtube] });

  assertEquals(youtube.src, "https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?rel=0&enablejsapi=1&origin=https%3A%2F%2Fexample.org");
  youtube.listeners.load();
  assertEquals(youtube.posted.pop(), { event: "listening", id: 0, channel: "widget" });

  env.tell(youtube, { event: "initialDelivery", info: { playerState: -1, currentTime: 0, duration: 100, videoData: { title: "Big Buck Bunny" } } });
  env.tell(youtube, { event: "infoDelivery", info: { playerState: 1, currentTime: 0 } }, 3000);
  for (let second = 1; second <= 12; second++) {
    env.tell(youtube, { event: "infoDelivery", info: { currentTime: second } }, 1000);
  }
  env.tell(youtube, { event: "infoDelivery", info: { playerState: 2 } });

  // Nothing was sent under the name the frame has before the player told the title.
  assertEquals(env.requests.map((request) => request.rmm_n).filter((name) => name !== "Big Buck Bunny"), []);
  assertEquals(env.requests[0].rmm_s, "0");
  assertEquals(env.last(), { ca: "1", rmm_n: "Big Buck Bunny", rmm_i: "0", rmm_k: "v", rmm_y: "youtube", rmm_l: "100", rmm_s: "1", rmm_w: "3", rmm_t: "12", rmm_b: "7" });
});

Deno.test("a Vimeo player is asked to tell what it does, and is tracked by what it tells", () => {
  const vimeo = frame({ src: "https://player.vimeo.com/video/1084537" });
  const env = load({ players: [vimeo] });
  assertEquals(env.requests.length, 0);

  vimeo.posted.length = 0;
  env.tell(vimeo, { event: "ready" });
  assertEquals(vimeo.posted.map((message) => message.value ?? message.method), ["play", "pause", "ended", "timeupdate", "getVideoTitle", "getDuration"]);

  env.tell(vimeo, { method: "getVideoTitle", value: "Big Buck Bunny" });
  env.tell(vimeo, { event: "play", data: { seconds: 0, duration: 200 } });
  for (let second = 1; second <= 20; second++) {
    env.tell(vimeo, { event: "timeupdate", data: { seconds: second, duration: 200 } }, 1000);
  }
  // A jump to near the end, and the end.
  env.tell(vimeo, { event: "playProgress", data: { seconds: 195, duration: 200 } });
  env.tell(vimeo, { event: "playProgress", data: { seconds: 199, duration: 200 } }, 4000);
  env.tell(vimeo, { event: "ended", data: { seconds: 200, duration: 200 } });

  assertEquals(env.last(), { ca: "1", rmm_n: "Big Buck Bunny", rmm_i: "0", rmm_k: "v", rmm_y: "vimeo", rmm_l: "200", rmm_s: "1", rmm_w: "0", rmm_t: "24", rmm_b: String(1 << 19 | 0b111) });
});

Deno.test("the name a website gives a player in a frame is kept", () => {
  const youtube = frame({ src: "https://www.youtube.com/embed/abc?enablejsapi=1", "data-rebel-media": "Our film" });
  const env = load({ players: [youtube] });

  env.tell(youtube, { event: "infoDelivery", info: { videoData: { title: "Another title" } } });

  assertEquals(youtube.src, undefined);
  assertEquals(env.requests.map((request) => request.rmm_n), ["Our film"]);
});

Deno.test("a frame that is marked as a player of a service is tracked as one", () => {
  const proxied = frame({ src: "https://video.example.org/embed/77", "data-rebel-player": "vimeo", title: "Proxied" });
  const env = load({ players: [proxied] });

  env.tell(proxied, { event: "play", data: { seconds: 0, duration: 50 } });
  env.wait();

  assertEquals([env.last().rmm_y, env.last().rmm_s], ["vimeo", "1"]);
});

Deno.test("other frames are not tracked, and messages from elsewhere are not listened to", () => {
  const map = frame({ src: "https://maps.example.org/embed?q=town+hall" });
  const youtube = frame({ src: "https://www.youtube.com/embed/abc?enablejsapi=1", title: "Film" });
  const env = load({ players: [map, youtube] });

  env.tell(map, { event: "infoDelivery", info: { playerState: 1, currentTime: 0 } });
  env.tell(youtube, "not what a player tells");
  env.tell(youtube, { event: "somethingElse", info: { playerState: 1 } });
  env.wait();

  assertEquals(map.posted, []);
  assertEquals(env.requests.map((request) => [request.rmm_n, request.rmm_s]), [["Film", "0"]]);
});

Deno.test("a stream that is put together in the browser is named by the page, as its address says nothing", () => {
  const stream = player({}, { currentSrc: "blob:https://example.org/1daf2781-ee9f-48d8" });
  const env = load({ players: [stream], title: "Council meeting 12 November" });

  assertEquals(env.requests[0].rmm_n, "Council meeting 12 November");

  const shared = load({ players: [stream], title: "Council meeting 12 November | The municipality", shared: "Council meeting 12 November" });
  assertEquals(shared.requests[0].rmm_n, "Council meeting 12 November");
});

Deno.test("a player that a script adds to the page is seen without being played", () => {
  const players = [];
  const env = load({ players });
  assertEquals(env.requests.length, 0);

  players.push(player({ title: "Added by a script" }));
  env.pageChanges();
  env.pageChanges();
  env.wait();

  assertEquals(env.requests.map((request) => [request.rmm_n, request.rmm_s]), [["Added by a script", "0"]]);
});

Deno.test("a player that is given another video starts over as that video", () => {
  const attributes = { title: "First" };
  const video = player(attributes);
  const env = load({ players: [video] });
  env.play(video, 0, 10);

  attributes.title = "Second";
  env.fire("emptied", video);
  env.wait();
  env.play(video, 0, 5);
  env.fire("pause", video);

  assertEquals(env.requests.map((request) => [request.rmm_n, request.rmm_i, request.rmm_s, request.rmm_t]), [
    ["First", "0", "0", "0"], ["First", "0", "1", "0"], ["First", "0", "1", "10"],
    ["Second", "1", "0", "0"], ["Second", "1", "1", "0"], ["Second", "1", "1", "5"],
  ]);
});

Deno.test("a played video that is taken off the page is sent, and makes room for another", () => {
  const players = Array.from({ length: 20 }, (_, i) => player({ title: "Video " + i }));
  const env = load({ players });
  env.play(players[0], 0, 4);

  players.shift();
  players.push(player({ title: "Next page" }));
  env.pageChanges();
  env.wait();

  assertEquals(env.requests.slice(-2).map((request) => [request.rmm_n, request.rmm_i, request.rmm_t]), [["Video 0", "0", "4"], ["Next page", "20", "0"]]);
});

Deno.test("a player in a frame that does not tell its name is sent by the name it has, after a wait", () => {
  const vimeo = frame({ src: "https://player.vimeo.com/video/1084537" });
  const env = load({ players: [vimeo] });
  env.tell(vimeo, { event: "play", data: { seconds: 0, duration: 200 } });
  assertEquals(env.requests.length, 0);

  env.wait();
  assertEquals(env.requests.map((request) => [request.rmm_n, request.rmm_s]), [["1084537", "1"]]);

  // A name that comes after the wait is still taken.
  env.tell(vimeo, { method: "getVideoTitle", value: "Big Buck Bunny" });
  assertEquals(env.last().rmm_n, "Big Buck Bunny");
});

Deno.test("a player in a frame that the visitor leaves before it told its name is sent as seen", () => {
  const vimeo = frame({ src: "https://player.vimeo.com/video/1084537" });
  const env = load({ players: [vimeo] });

  env.fire("pagehide");

  assertEquals(env.requests.map((request) => [request.rmm_n, request.rmm_s]), [["1084537", "0"]]);
});

Deno.test("a website can report a player of its own", () => {
  const env = load();
  const own = env.window.RebelMedia.add({ name: "Our film", player: "Screen9", length: 100 });
  assertEquals(env.requests.length, 0);

  own.seen();
  env.now += 3000;
  own.play(0);
  for (let second = 1; second <= 12; second++) {
    env.now += 1000;
    own.progress(second);
  }
  // A jump is not played.
  own.progress(90);
  env.now += 2000;
  own.progress(92, 200);
  own.stop();

  assertEquals(env.requests.map((request) => request.rmm_s), ["0", "1", "1"]);
  assertEquals(env.last(), { ca: "1", rmm_n: "Our film", rmm_i: "0", rmm_k: "v", rmm_y: "screen9", rmm_l: "200", rmm_s: "1", rmm_w: "3", rmm_t: "14", rmm_b: String(1 << 9 | 0b111) });
});

Deno.test("a player a website reports is seen by its element, is sent on leave, and stays when the page changes", () => {
  const element = { tagName: "DIV" };
  const env = load();
  const own = env.window.RebelMedia.add({ name: "Episode 14", kind: "audio", element });
  const other = env.window.RebelMedia.add({ name: "Without an element", player: "html5" });
  assertEquals(env.requests.map((request) => [request.rmm_n, request.rmm_k, request.rmm_y]), [["Episode 14", "a", "custom"]]);

  other.play(0);
  env.pageChanges();
  env.wait();
  env.now += 4000;
  other.progress(4, 60);
  env.fire("pagehide");

  assertEquals([env.last().rmm_n, env.last().rmm_y, env.last().rmm_t], ["Without an element", "custom", "4"]);
  assertEquals(own.seen(), undefined);
});

Deno.test("a website can tell the size of the picture and full screen of its own player", () => {
  const env = load();
  const own = env.window.RebelMedia.add({ name: "Our film", length: 100 });

  own.play(0);
  own.size(1920.4, 1080);
  own.fullScreen();
  env.now += 1000;
  own.progress(1);
  own.stop();

  assertEquals([env.requests[0].rmm_x, env.requests[0].rmm_f], [undefined, undefined]);
  assertEquals([env.last().rmm_x, env.last().rmm_h, env.last().rmm_f], ["1920", "1080", "1"]);
});

Deno.test("a player without a name is not added", () => {
  const env = load();

  assertEquals(env.window.RebelMedia.add({}), null);
  assertEquals(env.window.RebelMedia.add(), null);
});

Deno.test("a video is sent with the size of its picture, and with full screen once it was played so", () => {
  const video = player({ src: "/media/intro.mp4" }, { videoWidth: 1280, videoHeight: 720 });
  const env = load({ players: [video] });

  env.play(video, 0, 2);
  env.document.fullscreenElement = { contains: (element) => element === video };
  env.play(video, 2, 4);
  env.document.fullscreenElement = null;
  env.fire("pause", video);

  assertEquals([env.requests[0].rmm_x, env.requests[0].rmm_h, env.requests[0].rmm_f], ["1280", "720", undefined]);
  assertEquals([env.last().rmm_x, env.last().rmm_h, env.last().rmm_f], ["1280", "720", "1"]);
});

Deno.test("a video tells that it plays while it does, and not when it is paused", () => {
  const video = player();
  const env = load({ players: [video] });

  env.play(video, 0, 3);
  const playing = env.last().rmm_p;
  env.fire("pause", video);

  assertEquals([env.requests[0].rmm_p, playing, env.last().rmm_p], [undefined, "1", undefined]);
});

Deno.test("a Quickchannel video in a frame is asked for its events and its position, and named by the frame", () => {
  const film = frame({ src: "https://qcnl.tv/e/moYVpEcVT4ircfAqhZ7cTQ", title: "This is Quickchannel" });
  const env = load({ players: [film] });
  assertEquals(env.requests.map((request) => [request.rmm_n, request.rmm_y]), [["This is Quickchannel", "quickchannel"]]);
  assertEquals(film.posted, [{ method: "ping" }]);

  film.posted.length = 0;
  env.tell(film, { method: "ping" });
  env.tell(film, { method: "ping" });
  assertEquals(film.posted.map((message) => message.value ?? message.method), ["play", "pause", "ended", "timeupdate", "durationchange", "getDuration"]);

  env.tell(film, { method: "getDuration", value: 200 });
  env.tell(film, { event: "play" }, 3000);
  for (let second = 1; second <= 12; second++) {
    env.tell(film, { event: "timeupdate" }, 1000);
    env.tell(film, { method: "getCurrentTime", value: second });
  }
  // A jump is not played.
  env.tell(film, { method: "getCurrentTime", value: 150 });
  env.tell(film, { event: "pause" });

  assertEquals(film.posted[film.posted.length - 1], { method: "getCurrentTime" });
  assertEquals(env.last(), { ca: "1", rmm_n: "This is Quickchannel", rmm_i: "0", rmm_k: "v", rmm_y: "quickchannel", rmm_l: "200", rmm_s: "1", rmm_w: "3", rmm_t: "12", rmm_b: "3" });
});

Deno.test("a stream whose length grows while it plays is a broadcast without a length and parts", () => {
  const radio = player({ src: "/live/p1.m3u8" }, { tagName: "AUDIO", duration: 10880, currentTime: 10866 });
  const env = load({ players: [radio] });

  env.play(radio, 10866, 10870);
  radio.duration = 10893;
  env.play(radio, 10870, 10875);
  env.fire("pause", radio);

  assertEquals([env.requests[0].rmm_l, env.last().rmm_l, env.last().rmm_b, env.last().rmm_t], ["10880", "0", "0", "9"]);
});

Deno.test("a file with a name a machine made is named by the page", () => {
  const env = load({ players: [player({ src: "/pod/p3_dokumentar_20261125_1246068827.mp3" }, { tagName: "AUDIO" })], shared: "The crash in the Andes" });

  assertEquals(env.last().rmm_n, "The crash in the Andes");
});
