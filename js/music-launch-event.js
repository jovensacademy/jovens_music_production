/* =========================================================
   Music Launch Event landing page — page-specific behaviour
   Every selector is scoped to .music-launch-page and its sections.
   ========================================================= */
/* ---------------------------------------------------------
   AUDIO FILES — edit these two paths to change the Before/After tracks.
   (data-audio-before / data-audio-after on the section override them.)
   --------------------------------------------------------- */
var musicLaunchAudioSources = {
    before: '/audio/before-audio.mp3',
    after: '/audio/after-audio.mp3'
};

function musicLaunchInit() {
    'use strict';

    var page = document.querySelector('.music-launch-page');
    if (!page) return;

    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------------------------------------------------------
       Missing images: hide the element instead of showing a broken-image icon.
       A warning names each missing file so it is easy to fix.
       --------------------------------------------------------- */
    function markMissing(img) {
        if (img.classList.contains('music-launch-img-missing')) return;
        img.classList.add('music-launch-img-missing');
        if (window.console) console.warn('[music-launch] Missing image: ' + img.getAttribute('src'));
    }
    page.querySelectorAll('img').forEach(function (img) {
        if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) markMissing(img);
        img.addEventListener('error', function () { markMissing(img); });
        img.addEventListener('load', function () { img.classList.remove('music-launch-img-missing'); });
    });

    /* ---------------------------------------------------------
       AOS (skipped if the project already initialised it)
       --------------------------------------------------------- */
    if (window.AOS && !window.__musicLaunchAosInit) {
        window.__musicLaunchAosInit = true;
        AOS.init({ duration: 800, easing: 'ease-out-cubic', once: true, mirror: false, offset: 60, disable: reduceMotion });
    }

    /* ---------------------------------------------------------
       Swiper: instructors (independent instance)
       --------------------------------------------------------- */
    function initInstructors() {
        var section = page.querySelector('.music-launch-instructors-section-main');
        if (!section || !window.Swiper) return;
        var slider = section.querySelector('.music-launch-instructors-swiper');
        var fill = section.querySelector('.music-launch-instructors-section-main__progress-fill');

        // Progress line = share of the cards seen so far (visible cards / total)
        function updateProgress(swiper) {
            var total = swiper.slides.length || 1;
            var perView = swiper.params.slidesPerView === 'auto' ? 1 : swiper.params.slidesPerView;
            var ratio = Math.min(1, (swiper.activeIndex + perView) / total);
            if (fill) fill.style.setProperty('--ml-progress', ratio.toFixed(4));
            // arrows + progress only make sense when cards overflow (Figma desktop: 3 cards, no controls)
            section.classList.toggle('is-locked', !!swiper.isLocked);
        }

        new Swiper(slider, {
            slidesPerView: 1,
            spaceBetween: 20,
            speed: reduceMotion ? 0 : 700,
            grabCursor: true,
            watchOverflow: true,
            keyboard: { enabled: true, onlyInViewport: true },
            breakpoints: {
                576: { slidesPerView: 2, spaceBetween: 22 },
                992: { slidesPerView: 3, spaceBetween: 26 }
            },
            a11y: {
                enabled: true,
                prevSlideMessage: 'Previous instructor',
                nextSlideMessage: 'Next instructor',
                slideLabelMessage: 'Instructor {{index}} of {{slidesLength}}'
            },
            navigation: {
                prevEl: section.querySelector('.music-launch-instructors-prev'),
                nextEl: section.querySelector('.music-launch-instructors-next')
            },
            on: {
                init: updateProgress,
                slideChange: updateProgress,
                resize: updateProgress,
                breakpoint: function (sw) { setTimeout(function () { updateProgress(sw); }, 0); },
                lock: updateProgress,
                unlock: updateProgress
            }
        });
    }

    /* ---------------------------------------------------------
       Sticky header height -> CSS variable (used for the sticky Learn image offset)
       --------------------------------------------------------- */
    function initHeaderHeight() {
        var header = document.querySelector('.music-launch-header-main');
        if (!header) return;
        function set() { page.style.setProperty('--ml-header-height', header.offsetHeight + 'px'); }
        set();
        if ('ResizeObserver' in window) new ResizeObserver(set).observe(header);
        else window.addEventListener('resize', set);
    }

    /* ---------------------------------------------------------
       Overview tiles ("Everything you need to make real music")
       - the first tile is gold by default
       - hovering another tile makes it gold and the first tile dark (one gold tile at a time)
       - leaving the four-tile grid restores the first tile
       - on touch screens a tap selects a tile; tapping outside the grid restores the first tile
       --------------------------------------------------------- */
    function initOverviewTiles() {
        var grid = page.querySelector('.music-launch-overview-section-main__grid');
        if (!grid) return;
        var tiles = Array.prototype.slice.call(grid.querySelectorAll('.music-launch-overview-section-main__tile'));
        var home = grid.querySelector('.music-launch-overview-section-main__tile--gold') || tiles[0];
        function activate(tile) { tiles.forEach(function (t) { t.classList.toggle('is-active', t === tile); }); }
        tiles.forEach(function (tile) {
            tile.addEventListener('pointerenter', function () { activate(tile); });
        });
        grid.addEventListener('pointerleave', function (e) {
            if (e.pointerType === 'mouse' || e.pointerType === 'pen') activate(home);
        });
        document.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'touch' && !grid.contains(e.target)) activate(home);
        });
        activate(home);
    }

    /* ---------------------------------------------------------
       What You'll Learn & Master: scroll-based highlight
       - all topics are always shown (no tabs); the image on the right never changes
       - while scrolling, the topic crossing the reading line (45% down the screen) is highlighted,
         going 01 -> 05 downwards and back upwards
       - hovering a topic highlights it; when the pointer leaves the list the highlight
         goes back to the topic that matches the scroll position
       - only one topic is highlighted at a time
       --------------------------------------------------------- */
    function initLearn() {
        var section = page.querySelector('.music-launch-learn-section-main');
        if (!section) return;
        var list = section.querySelector('.music-launch-learn-section-main__list');
        var items = Array.prototype.slice.call(section.querySelectorAll('.music-launch-learn-section-main__item'));
        if (!items.length) return;
        var scrollIndex = 0, hoverIndex = null, shown = -1, ticking = false;

        function render() {
            var index = hoverIndex !== null ? hoverIndex : scrollIndex;
            if (index === shown) return;
            shown = index;
            items.forEach(function (item, i) { item.classList.toggle('is-active', i === index); });
        }
        function measure() {
            ticking = false;
            var line = window.innerHeight * 0.45;
            var index = 0;
            for (var i = 0; i < items.length; i++) {
                if (items[i].getBoundingClientRect().top <= line) index = i; else break;
            }
            scrollIndex = index;
            render();
        }
        function onScroll() {
            if (!ticking) { ticking = true; window.requestAnimationFrame(measure); }
        }

        items.forEach(function (item, i) {
            item.addEventListener('pointerenter', function (e) {
                if (e.pointerType === 'touch') return; // a finger on the screen while scrolling is not a hover
                hoverIndex = i; render();
            });
        });
        list.addEventListener('pointerleave', function () { hoverIndex = null; measure(); });

        // Listen to scrolling only while the section is near the screen (Intersection Observer)
        if ('IntersectionObserver' in window) {
            var listening = false;
            new IntersectionObserver(function (entries) {
                var near = entries[0].isIntersecting;
                if (near && !listening) { window.addEventListener('scroll', onScroll, { passive: true }); listening = true; }
                else if (!near && listening) { window.removeEventListener('scroll', onScroll); listening = false; }
                measure();
            }, { rootMargin: '200px 0px' }).observe(section);
        } else {
            window.addEventListener('scroll', onScroll, { passive: true });
        }
        window.addEventListener('resize', onScroll);
        measure();
    }

    /* ---------------------------------------------------------
       Project cards: mini players
       - each card plays its data-project-audio file
       - previous / next jump to the neighbouring card's sample
       - only one sound plays on the page at a time (also pauses the Before/After player)
       --------------------------------------------------------- */
    function initProjects() {
        var cards = Array.prototype.slice.call(page.querySelectorAll('.music-launch-project-card[data-project-audio]'));
        if (!cards.length) return;
        var audio = new Audio();
        audio.preload = 'none';
        var currentIndex = -1;

        function playBtnOf(card) { return card.querySelector('[data-project-play]'); }
        function setCardState(index, playing) {
            cards.forEach(function (card, i) {
                var on = i === index && playing;
                card.classList.toggle('is-playing', on);
                var btn = playBtnOf(card);
                var icon = btn.querySelector('i');
                var title = card.querySelector('.music-launch-project-card__title').textContent;
                icon.className = 'fa-solid ' + (on ? 'fa-pause' : 'fa-play');
                btn.setAttribute('aria-label', (on ? 'Pause ' : 'Play ') + title + ' sample');
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        }
        function load(index) {
            currentIndex = index;
            audio.src = cards[index].getAttribute('data-project-audio');
        }
        function playIndex(index) {
            if (index !== currentIndex) load(index);
            document.dispatchEvent(new CustomEvent('music-launch:exclusive-play', { detail: { source: audio } }));
            var p = audio.play();
            if (p && p.catch) p.catch(function () { setCardState(currentIndex, false); });
        }
        audio.addEventListener('play', function () { setCardState(currentIndex, true); });
        audio.addEventListener('pause', function () { setCardState(currentIndex, false); });
        audio.addEventListener('ended', function () { audio.currentTime = 0; setCardState(currentIndex, false); });
        audio.addEventListener('error', function () {
            if (currentIndex < 0) return;
            var btn = playBtnOf(cards[currentIndex]);
            btn.setAttribute('aria-disabled', 'true');
            setCardState(currentIndex, false);
        });
        document.addEventListener('music-launch:exclusive-play', function (e) {
            if (e.detail && e.detail.source !== audio && !audio.paused) audio.pause();
        });

        cards.forEach(function (card, i) {
            playBtnOf(card).addEventListener('click', function () {
                if (this.getAttribute('aria-disabled') === 'true') return;
                if (i === currentIndex && !audio.paused) audio.pause(); else playIndex(i);
            });
            card.querySelector('[data-project-prev]').addEventListener('click', function () {
                playIndex((i - 1 + cards.length) % cards.length);
                playBtnOf(cards[currentIndex]).focus();
            });
            card.querySelector('[data-project-next]').addEventListener('click', function () {
                playIndex((i + 1) % cards.length);
                playBtnOf(cards[currentIndex]).focus();
            });
        });
        window.MusicLaunchProjects = { audio: audio, play: playIndex };
    }

    /* ---------------------------------------------------------
       Swiper: webinars (independent instance, clickable capsule pagination)
       --------------------------------------------------------- */
    function initWebinars() {
        var section = page.querySelector('.music-launch-webinars-section-main');
        if (!section || !window.Swiper) return;
        var slider = section.querySelector('.music-launch-webinars-swiper');
        var slides = slider.querySelectorAll('.swiper-slide').length;

        var many = slides > 1;
        new Swiper(slider, {
            slidesPerView: 1,
            spaceBetween: 30,
            speed: reduceMotion ? 0 : 700,
            loop: many,
            grabCursor: many,
            allowTouchMove: many,
            watchOverflow: false,
            keyboard: { enabled: true, onlyInViewport: true },
            a11y: { enabled: true, slideLabelMessage: 'Webinar {{index}} of {{slidesLength}}' },
            pagination: {
                el: section.querySelector('.music-launch-webinars-section-main__pagination'),
                clickable: true,
                bulletElement: 'button'
            },
            // 5-second autoplay that pauses while the pointer is over the card
            // (switched off for visitors who ask for reduced motion)
            autoplay: many && !reduceMotion ? { delay: 5000, pauseOnMouseEnter: true, disableOnInteraction: false } : false
        });
    }

    /* ---------------------------------------------------------
       Before / After audio: one continuous playback
       - centre button is the only control (play / pause / resume)
       - plays BEFORE (raw) first: waveform 0% -> 50%
       - when it ends, AFTER (produced) starts automatically: 50% -> 100%
       - at the end the player resets to the start (Before again)
       - Before/After pills are status indicators only
       - left half of the waveform = raw file, right half = produced file
       --------------------------------------------------------- */
    function initAudio() {
        var section = page.querySelector('.music-launch-audio-section-main');
        if (!section) return null;

        var player = section.querySelector('.music-launch-audio-section-main__player');
        var playBtn = section.querySelector('.music-launch-audio-section-main__play-button');
        var playIcon = playBtn.querySelector('i');
        var indicators = section.querySelectorAll('[data-audio-track]');
        var halves = section.querySelectorAll('[data-audio-half]');
        var status = section.querySelector('[data-audio-status]');
        var ORDER = ['before', 'after'];
        var LABELS = { before: 'raw audio', after: 'produced audio' };
        var BAR_STEP = 31; // Figma spacing between bars, in px (updated design)

        var fallback = [];
        halves.forEach(function (half) {
            fallback.push((half.getAttribute('data-fallback') || '').split(',').map(parseFloat));
        });

        var tracks = {};
        var current = null;
        var rafId = null;

        ORDER.forEach(function (name, index) {
            var audio = new Audio();
            audio.preload = 'auto'; // both files are buffered up front for a gap-free hand-over
            var track = { name: name, index: index, audio: audio, src: '', peaks: null, available: null, decoding: null };
            tracks[name] = track;

            audio.addEventListener('loadedmetadata', function () { track.available = true; refreshState(); paint(); });
            audio.addEventListener('error', function () {
                if (!track.src) return;
                track.available = false;
                if (current === track) { setPlaying(false); announce('The ' + LABELS[name] + ' file could not be loaded.'); }
                refreshState();
            });
            audio.addEventListener('play', function () {
                ORDER.forEach(function (other) { if (tracks[other] !== track) tracks[other].audio.pause(); });
                document.dispatchEvent(new CustomEvent('music-launch:exclusive-play', { detail: { source: audio } }));
            });
            audio.addEventListener('pause', function () { if (current === track && !track.handingOver && !audio.ended) setPlaying(false); });
            audio.addEventListener('timeupdate', function () { if (current === track) paint(); });
            audio.addEventListener('ended', function () {
                if (current !== track) return;
                if (name === 'before') handOver();
                else finish();
            });

            setSource(name, section.getAttribute('data-audio-' + name) || musicLaunchAudioSources[name] || '');
        });
        current = tracks.before;

        function announce(msg) { if (status) status.textContent = msg; }

        function setSource(name, src) {
            var track = tracks[name];
            track.audio.pause();
            track.src = src;
            track.peaks = null;
            track.decoding = null;
            track.available = src ? null : false;
            if (src) { track.audio.src = src; track.audio.load(); }
            else track.audio.removeAttribute('src');
        }

        function setIndicator(name) {
            indicators.forEach(function (el) {
                el.classList.toggle('is-active', el.getAttribute('data-audio-track') === name);
            });
        }

        /* Raw audio has finished (waveform at exactly 50%): start produced audio from 0 */
        function handOver() {
            var next = tracks.after;
            if (next.available === false) { finish(); return; }
            current = next;
            next.audio.currentTime = 0;
            setIndicator('after');
            paint();
            var p = next.audio.play();
            setPlaying(true);
            announce('Now playing produced audio.');
            if (p && p.catch) p.catch(function () { setPlaying(false); });
        }

        /* Produced audio has finished: back to the initial state */
        function finish() {
            ORDER.forEach(function (n) { tracks[n].audio.pause(); tracks[n].audio.currentTime = 0; });
            current = tracks.before;
            setIndicator('before');
            setPlaying(false);
            paint();
            announce('Playback finished.');
        }

        /* Decode a file and reduce it to 200 peak values (0-1) for its half of the waveform. */
        function decode(track) {
            if (track.peaks || track.decoding || !track.src) return track.decoding;
            var Ctx = window.OfflineAudioContext || window.webkitOfflineAudioContext;
            // browsers block fetch() on file:// pages: keep the Figma bar shape there (playback still works)
            if (!Ctx || !window.fetch || window.location.protocol === 'file:') return null;
            track.decoding = fetch(track.src)
                .then(function (res) { if (!res.ok) throw new Error(res.status); return res.arrayBuffer(); })
                .then(function (buf) {
                    var ctx = new Ctx(1, 1, 44100);
                    return new Promise(function (resolve, reject) { ctx.decodeAudioData(buf, resolve, reject); });
                })
                .then(function (audioBuffer) {
                    var data = audioBuffer.getChannelData(0);
                    var buckets = 200, size = Math.max(1, Math.floor(data.length / buckets)), peaks = [], max = 0;
                    for (var i = 0; i < buckets; i++) {
                        var peak = 0, start = i * size, end = Math.min(data.length, start + size);
                        for (var j2 = start; j2 < end; j2 += 4) { var v = Math.abs(data[j2]); if (v > peak) peak = v; }
                        peaks.push(peak); if (peak > max) max = peak;
                    }
                    track.peaks = peaks.map(function (p) { return max ? p / max : 0; });
                    renderBars();
                })
                .catch(function () { track.peaks = null; });
            return track.decoding;
        }

        function resample(values, count) {
            var out = [];
            for (var i = 0; i < count; i++) {
                var from = Math.floor(i * values.length / count), to = Math.max(from + 1, Math.floor((i + 1) * values.length / count));
                var m = 0;
                for (var k = from; k < to && k < values.length; k++) m = Math.max(m, values[k]);
                out.push(m);
            }
            return out;
        }

        var barCount = 0;
        function renderBars() {
            var width = halves[0].clientWidth || 564;
            var n = Math.max(8, Math.floor(width / BAR_STEP) + 1);
            var maxH = halves[0].clientHeight || 157;
            halves.forEach(function (half, h) {
                var track = tracks[ORDER[h]], heights;
                if (track.peaks) heights = resample(track.peaks, n).map(function (p) { return 5 + p * (Math.min(maxH, 104) * 0.92 - 5); });
                else heights = resample(fallback[h], n).map(function (v) { return Math.min(v * 0.8, maxH); });
                var spans = half.children;
                while (spans.length < n) half.appendChild(document.createElement('span'));
                while (spans.length > n) half.removeChild(half.lastChild);
                heights.forEach(function (px, i) { spans[i].style.height = Math.max(5, px).toFixed(1) + 'px'; });
            });
            barCount = n * 2;
            paint();
        }

        /* Position on the combined timeline, 0-1: before = 0-0.5, after = 0.5-1 (real time / real duration) */
        function fraction() {
            var a = current.audio;
            var local = a.duration && isFinite(a.duration) ? Math.min(1, a.currentTime / a.duration) : 0;
            return current.index * 0.5 + local * 0.5;
        }

        function paint() {
            if (!barCount) return;
            var f = fraction();
            var idx = Math.min(barCount - 1, Math.floor(f * barCount));
            var i = 0;
            halves.forEach(function (half) {
                Array.prototype.forEach.call(half.children, function (span) {
                    span.classList.toggle('is-played', i < idx);
                    span.classList.toggle('is-current', i === idx);
                    i++;
                });
            });
        }

        function loop() {
            paint();
            rafId = current.audio.paused ? null : requestAnimationFrame(loop);
        }

        function setPlaying(isPlaying) {
            player.classList.toggle('is-playing', isPlaying);
            playIcon.className = isPlaying ? 'fa-solid fa-pause' : 'fa-solid fa-play';
            var what = current.name === 'before' && !isPlaying && current.audio.currentTime === 0
                ? 'raw audio, then produced audio' : LABELS[current.name];
            playBtn.setAttribute('aria-label', (isPlaying ? 'Pause ' : 'Play ') + what);
            if (isPlaying && !rafId) rafId = requestAnimationFrame(loop);
        }

        function refreshState() {
            var ok = tracks.before.available !== false || tracks.after.available !== false;
            playBtn.setAttribute('aria-disabled', ok ? 'false' : 'true');
            player.classList.toggle('has-audio', tracks.before.available === true || tracks.after.available === true);
            if (!ok) playBtn.setAttribute('title', 'Audio files not available yet');
            else playBtn.removeAttribute('title');
        }

        function play() {
            if (current.available === false) {
                if (current.name === 'before' && tracks.after.available !== false) { handOver(); return; }
                announce('The audio files are not available yet.');
                return;
            }
            var p = current.audio.play();
            setPlaying(true);
            if (p && p.catch) p.catch(function () { setPlaying(false); });
        }

        /* Centre button: start / pause / resume from the same position */
        playBtn.addEventListener('click', function () {
            if (playBtn.getAttribute('aria-disabled') === 'true') return;
            if (current.audio.paused) play(); else current.audio.pause();
        });

        /* Jump to a point on the combined timeline (0-1). Left half selects raw audio, right half produced audio. */
        function seekTo(f) {
            f = Math.min(Math.max(f, 0), 0.9999);
            var target = f < 0.5 ? tracks.before : tracks.after;
            var other = target === tracks.before ? tracks.after : tracks.before;
            if (!target.audio.duration || !isFinite(target.audio.duration)) return;
            var wasPlaying = !current.audio.paused;
            if (target !== current) {
                current.handingOver = true; current.audio.pause(); current.handingOver = false;
                current = target;
                setIndicator(target.name);
            }
            other.audio.currentTime = 0;
            target.audio.currentTime = ((f - target.index * 0.5) / 0.5) * target.audio.duration;
            if (wasPlaying && target.audio.paused) play();
            paint();
        }

        playBtn.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            var a = current.audio;
            if (!a.duration || !isFinite(a.duration)) return;
            e.preventDefault();
            var stepFraction = (5 / a.duration) * 0.5;
            seekTo(fraction() + (e.key === 'ArrowRight' ? stepFraction : -stepFraction));
        });
        playBtn.setAttribute('aria-keyshortcuts', 'ArrowLeft ArrowRight');

        halves.forEach(function (half, h) {
            function seek(e) {
                var rect = half.getBoundingClientRect();
                var x = Math.min(Math.max(e.clientX - rect.left, 0), rect.width);
                seekTo((h + x / rect.width) / 2);
            }
            half.addEventListener('pointerdown', function (e) {
                if (!tracks.before.audio.duration && !tracks.after.audio.duration) return;
                half.setPointerCapture(e.pointerId);
                seek(e);
                function move(ev) { seek(ev); }
                function up() { half.removeEventListener('pointermove', move); half.removeEventListener('pointerup', up); half.removeEventListener('pointercancel', up); }
                half.addEventListener('pointermove', move);
                half.addEventListener('pointerup', up);
                half.addEventListener('pointercancel', up);
            });
        });

        var resizeTimer;
        window.addEventListener('resize', function () { clearTimeout(resizeTimer); resizeTimer = setTimeout(renderBars, 150); });

        // decode both waveforms when the section is about to be seen
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (entries) {
                if (entries[0].isIntersecting) { decode(tracks.before); decode(tracks.after); io.disconnect(); }
            }, { rootMargin: '400px 0px' });
            io.observe(section);
        } else { decode(tracks.before); decode(tracks.after); }

        // another player on the page started: pause this one (one sound at a time)
        document.addEventListener('music-launch:exclusive-play', function (e) {
            var mine = e.detail && (e.detail.source === tracks.before.audio || e.detail.source === tracks.after.audio);
            if (!mine && !current.audio.paused) current.audio.pause();
        });

        setIndicator('before');
        setPlaying(false);
        renderBars();
        refreshState();

        /* Public hook for an authorised upload/admin integration */
        var api = {
            setTrack: function (name, src) {
                if (!tracks[name]) return;
                finish();
                setSource(name, src);
                renderBars();
                decode(tracks[name]);
                refreshState();
            },
            getTrack: function (name) { return tracks[name] && tracks[name].src; }
        };
        window.MusicLaunchAudio = api;
        return api;
    }

    /* ---------------------------------------------------------
       Developer-only audio replacement panel.
       Shown only with ?audio-dev in the URL. Files stay in the browser
       (object URLs): nothing is uploaded or saved.
       --------------------------------------------------------- */
    function initAudioDevPanel(api) {
        if (!api) return;
        var params = new URLSearchParams(window.location.search);
        if (!params.has('audio-dev') && window.location.hash !== '#audio-dev') return;

        var section = page.querySelector('.music-launch-audio-section-main');
        var EXT = /\.(mp3|wav|ogg|oga|m4a|aac|flac|webm|opus)$/i;
        var panel = document.createElement('div');
        panel.className = 'music-launch-audio-section-main__dev';
        panel.innerHTML =
            '<h3>Audio files — local preview only</h3>' +
            '<p>Files chosen here are played from your browser and are <strong>not uploaded or saved</strong>. ' +
            'To publish them, put the files in the <code>audio/</code> folder and set <code>data-audio-before</code> / ' +
            '<code>data-audio-after</code> on the section.</p>';

        [['before', 'Upload Before / Raw Audio'], ['after', 'Upload After / Produced Audio']].forEach(function (cfg) {
            var name = cfg[0], id = 'music-launch-audio-dev-' + name;
            var row = document.createElement('div');
            row.className = 'music-launch-audio-section-main__dev-row';
            row.innerHTML =
                '<label for="' + id + '">' + cfg[1] + '</label>' +
                '<input type="file" id="' + id + '" accept="audio/*,.mp3,.wav,.ogg,.m4a,.aac,.flac,.webm,.opus">' +
                '<audio controls preload="metadata"></audio>' +
                '<p class="music-launch-audio-section-main__dev-msg" aria-live="polite">Current file: ' + (api.getTrack(name) || 'none') + '</p>';
            var input = row.querySelector('input'), preview = row.querySelector('audio'), msg = row.querySelector('p');
            var objectUrl = null;

            input.addEventListener('change', function () {
                var file = input.files && input.files[0];
                msg.classList.remove('is-error');
                if (!file) return;
                var typeOk = file.type ? file.type.indexOf('audio/') === 0 : EXT.test(file.name);
                var playable = !file.type || preview.canPlayType(file.type) !== '';
                if (!typeOk || !playable) {
                    msg.textContent = '“' + file.name + '” is not an audio format this browser can play. Use MP3, WAV, OGG or M4A.';
                    msg.classList.add('is-error');
                    input.value = '';
                    return;
                }
                if (objectUrl) URL.revokeObjectURL(objectUrl);
                objectUrl = URL.createObjectURL(file);
                preview.src = objectUrl;
                api.setTrack(name, objectUrl);
                msg.textContent = 'Previewing “' + file.name + '” (temporary, this browser tab only).';
            });
            panel.appendChild(row);
        });

        section.querySelector('.music-launch-audio-section-main__player').appendChild(panel);
    }

    /* ---------------------------------------------------------
       Studio video: local MP4, Figma thumbnail as poster, plays in place
       --------------------------------------------------------- */
    function initVideo() {
        var frame = page.querySelector('.music-launch-video-section-main__frame');
        if (!frame) return;
        var video = frame.querySelector('video');
        var btn = frame.querySelector('.music-launch-video-section-main__play');
        var unavailable = false;

        function markUnavailable() {
            unavailable = true;
            btn.setAttribute('aria-disabled', 'true');
            btn.setAttribute('title', 'Studio video file not available yet');
            btn.setAttribute('aria-label', 'Studio video not available yet');
            frame.classList.remove('is-playing');
            video.removeAttribute('controls');
        }
        var source = video.querySelector('source');
        if (!source) {
            markUnavailable();
        } else {
            source.addEventListener('error', markUnavailable);
        }
        video.addEventListener('error', markUnavailable);

        btn.addEventListener('click', function () {
            if (unavailable) return;
            video.setAttribute('controls', '');
            frame.classList.add('is-playing');
            var p = video.play();
            if (p && p.catch) p.catch(function () { if (!unavailable) { frame.classList.remove('is-playing'); video.removeAttribute('controls'); } });
            video.focus();
        });
        video.addEventListener('ended', function () {
            frame.classList.remove('is-playing');
            video.removeAttribute('controls');
            video.currentTime = 0;
            video.load(); // show the poster again
            btn.focus();
        });
    }

    initHeaderHeight();
    initOverviewTiles();
    initLearn();
    initInstructors();
    initWebinars();
    initProjects();
    initAudioDevPanel(initAudio());
    initVideo();
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', musicLaunchInit);
else musicLaunchInit();
