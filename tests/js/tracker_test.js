import { assertEquals } from "jsr:@std/assert@1";

const player = (attributes = { src: "/media/intro.mp4" }, extra = {}) => ({
  tagName: "VIDEO", duration: 100, currentTime: 0, paused: true, playbackRate: 1, muted: false, autoplay: false, controls: true, currentSrc: "",
  getAttribute: (name) => attributes[name] ?? null,
  hasAttribute: (name) => name in attributes,
  querySelector: () => null,
  ...extra,
});

// Runs tracker.js in a faked browser. Returns what to fire events with and the requests sent.
function load({ players = [], siteId = 1, onScreen = true } = {}) {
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
  const window = { addEventListener: listen, Matomo: { getAsyncTrackers: () => [tracker] }, IntersectionObserver };
  const document = { readyState: "complete", visibilityState: "visible", addEventListener: listen, querySelectorAll: () => players };
  const src = Deno.readTextFileSync(new URL("../../tracker.js", import.meta.url));
  new Function("window", "document", "setTimeout", "Date", src)(
    window, document, (callback) => timers.push(callback), { now: () => env.now },
  );
  env.document = document;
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
