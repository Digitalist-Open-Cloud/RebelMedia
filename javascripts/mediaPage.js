/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

(function () {
    var SVG = 'http://www.w3.org/2000/svg';
    // The parts a video or recording is cut in, as the tracker and the archive have them.
    var PARTS = 20;
    // The parts that begin halfway and a tenth in.
    var HALF = 10;
    var TENTH = 2;
    var LIVE_EVERY_MS = 15000;

    function el(tag, className, text) {
        var element = document.createElement(tag);
        element.className = className || '';
        if (text !== undefined) {
            element.textContent = text;
        }
        return element;
    }

    function svg(tag, attributes, text) {
        var element = document.createElementNS(SVG, tag);
        Object.keys(attributes).forEach(function (name) {
            element.setAttribute(name, attributes[name]);
        });
        if (text !== undefined) {
            element.textContent = text;
        }
        return element;
    }

    function number(value) {
        return window.CoreHome.NumberFormatter.formatNumber(value, 0);
    }

    function percent(share) {
        return number(100 * share) + '%';
    }

    function time(seconds) {
        seconds = Math.round(seconds);
        var hours = Math.floor(seconds / 3600);
        var minutes = Math.floor(seconds % 3600 / 60);
        var two = function (value) { return (value < 10 ? '0' : '') + value; };
        return (hours ? hours + ':' + two(minutes) : minutes) + ':' + two(seconds % 60);
    }

    // The share of the plays that had each part. A part can be played more than once in a page
    // view but is counted once.
    function still(row) {
        var shares = [];
        for (var part = 0; part < PARTS; part++) {
            shares.push(row.nb_media_plays ? Math.min(1, (row['nb_media_part_' + part] || 0) / row.nb_media_plays) : 0);
        }
        return shares;
    }

    // All videos and recordings as if they were one.
    function sum(rows) {
        var all = { nb_media_impressions: 0, nb_media_plays: 0 };
        rows.forEach(function (row) {
            Object.keys(row).forEach(function (column) {
                if (/^nb_/.test(column)) {
                    all[column] = (all[column] || 0) + row[column];
                }
            });
        });
        return all;
    }

    // The sum is not in the answer, the average of the plays is.
    function timeTotal(row) {
        return (row.avg_media_time_watched || 0) * (row.nb_media_plays || 0);
    }

    function polyline(shares, className, x, y) {
        return svg('polyline', { 'class': className, points: shares.map(function (share, part) { return x(part) + ',' + y(share); }).join(' ') });
    }

    function drawTiles(root, rows) {
        var texts = root.rebelMedia.texts;
        var all = sum(rows);
        var shares = still(all);
        var box = root.querySelector('.rebelMediaTiles');
        box.textContent = '';
        var tiles = [[all.nb_media_impressions ? all.nb_media_plays / all.nb_media_impressions : 0, texts.tilePlayed], [shares[HALF], texts.tileHalf], [shares[PARTS - 1], texts.tileEnd]]
            .map(function (one) { return [number(100 * one[0]), one[1]]; });
        // What only one kind has something to say about.
        if (root.rebelMedia.kind === 'video' && all.nb_media_plays) {
            tiles.push([number(100 * (all.nb_media_fullscreen || 0) / all.nb_media_plays), texts.tileFullScreen]);
        }
        if (root.rebelMedia.kind === 'audio') {
            tiles.push([time(rows.reduce(function (total, row) { return total + timeTotal(row); }, 0)), texts.tileTimeTotal]);
        }
        tiles.forEach(function (one) {
            var tile = box.appendChild(el('div', 'rebelMediaTile'));
            tile.appendChild(el('strong', '', one[0]));
            tile.appendChild(el('span', '', one[1]));
        });

        var say = root.querySelector('.rebelMediaSay');
        say.textContent = '';
        var by = function (list, value) {
            return list.slice().sort(function (a, b) { return value(b) - value(a); })[0];
        };
        var unplayed = by(rows, function (row) { return row.nb_media_impressions - row.nb_media_plays; });
        if (unplayed.nb_media_impressions > unplayed.nb_media_plays) {
            say.appendChild(el('p', '', texts.sayUnplayed.replace('%1$s', unplayed.label).replace('%2$s', number(unplayed.nb_media_impressions))
                .replace('%3$s', percent(unplayed.nb_media_plays / unplayed.nb_media_impressions))));
        }
        var played = rows.filter(function (row) { return row.nb_media_plays && row.media_length; });
        var lost = by(played, function (row) { return -still(row)[TENTH]; });
        var kept = by(played, function (row) { return still(row)[PARTS - 1]; });
        if (played.length > 1 && lost !== kept) {
            say.appendChild(el('p', '', texts.sayLost.replace('%1$s', lost.label).replace('%2$s', percent(1 - still(lost)[TENTH]))));
            say.appendChild(el('p', '', texts.sayKept.replace('%1$s', kept.label).replace('%2$s', percent(still(kept)[PARTS - 1]))));
        }
    }

    function drawList(root, rows) {
        var state = root.rebelMedia;
        var texts = state.texts;
        var table = root.querySelector('.rebelMediaList');
        table.textContent = '';

        var head = table.appendChild(el('thead')).appendChild(el('tr'));
        var more = { video: texts.fullScreen, audio: texts.timeTotal }[state.kind];
        [texts.name, texts.seen, texts.played, texts.plays, texts.timeWatched, texts.finished].concat(more ? [more] : [], [texts.stillWatching]).forEach(function (text) {
            head.appendChild(el('th', '', text));
        });

        var body = table.appendChild(el('tbody'));
        rows.forEach(function (row, index) {
            var tr = body.appendChild(el('tr'));
            tr.setAttribute('tabindex', '0');
            tr.setAttribute('aria-selected', index === state.picked ? 'true' : 'false');

            var name = tr.appendChild(el('td'));
            name.appendChild(el('strong', '', row.label));
            name.appendChild(el('small', '', (state.kind ? [] : [texts[row.media_kind]]).concat(row.media_length ? [time(row.media_length)] : []).join(' · ')));

            tr.appendChild(el('td', '', number(row.nb_media_impressions)));
            var rate = tr.appendChild(el('td', '', percent(row.media_play_rate)));
            rate.appendChild(el('span', 'rebelMediaBar')).appendChild(el('i')).style.width = 100 * row.media_play_rate + '%';
            tr.appendChild(el('td', '', number(row.nb_media_plays)));
            tr.appendChild(el('td', '', row.nb_media_plays ? time(row.avg_media_time_watched) : ''));
            tr.appendChild(el('td', '', row.nb_media_plays && row.media_length ? percent(row.media_finish_rate) : ''));
            if (state.kind === 'video') {
                tr.appendChild(el('td', '', row.nb_media_plays ? percent((row.nb_media_fullscreen || 0) / row.nb_media_plays) : ''));
            } else if (state.kind === 'audio') {
                tr.appendChild(el('td', '', row.nb_media_plays ? time(timeTotal(row)) : ''));
            }

            var spark = tr.appendChild(el('td'));
            if (row.nb_media_plays && row.media_length) {
                var chart = spark.appendChild(svg('svg', { viewBox: '0 0 96 26', 'aria-hidden': 'true' }));
                chart.appendChild(polyline(still(row), index === state.picked ? 'rebelMediaOne' : 'rebelMediaSpark',
                    function (part) { return 2 + part * 92 / (PARTS - 1); }, function (share) { return 24 - 22 * share; }));
            }

            var pick = function () {
                state.picked = index;
                draw(root);
            };
            tr.addEventListener('click', pick);
            tr.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    pick();
                }
            });
        });
    }

    function drawCurve(root, rows) {
        var state = root.rebelMedia;
        var picked = rows[state.picked];
        var width = 640;
        var height = 210;
        var left = 44;
        var right = 16;
        var top = 10;
        var bottom = 24;
        var x = function (part) { return left + part * (width - left - right) / (PARTS - 1); };
        var y = function (share) { return top + (height - top - bottom) * (1 - share); };
        // Where a part begins: as time when the length is known.
        var at = function (part) { return picked.media_length ? time(picked.media_length * part / PARTS) : percent(part / PARTS); };

        var chart = svg('svg', { viewBox: '0 0 ' + width + ' ' + height, role: 'img', 'aria-label': state.texts.stillWatching + ': ' + picked.label });
        [0, 0.5, 1].forEach(function (share) {
            chart.appendChild(svg('line', { x1: left, x2: width - right, y1: y(share), y2: y(share), 'class': 'rebelMediaAxis' }));
            chart.appendChild(svg('text', { x: left - 6, y: y(share) + 4, 'text-anchor': 'end' }, percent(share)));
        });
        [0, 4, 8, 12, 16, PARTS - 1].forEach(function (part) {
            chart.appendChild(svg('text', { x: x(part), y: height - 6, 'text-anchor': part === 0 ? 'start' : part === PARTS - 1 ? 'end' : 'middle' }, at(part)));
        });
        [['rebelMediaAll', still(sum(rows))], ['rebelMediaOne', still(picked)]].forEach(function (line) {
            chart.appendChild(polyline(line[1], line[0], x, y));
            line[1].forEach(function (share, part) {
                var dot = chart.appendChild(svg('circle', { 'class': line[0], cx: x(part), cy: y(share), r: 3 }));
                dot.appendChild(svg('title', {}, state.texts.stillAt.replace('%1$s', at(part)).replace('%2$s', percent(share))));
            });
        });

        var box = root.querySelector('.rebelMediaCurve');
        box.textContent = '';
        box.appendChild(chart);
        root.querySelector('.rebelMediaPicked').textContent = picked.label;
        root.querySelector('.rebelMediaPickedName').textContent = picked.label;
    }

    // Asks the API. An answer that comes after another row was picked is dropped.
    function ask(root, method, parameters, callback) {
        var state = root.rebelMedia;
        var asked = state.asked;
        var ajax = new window.ajaxHelper();
        parameters.module = 'API';
        parameters.method = 'RebelMedia.' + method;
        parameters.format = 'json';
        parameters.format_metrics = 0;
        ajax.addParams(parameters, 'get');
        ajax.setFormat('json');
        ajax.setCallback(function (answer) {
            if (state.asked === asked && answer && answer.result !== 'error') {
                callback(answer);
            }
        });
        ajax.send();
    }

    // The plays of the picked video in each of the latest periods, as bars.
    function drawOverTime(root, periods) {
        var names = Object.keys(periods);
        var plays = names.map(function (name) { return periods[name][0] ? periods[name][0].nb_media_plays : 0; });
        var max = Math.max.apply(null, plays) || 1;
        var width = 320;
        var height = 110;
        var bottom = 18;
        var step = width / names.length;

        var chart = svg('svg', { viewBox: '0 0 ' + width + ' ' + height, role: 'img' });
        names.forEach(function (name, index) {
            var bar = (height - bottom - 4) * plays[index] / max;
            var rect = chart.appendChild(svg('rect', { x: index * step + 2, y: height - bottom - bar, width: step - 4, height: Math.max(bar, 1), rx: 2 }));
            rect.appendChild(svg('title', {}, name + ': ' + number(plays[index])));
        });
        chart.appendChild(svg('text', { x: 2, y: height - 4 }, names[0]));
        chart.appendChild(svg('text', { x: width - 2, y: height - 4, 'text-anchor': 'end' }, names[names.length - 1]));

        var box = root.querySelector('.rebelMediaBars');
        box.textContent = '';
        box.appendChild(chart);
    }

    // The pages, the kinds of device or the sizes of the picture of the picked video, as a small
    // table. The sizes are known of plays only.
    function drawBreakdown(root, selector, heading, rows, playsOnly) {
        var texts = root.rebelMedia.texts;
        var table = root.querySelector(selector);
        table.textContent = '';
        var head = table.appendChild(el('thead')).appendChild(el('tr'));
        (playsOnly ? [heading, texts.plays] : [heading, texts.seen, texts.played, texts.plays]).forEach(function (text) {
            head.appendChild(el('th', '', text));
        });
        var body = table.appendChild(el('tbody'));
        rows.forEach(function (row) {
            var tr = body.appendChild(el('tr'));
            tr.appendChild(el('td', '', window.piwikHelper.htmlDecode(String(row.label))));
            if (!playsOnly) {
                tr.appendChild(el('td', '', number(row.nb_media_impressions)));
                tr.appendChild(el('td', '', row.nb_media_impressions ? percent(row.nb_media_plays / row.nb_media_impressions) : ''));
            }
            tr.appendChild(el('td', '', number(row.nb_media_plays)));
        });
    }

    // Who played a broadcast in each minute, by the clock. The answer has the minutes someone
    // played in; the ones between them are filled in.
    function drawClock(root, picked, rows) {
        var texts = root.rebelMedia.texts;
        var stamp = function (label) { return Date.parse(label.replace(' ', 'T') + ':00Z') / 60000; };
        var clock = function (minute) { return new Date(minute * 60000).toISOString().substring(11, 16); };
        var counts = {};
        rows.forEach(function (row) { counts[stamp(row.label)] = row.nb_media_viewers; });
        var first = stamp(rows[0].label);
        // ponytail: one curve from the first minute to the last. Two broadcasts of one name in
        // a period are drawn with what is between them; a curve for each if that is asked for.
        var last = Math.min(stamp(rows[rows.length - 1].label), first + 24 * 60);
        var viewers = [];
        for (var minute = first; minute <= last; minute++) {
            viewers.push(counts[minute] || 0);
        }
        var most = Math.max.apply(null, viewers);

        var tiles = root.querySelector('.rebelMediaClockTiles');
        tiles.textContent = '';
        [[number(most), texts.tilePeak.replace('%s', clock(first + viewers.indexOf(most)))], [number(picked.nb_media_plays), texts.tileWatchedSome],
            [time(picked.avg_media_time_watched), texts.tileWatchedAverage]].forEach(function (one) {
            var tile = tiles.appendChild(el('div', 'rebelMediaTile'));
            tile.appendChild(el('strong', '', one[0]));
            tile.appendChild(el('span', '', one[1]));
        });

        var width = 640;
        var height = 210;
        var left = 44;
        var right = 16;
        var top = 10;
        var bottom = 24;
        var x = function (index) { return left + index * (width - left - right) / Math.max(1, viewers.length - 1); };
        var y = function (count) { return top + (height - top - bottom) * (1 - count / most); };
        var chart = svg('svg', { viewBox: '0 0 ' + width + ' ' + height, role: 'img', 'aria-label': picked.label });
        [0, 0.5, 1].forEach(function (share) {
            chart.appendChild(svg('line', { x1: left, x2: width - right, y1: y(most * share), y2: y(most * share), 'class': 'rebelMediaAxis' }));
            if (Number.isInteger(most * share)) {
                chart.appendChild(svg('text', { x: left - 6, y: y(most * share) + 4, 'text-anchor': 'end' }, number(most * share)));
            }
        });
        [0, 0.25, 0.5, 0.75, 1].forEach(function (share) {
            var index = Math.round((viewers.length - 1) * share);
            chart.appendChild(svg('text', { x: x(index), y: height - 6, 'text-anchor': share === 0 ? 'start' : share === 1 ? 'end' : 'middle' }, clock(first + index)));
        });
        var points = viewers.map(function (count, index) { return x(index) + ',' + y(count); });
        chart.appendChild(svg('polygon', { 'class': 'rebelMediaArea', points: x(0) + ',' + y(0) + ' ' + points.join(' ') + ' ' + x(viewers.length - 1) + ',' + y(0) }));
        chart.appendChild(svg('polyline', { 'class': 'rebelMediaOne', points: points.join(' ') }));
        viewers.forEach(function (count, index) {
            var dot = chart.appendChild(svg('circle', { 'class': 'rebelMediaOne', cx: x(index), cy: y(count), r: viewers.length > 60 ? 1.5 : 3 }));
            dot.appendChild(svg('title', {}, texts.viewersAt.replace('%1$s', clock(first + index)).replace('%2$s', number(count))));
        });

        var box = root.querySelector('.rebelMediaClock');
        box.textContent = '';
        box.appendChild(chart);
    }

    function loadDetail(root) {
        var state = root.rebelMedia;
        var picked = state.rows[state.picked];
        var overTime = root.getAttribute('data-over-time');
        state.asked++;
        // A broadcast has no length and so no parts: it gets its viewers by the clock instead.
        var broadcast = !picked.media_length && picked.nb_media_plays > 0;
        root.querySelector('.rebelMediaStill').hidden = broadcast;
        root.querySelector('.rebelMediaClockBox').hidden = true;
        if (broadcast) {
            ask(root, 'getViewers', { name: picked.label, filter_limit: -1 }, function (minutes) {
                if (Array.isArray(minutes) && minutes.length) {
                    root.querySelector('.rebelMediaClockBox').hidden = false;
                    drawClock(root, picked, minutes);
                }
            });
        }
        root.querySelector('.rebelMediaBars').textContent = '';
        root.querySelector('.rebelMediaPages').textContent = '';
        root.querySelector('.rebelMediaDevices').textContent = '';
        root.querySelector('.rebelMediaSizes').textContent = '';
        root.querySelector('.rebelMediaSizesBox').hidden = true;
        var facts = [];
        if (picked.nb_media_plays) {
            facts.push(state.texts.pressPlayAfter.replace('%s', time(picked.avg_media_time_to_play)));
        }
        if (picked.nb_media_fullscreen) {
            facts.push(state.texts.inFullScreen.replace('%s', percent(picked.nb_media_fullscreen / picked.nb_media_plays)));
        }
        root.querySelector('.rebelMediaPickedFacts').textContent = facts.join(' ');

        root.querySelector('.rebelMediaOverTime').hidden = !overTime;
        if (overTime) {
            ask(root, 'getMedia', { date: overTime, label: picked.label }, function (periods) {
                drawOverTime(root, periods);
            });
        }
        if (picked.idsubdatatable) {
            ask(root, 'getPages', { idSubtable: picked.idsubdatatable, filter_limit: 10 }, function (pages) {
                drawBreakdown(root, '.rebelMediaPages', state.texts.page, pages);
            });
        }
        ask(root, 'getDevices', { name: picked.label }, function (devices) {
            drawBreakdown(root, '.rebelMediaDevices', state.texts.device, devices);
        });
        ask(root, 'getSizes', { name: picked.label, filter_limit: 10 }, function (sizes) {
            root.querySelector('.rebelMediaSizesBox').hidden = !sizes.length;
            drawBreakdown(root, '.rebelMediaSizes', state.texts.size, sizes, true);
        });
    }

    function draw(root) {
        var rows = root.rebelMedia.rows;
        var report = root.querySelector('.rebelMediaReport');
        var hint = root.querySelector('.rebelMediaHint');
        if (hint) {
            hint.remove();
        }
        report.hidden = !rows.length;
        if (!rows.length) {
            root.appendChild(el('p', 'rebelMediaHint', root.rebelMedia.texts.noData));
            return;
        }

        drawTiles(root, rows);
        drawList(root, rows);
        drawCurve(root, rows);
        loadDetail(root);
    }

    function start(root) {
        var state = root.rebelMedia = { texts: JSON.parse(root.getAttribute('data-texts')), kind: root.getAttribute('data-kind'), rows: [], picked: 0, asked: 0 };
        var ajax = new window.ajaxHelper();
        // The rates as numbers and not as texts.
        ajax.addParams({ module: 'API', method: 'RebelMedia.getMedia', format: 'json', format_metrics: 0, filter_limit: 100 }, 'get');
        ajax.setFormat('json');
        ajax.setCallback(function (rows) {
            if (!Array.isArray(rows)) {
                return;
            }
            rows = rows.filter(function (row) { return !state.kind || row.media_kind === state.kind; });
            rows.forEach(function (row) {
                // Matomo stores what the tracker receives encoded for HTML.
                row.label = window.piwikHelper.htmlDecode(String(row.label));
            });
            state.rows = rows;
            // The curve starts with the most seen that was played.
            state.picked = Math.max(0, rows.findIndex(function (row) { return row.nb_media_plays && row.media_length; }));
            draw(root);
        });
        ajax.send();
    }

    function drawLive(root, live) {
        var texts = root.rebelMedia.texts;
        var tiles = root.querySelector('.rebelMediaTiles');
        tiles.textContent = '';
        [[live.playing, texts.tileNowPlaying, 'rebelMediaTile rebelMediaTileLive'], [live.started, texts.tileNowStarted],
            [live.media.filter(function (row) { return row.playing; }).length, texts.tileNowMedia]].forEach(function (one) {
            var tile = tiles.appendChild(el('div', one[2] || 'rebelMediaTile'));
            tile.appendChild(el('strong', '', number(one[0])));
            tile.appendChild(el('span', '', one[1]));
        });

        var width = 900;
        var height = 110;
        var step = width / live.minutes.length;
        var max = Math.max.apply(null, live.minutes) || 1;
        var chart = svg('svg', { viewBox: '0 0 ' + width + ' ' + height, role: 'img' });
        live.minutes.forEach(function (count, index) {
            var bar = 84 * count / max;
            var rect = chart.appendChild(svg('rect', { x: index * step + 2, y: 88 - bar, width: step - 4, height: Math.max(bar, 1), rx: 2 }));
            rect.appendChild(svg('title', {}, texts.minutesAgo.replace('%s', live.minutes.length - index) + ': ' + number(count)));
        });
        chart.appendChild(svg('text', { x: 2, y: height - 6 }, texts.minutesAgo.replace('%s', live.minutes.length)));
        chart.appendChild(svg('text', { x: width - 2, y: height - 6, 'text-anchor': 'end' }, texts.now));
        var bars = root.querySelector('.rebelMediaBars');
        bars.textContent = '';
        bars.appendChild(chart);

        root.querySelector('.rebelMediaNowPlayed').hidden = !live.media.length;
        root.querySelector('.rebelMediaHint').hidden = !!live.media.length;
        var table = root.querySelector('.rebelMediaNowList');
        table.textContent = '';
        var head = table.appendChild(el('thead')).appendChild(el('tr'));
        [texts.name, texts.playingNow, '', texts.startedLately].forEach(function (text) {
            head.appendChild(el('th', '', text));
        });
        var body = table.appendChild(el('tbody'));
        var most = Math.max.apply(null, live.media.map(function (row) { return row.playing; })) || 1;
        live.media.forEach(function (row) {
            var tr = body.appendChild(el('tr'));
            var name = tr.appendChild(el('td'));
            name.appendChild(el('strong', '', window.piwikHelper.htmlDecode(String(row.label))));
            if (!row.length && row.playing) {
                name.appendChild(el('span', 'rebelMediaLive', texts.live));
            }
            name.appendChild(el('small', '', texts[row.kind] + ' · ' + (row.length ? time(row.length) : texts.broadcast)));
            tr.appendChild(el('td', '', number(row.playing)));
            tr.appendChild(el('td')).appendChild(el('span', 'rebelMediaBar')).appendChild(el('i')).style.width = 100 * row.playing / most + '%';
            tr.appendChild(el('td', '', number(row.started)));
        });
    }

    // Asks again as long as the page is shown.
    function startLive(root) {
        root.rebelMedia = { texts: JSON.parse(root.getAttribute('data-texts')) };
        var load = function () {
            if (!document.body.contains(root)) {
                return;
            }
            var ajax = new window.ajaxHelper();
            ajax.addParams({ module: 'API', method: 'RebelMedia.getLive', format: 'json' }, 'get');
            ajax.setFormat('json');
            ajax.setCallback(function (live) {
                if (live && Array.isArray(live.minutes)) {
                    drawLive(root, live);
                }
            });
            ajax.send();
            setTimeout(load, LIVE_EVERY_MS);
        };
        load();
    }

    // Matomo puts the widget in the page after it has loaded, and again when the date changes.
    function startAll() {
        document.querySelectorAll('.rebelMedia:not([data-started])').forEach(function (root) {
            root.setAttribute('data-started', '1');
            (root.hasAttribute('data-live') ? startLive : start)(root);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        startAll();
        new MutationObserver(startAll).observe(document.body, { childList: true, subtree: true });
    });
})();
