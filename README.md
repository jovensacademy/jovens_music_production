# Jovens Academy — Music Production & Mixing website

The public site is a **Core PHP 8.2+ application** (MySQL/PDO, admin panel, Google Sheets sync, geolocation/timezone autofill). `index.php` renders the complete homepage at the site root using the exact original Figma-built markup, wrapped in shared `includes/header.php` / `includes/footer.php` partials that the two forms, the thank-you pages and the admin login also use. See **[SETUP_AND_DEPLOYMENT.md](SETUP_AND_DEPLOYMENT.md)** for local setup, URLs, admin credentials, API reference, Google Sheets configuration and deployment.

The landing-page design was built from the updated Figma design: file `hZHuLiFpS4PHHZviwZqBni`, node `2010:53` (1440 px desktop frame). The first version used file `AHsb4GuVEIlNcAu8nenJ7L`, node `173:25474`.

Section order: header, hero, intro, video, courses, overview, What You'll Learn & Master, instructors, Before/After audio, projects, webinars, tools, FAQ, CTA, footer.

## Files

| File | Purpose |
|---|---|
| `index.php` | Homepage entry point at `/` — renders the full landing page with the shared header/footer |
| `music-launch-event.html` | Original static homepage markup (the source used to build `index.php`; kept for reference) |
| `music/masterclass-register.php`, `music/course-application.php` | Masterclass registration and course application forms |
| `api/`, `admin/`, `includes/`, `services/`, `database/` | PHP endpoints, admin panel, shared partials, Google Sheets/location services, schema + seeder |
| `css/music-launch-event.css` | Page styles. Every class uses the `music-launch-` prefix and is scoped to `.music-launch-page` |
| `js/music-launch-event.js` | AOS, the Learn topic tabs, both Swipers, the Before/After player and waveform, the project mini players, the audio dev panel, the video player, missing-image handling |
| `images/` | Logo, photos and decorative graphics (see below) |
| `audio/` | `before-audio.mp3`, `after-audio.mp3` and the four project samples in `audio/projects/` (all demo audio) |
| `videos/` | `music-studio.mp4` (see `videos/README.txt`) |
| `vendor/` | Local copies of Bootstrap 5.3.3, Swiper 11.2.10, AOS 2.3.4, Font Awesome 6.5.2 and the four fonts, with their licences. The page needs no CDN. |
| `tools/figma-assets.json`, `tools/fetch-figma-assets.py` | Download list and script for the 19 Figma image assets |

## 1. Images (included)

**Added for the updated design:**

- `music-launch-learn-daw.webp` (original Figma export `music-launch-learn-daw.png`, 1455 × 817): the screenshot in What You'll Learn & Master.
- `music-launch-tool-cubase.png` (original Figma export, 600 × 600).
- **Cut from the Figma render, not original exports:** `music-launch-tool-fl-studio.png`, `music-launch-tool-fabfilter.png`, `music-launch-tool-ableton.png`, `music-launch-tool-izotope.png`, `music-launch-tool-native-instruments.png` and `music-launch-instructor-dhyan-color.webp` (with `.png`). Figma's MCP Starter-plan call limit was reached before these could be exported, so they were cut from the 1440 px render of the frame at the size they appear (about 100 px for the logos, 403 × 485 for the photo). They look right at desktop size but are not high-resolution. Replace them with original exports, using the same names, when possible.

No longer used by the page (kept in `images/`): the project-card watermark SVGs, the grey-scale instructor photo, and the old tool logos (Yamaha, TuneCore, Rode, Nektar, Photoshop, Final Cut).

**From the first version:**

`images/` holds all 19 original Figma assets plus the logo. They were downloaded from the Figma file and checked as valid, non-empty images:

- **Photos:** hero, studio video poster, both course photos, the instructor photo and the CTA background. Each is a WebP used by the page, with the original Figma download kept beside it as `.png` or `.jpg`.
- **Hardware and software logos:** the four white logo masks and the logo sprite, as PNG.
- **Decorative SVGs:** the wave badge, the project-card watermark layers, the tools background and the CTA soundwave circle.
- **Logo:** `jovens-academy-logo.svg` is the Jovens Academy logo from the Figma header, combined into one transparent vector image from its four original Figma layers.

To use a different logo file (for example `Brand.webp`), put it in `images/` and change the header `<img src>` in `includes/header.php`.

To re-download the Figma assets, run `python3 tools/fetch-figma-assets.py`. The Figma links expire around 23 Dec 2026. Run `python3 tools/fetch-figma-assets.py --check` to verify every image the page needs is present.

## 2. Audio (demo files included)

`audio/` contains two **demo** tracks, 24 seconds each. Both are one original composition rendered twice by `tools/make-demo-audio.py`, with no samples or third-party audio:

- `audio/before-audio.mp3`: Before / Raw Audio. A rough mono take: unbalanced levels, muddy low-mids, harsh hi-hats, hum and hiss, quiet, no compression.
- `audio/after-audio.mp3`: After / Produced Audio. The same music with balanced levels, EQ, compression, stereo panning, delay and reverb, limited to −1 dBFS.

To use your real recordings, overwrite these two files with the same names. No code changes are needed: the waveform is rebuilt from whatever file is there. For the smoothest switching, give both files the same length and start point.

MP3 and WAV both work, as do other browser-supported formats. To change the paths, edit the object at the top of `js/music-launch-event.js`:

```javascript
var musicLaunchAudioSources = {
    before: 'audio/before-audio.mp3',
    after: 'audio/after-audio.mp3'
};
```

The `data-audio-before` and `data-audio-after` attributes on `<section class="music-launch-audio-section-main">` override these if set. The updated Figma frame shows After highlighted; as you asked, the page keeps **Before** as the default.

How the player behaves:

- **Play button:** the only control. Pressing it plays the raw track, then switches automatically to the produced track. It also pauses, and resumes from the same position. The arrow keys skip 5 seconds while it has focus.
- **One timeline:** the left half of the waveform is the raw file, drawn from its real audio data, and the right half is the produced file. Progress runs 0% to 50% over the raw track, then 50% to 100% over the produced one, which starts from its beginning. Both files load in advance, so the hand-over has no audible gap.
- **Before / After pills:** status indicators only, not clickable. The gold pill shows which version is playing, and the other is dimmed. Before is active when the page loads.
- **End of playback:** when the produced track finishes, the player resets, and the next press starts with the raw track again.
- **Seeking:** click or drag on the waveform. The left half seeks within the raw track, the right half within the produced track.
- **Missing file:** the player skips a missing file. If both are missing, the play button is disabled.

**Trying out replacement files:** open the page with `?audio-dev` at the end of the URL. A panel appears with two upload fields, one for Before and one for After. Each checks the file type and lets you listen straight away.

These previews are **temporary**: they exist only in that browser tab and are never uploaded or saved. To make a file permanent, put it in `audio/`. If you later add an upload backend, call `window.MusicLaunchAudio.setTrack('before' | 'after', url)`.

**Project samples:** each project card has a mini player (previous, play/pause, next). It plays the file in its `data-project-audio` attribute: `audio/projects/beat-arrangement.mp3`, `vocal-production.mp3`, `mix-a-multitrack.mp3` and `final-master.mp3`. These four are **demo clips** made by `python3 tools/make-demo-audio.py --projects`. Overwrite them with real project audio under the same names. Previous and next jump to the neighbouring card's sample. Only one sound plays on the page at a time: starting a project sample pauses the Before/After player, and the other way round.

## 3. Add the studio video

Put the video at `videos/music-studio.mp4`. To use another file, change the `<source>` inside `.music-launch-video-section-main`.

The Figma thumbnail is the poster, and nothing autoplays. When a visitor presses the gold play button, the video plays in place with the browser's own controls: play/pause, seek, volume and fullscreen. If the file is missing, the button is disabled and shows "Studio video file not available yet".

## 4. View locally

The site is served by PHP. Start MySQL and the development server from the project root:

```powershell
php -S 127.0.0.1:8000 router.php
# open http://127.0.0.1:8000/
```

`router.php` blocks `.env`, application internals and docs for the built-in server, which otherwise ignores `.htaccess`. Apache can serve the project directly (see `.htaccess`). Full setup, database seeding and admin credentials are in [SETUP_AND_DEPLOYMENT.md](SETUP_AND_DEPLOYMENT.md).

The original static `music-launch-event.html` can still be opened directly, but the forms and APIs require PHP/MySQL.

## Things to fill in (not in Figma)

- **Links:** "Register Free" / "Book a Trial" go to `/music/masterclass-register.php`; "Apply Course" / course CTAs go to `/music/course-application.php`; "Explore Courses" goes to `#music-launch-courses`. Privacy Policy / Terms & Conditions remain `#`, as in Figma. The footer navigation and social links were removed in the updated design.
- **Instructors:** Figma shows three cards. Card 1 is Dhyan with his photo. **Cards 2 and 3 are Figma placeholders**: an empty photo area and the name "Dhyan" / "Music Production". They carry `data-instructor-placeholder="true"`. Replace them with real instructors, or delete them. Desktop shows 3 cards, tablet 2 and phone 1. The arrows and progress line appear whenever there are more cards than fit, and hide otherwise (the Figma desktop view has none).
- **What You'll Learn & Master:** the five topics are tabs. Clicking a topic, or using the arrow keys, highlights it and shows its description under the screenshot. Figma has one screenshot, so it stays the same for every topic.
- **Course cards:** the toggle now reads "Requirements", as in Figma. Figma doesn't show what's inside, so the existing curriculum and requirements text is kept.
- **Webinars:** each is a Swiper slide. Copy a `<div class="swiper-slide">` block to add one. The pagination dots update automatically.
- **Demo webinars:** slides 2 and 3 ("Mixing & Mastering Essentials" and "Beat Making & Sound Design") are **demo data** added to test the carousel. In the markup they sit between `DEMO DATA` comments, carry `data-webinar-demo="true"` and show a "Demo data" label. Their Register buttons point to the masterclass form like the first slide; replace or delete the demo slides before going live.
- **Webinar carousel:** loops, autoplays every 5 seconds, pauses while the pointer is over it, and supports swipe, keyboard and the three clickable dots. Autoplay is switched off for visitors who ask for reduced motion.
- **Navigation:** Figma's main navigation (Courses, Instructors, Webinars, FAQ) is a hidden layer, so there is no menu or mobile menu.

## Libraries

All libraries and fonts are bundled in `vendor/`, so the page works offline. Nothing loads from a CDN.
