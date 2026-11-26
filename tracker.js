(function () {
  if (window.rebelMediaLoaded || !window.addEventListener || !document.querySelectorAll) {
      return;
  }
  window.rebelMediaLoaded = true;

  var MAX_MEDIA_PER_PAGE = 20;
  var MAX_NAME = 150;
  // A video or recording is cut in this many parts, to tell which of them were played.
  var PARTS = 20;
  var SEND_EVERY_MS = 15000;

  // How long a request waits for a tracker that knows its website.
  var RETRY_MS = 500;
  var MAX_RETRIES = 20;

  var media = [];
  var waiting = [];
  var retries = 0;

  function attribute(element, name) {
      return (element.getAttribute && element.getAttribute(name)) || '';
  }

  function isMedia(element) {
      return !!element && (element.tagName === 'VIDEO' || element.tagName === 'AUDIO');
  }

  // A silent video that starts by itself and can not be steered is decoration.
  function ignored(element) {
      return element.hasAttribute('data-rebel-ignore')
          || (element.muted && element.autoplay && !element.controls);
  }

  // The name of the file, so the same video in two formats is one video.
  function fileName(address) {
      var name = String(address || '').split(/[?#]/)[0].split('/').pop().replace(/\.[a-z0-9]+$/i, '');
      try {
          return decodeURIComponent(name);
      } catch (e) {
          return name;
      }
  }

  function mediaName(element) {
      var source = element.querySelector ? element.querySelector('source[src]') : null;
      return (attribute(element, 'data-rebel-media') || attribute(element, 'title') || attribute(element, 'aria-label')
          || fileName(element.currentSrc || attribute(element, 'src') || (source && attribute(source, 'src')))
          || 'unnamed').substring(0, MAX_NAME);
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
  function send(state) {
      var length = state.element.duration;
      var request = 'ca=1&rmm_n=' + encodeURIComponent(state.name)
          + '&rmm_i=' + state.index
          + '&rmm_k=' + (state.element.tagName === 'AUDIO' ? 'a' : 'v')
          + '&rmm_y=html5'
          + '&rmm_l=' + (isFinite(length) && length > 0 ? Math.round(length) : 0)
          + '&rmm_s=' + state.played
          + '&rmm_w=' + state.waited
          + '&rmm_t=' + Math.round(state.watched)
          + '&rmm_b=' + state.parts;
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

  // A video or recording is counted as seen when half of it is on the screen, or when it is played.
  function stateOf(element) {
      for (var i = 0; i < media.length; i++) {
          if (media[i].element === element) {
              return media[i];
          }
      }
      if (!isMedia(element) || media.length >= MAX_MEDIA_PER_PAGE || ignored(element)) {
          return null;
      }
      var state = { element: element, index: media.length, name: mediaName(element), seenAt: 0, played: 0, waited: 0, watched: 0, parts: 0, at: 0, sent: '', sentAt: 0 };
      media.push(state);
      if (observer) {
          observer.observe(element);
      } else {
          seen(state);
      }
      return state;
  }

  function onPlay(event) {
      var state = stateOf(event.target);
      if (!state) {
          return;
      }
      state.seenAt = state.seenAt || Date.now();
      if (!state.played) {
          state.played = 1;
          state.waited = Math.round((Date.now() - state.seenAt) / 1000);
      }
      state.at = state.element.currentTime;
      send(state);
  }

  // Counts the time that was played, and not the time that was jumped over.
  function onTimeUpdate(event) {
      var state = stateOf(event.target);
      if (!state || !state.played) {
          return;
      }
      var element = state.element;
      var step = element.currentTime - state.at;
      state.at = element.currentTime;
      if (step <= 0 || step > 2 * (element.playbackRate || 1)) {
          return;
      }
      state.watched += step;
      if (isFinite(element.duration) && element.duration > 0) {
          state.parts |= 1 << Math.min(PARTS - 1, Math.floor(element.currentTime / element.duration * PARTS));
      }
      if (Date.now() - state.sentAt >= SEND_EVERY_MS) {
          send(state);
      }
  }

  function onStop(event) {
      var state = stateOf(event.target);
      if (state && state.played) {
          send(state);
      }
  }

  function onLeave() {
      for (var i = 0; i < media.length; i++) {
          if (media[i].played) {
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
      var found = document.querySelectorAll('video,audio');
      for (var i = 0; i < found.length; i++) {
          stateOf(found[i]);
      }
  }

  // A failure here must never break the player of the website.
  function safely(listener) {
      return function (event) {
          try {
              listener(event);
          } catch (e) {
              // nothing to do
          }
      };
  }

  // The events of a player do not bubble, so they are caught on their way down.
  document.addEventListener('play', safely(onPlay), true);
  document.addEventListener('timeupdate', safely(onTimeUpdate), true);
  document.addEventListener('pause', safely(onStop), true);
  document.addEventListener('ended', safely(onStop), true);
  document.addEventListener('visibilitychange', safely(onVisibilityChange));
  window.addEventListener('pagehide', safely(onLeave));

  if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', safely(findMedia));
  } else {
      safely(findMedia)();
  }
})();
