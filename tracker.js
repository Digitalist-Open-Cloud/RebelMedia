(function () {
  if (window.rebelMediaLoaded || !window.addEventListener || !document.querySelectorAll) {
      return;
  }
  window.rebelMediaLoaded = true;

  var MAX_MEDIA_PER_PAGE = 20;
  // Players can come and go while a page stays open. Each gets a number of its own, up to this.
  var MAX_INDEX = 255;
  // How long after a change to the page it is searched for players again.
  var LOOK_AGAIN_MS = 500;
  // How long a player in a frame is waited for to tell the name of its video.
  var NAME_WAIT_MS = 2000;
  var MAX_NAME = 150;
  // A video or recording is cut in this many parts, to tell which of them were played.
  var PARTS = 20;
  var SEND_EVERY_MS = 15000;
  // A step in time larger than this many seconds is a jump and not playing. A player in a frame
  // tells its time less often than one on the page.
  var MAX_STEP = 2;
  var MAX_STEP_FRAME = 5;
  // A broadcast with a window to go back in has a length that grows while it plays. One that
  // grows more than this many seconds is taken for a broadcast, which has no length.
  var LIVE_GROWTH = 3;

  // The players of other services, which tell what they do in messages to the page.
  var FRAMES = {
      youtube: /^https?:\/\/(www\.)?youtube(-nocookie)?\.com\/embed\//,
      vimeo: /^https?:\/\/player\.vimeo\.com\/video\//,
      quickchannel: /^https?:\/\/(qcnl\.tv\/e\/|api\.screen9\.com\/embed\/)/
  };

  // How long a request waits for a tracker that knows its website.
  var RETRY_MS = 500;
  var MAX_RETRIES = 20;

  var media = [];
  var count = 0;
  var looking = 0;
  var waiting = [];
  var retries = 0;

  function attribute(element, name) {
      return (element.getAttribute && element.getAttribute(name)) || '';
  }

  // html5, the name of a service in FRAMES, or nothing for what is not a player.
  function playerOf(element) {
      if (!element) {
          return '';
      }
      if (element.tagName === 'VIDEO' || element.tagName === 'AUDIO') {
          return 'html5';
      }
      if (element.tagName !== 'IFRAME') {
          return '';
      }
      // A frame of a service that is reached by another address is marked by the website.
      var marked = attribute(element, 'data-rebel-player');
      if (FRAMES[marked]) {
          return marked;
      }
      for (var name in FRAMES) {
          if (FRAMES[name].test(attribute(element, 'src'))) {
              return name;
          }
      }
      return '';
  }

  // A silent video that starts by itself and can not be steered is decoration.
  function ignored(element) {
      return element.hasAttribute('data-rebel-ignore')
          || (element.muted && element.autoplay && !element.controls);
  }

  // The name of the file, so the same video in two formats is one video. A stream that is put
  // together in the browser has an address that says nothing.
  // ponytail: a name with six digits in a row among other signs is taken for one a machine made,
  // which says less than the name of the page. A website with such names it wants kept sets data-rebel-media.
  function fileName(address) {
      var name = /^(blob|data):/.test(address) ? '' : String(address || '').split(/[?#]/)[0].split('/').pop().replace(/\.[a-z0-9]+$/i, '');
      if (/\d{6}/.test(name) && /\D/.test(name)) {
          return '';
      }
      try {
          return decodeURIComponent(name);
      } catch (e) {
          return name;
      }
  }

  // The title a page has for sharing is without the name of the website more often than its
  // title in the browser.
  function pageName() {
      var shared = document.querySelector ? document.querySelector('meta[property="og:title"]') : null;
      return (shared && attribute(shared, 'content')) || document.title;
  }

  function mediaName(element) {
      var source = element.querySelector ? element.querySelector('source[src]') : null;
      return (attribute(element, 'data-rebel-media') || attribute(element, 'title') || attribute(element, 'aria-label')
          || fileName(element.currentSrc || attribute(element, 'src') || (source && attribute(source, 'src')))
          || pageName() || 'unnamed').substring(0, MAX_NAME);
  }

  function readyTrackers() {
      var ready = [];
      var trackers = window.Matomo && window.Matomo.getAsyncTrackers ? window.Matomo.getAsyncTrackers() : [];
      for (var i = 0; i < trackers.length; i++) {
          if (trackers[i].getSiteId() && trackers[i].getTrackerUrl()) {
              ready.push(trackers[i]);
          }
      }
      return ready;
  }

  // The tracker of a page can be set up after this script, by a tag manager for one.
  function flush() {
      var trackers = readyTrackers();
      if (!trackers.length) {
          if (retries++ < MAX_RETRIES) {
              setTimeout(flush, RETRY_MS);
          } else {
              waiting = [];
          }
          return;
      }
      while (waiting.length) {
          var request = waiting.shift();
          for (var i = 0; i < trackers.length; i++) {
              trackers[i].trackRequest(request);
          }
      }
  }

  function queue(request) {
      waiting.push(request);
      if (waiting.length === 1) {
          flush();
      }
  }

  // Sends what is known about a video or recording so far. The server keeps the most of a page view.
  // The name and the length of a player on the page can be known late, and are read again
  // unless the player is gone.
  // A page can put a box around the video in full screen and not the video.
  function inFullScreen(element) {
      var full = document.fullscreenElement || document.webkitFullscreenElement;
      return !!element && !!(element.webkitDisplayingFullscreen || (full && (full === element || (full.contains && full.contains(element)))));
  }

  function send(state, gone) {
      // Two requests can reach Matomo in the wrong order, so a name that is about to be
      // replaced is not sent.
      if (state.unnamed) {
          return;
      }
      if (state.player === 'html5' && !gone) {
          var length = state.element.duration;
          if (isFinite(length) && length > 0) {
              state.shortest = state.shortest || length;
              state.live = state.live || (length > state.shortest + LIVE_GROWTH ? 1 : 0);
          }
          state.length = state.live ? 0 : length;
          state.name = mediaName(state.element);
          state.width = state.element.videoWidth || 0;
          state.height = state.element.videoHeight || 0;
      }
      var request = 'ca=1&rmm_n=' + encodeURIComponent(state.name)
          + '&rmm_i=' + state.index
          + '&rmm_k=' + state.kind
          + '&rmm_y=' + state.player
          + '&rmm_l=' + (isFinite(state.length) && state.length > 0 ? Math.round(state.length) : 0)
          + '&rmm_s=' + state.played
          + '&rmm_w=' + state.waited
          + '&rmm_t=' + Math.round(state.watched)
          + '&rmm_b=' + (state.live ? 0 : state.parts)
          + (state.width && state.height ? '&rmm_x=' + state.width + '&rmm_h=' + state.height : '')
          + (state.full ? '&rmm_f=1' : '')
          + (state.playing && !gone ? '&rmm_p=1' : '');
      state.sentAt = Date.now();
      if (request === state.sent) {
          return;
      }
      state.sent = request;
      queue(request);
  }

  function seen(state) {
      if (!state.seenAt) {
          state.seenAt = Date.now();
          send(state);
      }
  }

  var observer = window.IntersectionObserver ? new window.IntersectionObserver(function (entries) {
      for (var i = 0; i < entries.length; i++) {
          var state = entries[i].isIntersecting ? stateOf(entries[i].target) : null;
          if (state) {
              seen(state);
              observer.unobserve(state.element);
          }
      }
  }, { threshold: 0.5 }) : null;

  // Quickchannel takes its messages as they are, the others as text.
  function post(state, message) {
      state.element.contentWindow.postMessage(state.player === 'quickchannel' ? message : JSON.stringify(message), '*');
  }

  // Asks the player in a frame to tell what it does.
  function listen(state) {
      if (state.player === 'youtube') {
          post(state, { event: 'listening', id: state.index, channel: 'widget' });
      } else if (state.player === 'quickchannel') {
          // It answers when it is ready, and is asked for its events then.
          post(state, { method: 'ping' });
      } else {
          var events = ['play', 'pause', 'ended', 'timeupdate'];
          for (var i = 0; i < events.length; i++) {
              post(state, { method: 'addEventListener', value: events[i] });
          }
          post(state, { method: 'getVideoTitle' });
          post(state, { method: 'getDuration' });
      }
  }

  function watchFrame(state) {
      var frame = state.element;
      var address = attribute(frame, 'src');
      // YouTube tells nothing unless it is asked to in the address. Changing it loads the frame again.
      if (FRAMES.youtube.test(address) && !/[?&]enablejsapi=1/.test(address)) {
          frame.src = address + (address.indexOf('?') === -1 ? '?' : '&') + 'enablejsapi=1&origin=' + encodeURIComponent(window.location.origin);
      }
      frame.addEventListener('load', safely(function () {
          listen(state);
      }));
      safely(listen)(state);
  }

  // A video or recording is counted as seen when half of it is on the screen, or when it is played.
  function stateOf(element) {
      for (var i = 0; i < media.length; i++) {
          if (media[i].element === element) {
              return media[i];
          }
      }
      var player = playerOf(element);
      if (!player || media.length >= MAX_MEDIA_PER_PAGE || count > MAX_INDEX || ignored(element)) {
          return null;
      }
      var state = {
          element: element, index: count++, player: player, kind: element.tagName === 'AUDIO' ? 'a' : 'v', custom: 0,
          name: mediaName(element), named: !!attribute(element, 'data-rebel-media'),
          length: 0, unnamed: 0, seenAt: 0, played: 0, playing: 0, waited: 0, watched: 0, parts: 0, at: 0, sent: '', sentAt: 0
      };
      media.push(state);
      if (player !== 'html5') {
          // Quickchannel has no name to wait for: the frame has it as its title.
          state.unnamed = state.named || player === 'quickchannel' ? 0 : 1;
          setTimeout(safely(function () {
              release(state);
          }), NAME_WAIT_MS);
          watchFrame(state);
      }
      if (observer) {
          observer.observe(element);
      } else {
          seen(state);
      }
      return state;
  }

  // The name a service has for a video, unless the website gave it one.
  function rename(state, name) {
      name = String(name).substring(0, MAX_NAME);
      var changed = !state.named && name && name !== state.name;
      if (changed) {
          state.name = name;
      }
      release(state, changed);
  }

  // Sends what was held back while the name was waited for.
  function release(state, changed) {
      var held = state.unnamed;
      state.unnamed = 0;
      if ((held || changed) && state.seenAt) {
          send(state);
      }
  }

  function started(state, time) {
      state.seenAt = state.seenAt || Date.now();
      if (!state.played) {
          state.played = 1;
          state.waited = Math.round((Date.now() - state.seenAt) / 1000);
      }
      state.playing = 1;
      state.at = time;
      send(state);
  }

  // Counts the time that was played, and not the time that was jumped over.
  function progressed(state, time, maxStep) {
      var step = time - state.at;
      state.at = time;
      if (!state.playing || step <= 0 || step > maxStep) {
          return;
      }
      state.watched += step;
      state.full = state.full || inFullScreen(state.element);
      if (isFinite(state.length) && state.length > 0) {
          state.parts |= 1 << Math.min(PARTS - 1, Math.floor(time / state.length * PARTS));
      }
      if (Date.now() - state.sentAt >= SEND_EVERY_MS) {
          send(state);
      }
  }

  function stopped(state) {
      state.playing = 0;
      if (state.played) {
          send(state);
      }
  }

  function onPlay(event) {
      var state = stateOf(event.target);
      if (state && state.player === 'html5') {
          started(state, state.element.currentTime);
      }
  }

  function onTimeUpdate(event) {
      var state = stateOf(event.target);
      if (state && state.player === 'html5') {
          state.length = state.element.duration;
          progressed(state, state.element.currentTime, MAX_STEP * (state.element.playbackRate || 1));
      }
  }

  function onStop(event) {
      var state = stateOf(event.target);
      if (state && state.player === 'html5') {
          stopped(state);
      }
  }

  // Lets go of a player that is taken away or given something else to play.
  function finish(index) {
      var state = media.splice(index, 1)[0];
      if (observer && state.element) {
          observer.unobserve(state.element);
      }
      state.unnamed = 0;
      if (state.played) {
          send(state, true);
      }
  }

  // Searches the page again a little later: a website can build its players with a script, and
  // change what is on the page without loading a new one.
  function lookAgain() {
      if (looking) {
          return;
      }
      looking = 1;
      setTimeout(safely(function () {
          looking = 0;
          for (var i = media.length - 1; i >= 0; i--) {
              if (media[i].element && !document.contains(media[i].element)) {
                  finish(i);
              }
          }
          findMedia();
      }), LOOK_AGAIN_MS);
  }

  // A player that is given something else to play starts over as another video.
  function onEmptied(event) {
      for (var i = 0; i < media.length; i++) {
          if (media[i].element === event.target) {
              finish(i);
              lookAgain();
              return;
          }
      }
  }

  function onYouTube(state, data) {
      var info = data.info;
      if (!info || (data.event !== 'infoDelivery' && data.event !== 'initialDelivery')) {
          return;
      }
      if (info.duration) {
          state.length = info.duration;
      }
      if (info.videoData && info.videoData.title) {
          rename(state, info.videoData.title);
      }
      // 1 is playing, 2 is paused and 0 is ended.
      if (info.playerState === 1 && !state.playing) {
          started(state, typeof info.currentTime === 'number' ? info.currentTime : state.at);
      } else if (info.playerState === 2 || info.playerState === 0) {
          stopped(state);
      }
      if (typeof info.currentTime === 'number') {
          progressed(state, info.currentTime, MAX_STEP_FRAME);
      }
  }

  function onVimeo(state, data) {
      var at = data.data || {};
      if (data.event === 'ready') {
          listen(state);
      }
      if (data.method === 'getDuration' && data.value) {
          state.length = data.value;
      }
      if (data.method === 'getVideoTitle' && data.value) {
          rename(state, data.value);
      }
      if (at.duration) {
          state.length = at.duration;
      }
      // The player tells its progress as "playProgress", the older of its two names for it.
      if (data.event === 'play') {
          started(state, at.seconds || 0);
      } else if (data.event === 'timeupdate' || data.event === 'playProgress') {
          progressed(state, at.seconds, MAX_STEP_FRAME);
      } else if (data.event === 'pause' || data.event === 'ended') {
          stopped(state);
      }
  }

  // The events of Quickchannel come without the position, which is asked for at each of them.
  function onQuickchannel(state, data) {
      if (data.method === 'ping' && !state.asked) {
          state.asked = 1;
          var events = ['play', 'pause', 'ended', 'timeupdate', 'durationchange'];
          for (var i = 0; i < events.length; i++) {
              post(state, { method: 'on', value: events[i] });
          }
          post(state, { method: 'getDuration' });
      }
      if (data.method === 'getDuration' && data.value) {
          state.length = data.value;
      }
      if (data.method === 'getCurrentTime' && typeof data.value === 'number') {
          progressed(state, data.value, MAX_STEP_FRAME);
      }
      if (data.event === 'play') {
          started(state, state.at);
          post(state, { method: 'getCurrentTime' });
      } else if (data.event === 'timeupdate') {
          post(state, { method: 'getCurrentTime' });
      } else if (data.event === 'durationchange') {
          post(state, { method: 'getDuration' });
      } else if (data.event === 'pause' || data.event === 'ended') {
          stopped(state);
      }
  }

  // What a player in a frame tells. Anything can send a message, so only the frames that are
  // tracked are listened to.
  function onMessage(event) {
      for (var i = 0; i < media.length; i++) {
          var state = media[i];
          if (FRAMES[state.player] && !state.custom && state.element.contentWindow === event.source) {
              var data = typeof event.data === 'string' ? JSON.parse(event.data) : event.data;
              if (data && typeof data === 'object') {
                  ({ youtube: onYouTube, quickchannel: onQuickchannel }[state.player] || onVimeo)(state, data);
              }
              return;
          }
      }
  }

  function onLeave() {
      for (var i = 0; i < media.length; i++) {
          media[i].unnamed = 0;
          if (media[i].played || (media[i].seenAt && !media[i].sent)) {
              send(media[i]);
          }
      }
  }

  function onVisibilityChange() {
      if (document.visibilityState === 'hidden') {
          onLeave();
      }
  }

  function findMedia() {
      var found = document.querySelectorAll('video,audio,iframe');
      for (var i = 0; i < found.length; i++) {
          stateOf(found[i]);
      }
  }

  // A failure here must never break the player of the website.
  function safely(listener) {
      return function () {
          try {
              listener.apply(null, arguments);
          } catch (e) {
              // nothing to do
          }
      };
  }

  // For a website to report a player that is not followed by itself. Gives what to call when the
  // player is seen, played, moves on and stops, or nothing when no more players are tracked.
  function add(options) {
      options = options || {};
      var name = String(options.name || '').substring(0, MAX_NAME);
      var player = String(options.player || '').toLowerCase().replace(/[^a-z0-9]/g, '').substring(0, 20);
      if (!name || media.length >= MAX_MEDIA_PER_PAGE || count > MAX_INDEX) {
          return null;
      }
      var state = {
          element: options.element || null, index: count++, player: !player || player === 'html5' ? 'custom' : player,
          kind: options.kind === 'audio' ? 'a' : 'v', custom: 1, name: name, named: true,
          length: Number(options.length) || 0, unnamed: 0, seenAt: 0, played: 0, playing: 0, waited: 0, watched: 0, parts: 0, at: 0, sent: '', sentAt: 0
      };
      media.push(state);
      if (observer && state.element) {
          observer.observe(state.element);
      }
      return {
          seen: safely(function () {
              seen(state);
          }),
          play: safely(function (position) {
              started(state, Number(position) || 0);
          }),
          progress: safely(function (position, length) {
              state.length = Number(length) || state.length;
              progressed(state, Number(position) || 0, MAX_STEP_FRAME);
          }),
          stop: safely(function () {
              stopped(state);
          }),
          size: safely(function (width, height) {
              state.width = Math.round(Number(width)) || 0;
              state.height = Math.round(Number(height)) || 0;
          }),
          fullScreen: safely(function () {
              state.full = 1;
          })
      };
  }

  window.RebelMedia = { add: add };

  // The events of a player do not bubble, so they are caught on their way down.
  document.addEventListener('play', safely(onPlay), true);
  document.addEventListener('timeupdate', safely(onTimeUpdate), true);
  document.addEventListener('pause', safely(onStop), true);
  document.addEventListener('ended', safely(onStop), true);
  document.addEventListener('emptied', safely(onEmptied), true);
  document.addEventListener('visibilitychange', safely(onVisibilityChange));
  window.addEventListener('pagehide', safely(onLeave));
  window.addEventListener('message', safely(onMessage));

  function start() {
      findMedia();
      if (window.MutationObserver && document.body) {
          new window.MutationObserver(lookAgain).observe(document.body, { childList: true, subtree: true });
      }
  }

  if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', safely(start));
  } else {
      safely(start)();
  }
})();
