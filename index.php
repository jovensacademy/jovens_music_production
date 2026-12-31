<?php
/**
 * Jovens Academy — homepage (root entry point).
 *
 * Renders the complete Music Production & Mixing homepage from the original
 * music-launch-event.html markup, wrapped in the shared header/footer partials so the
 * forms and thank-you pages reuse the exact same header and footer.
 */
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

$pageTitle = 'Music Production & Mixing Courses | Jovens Academy';
$pageDescription = 'Learn how to create music from the ground up, or take your existing tracks to a professional-sounding finish. Music Production and Mixing & Mastering courses.';
$bodyClass = 'music-launch-page';
$logoHref = '#music-launch-main';
$headerCtaHref = '/music/masterclass-register.php';
$headerCtaLabel = 'Register Free';

// Vendor styles in the original head order (fonts, bootstrap, swiper, aos, fontawesome, page CSS).
$pageVendorStylesBefore = ['/vendor/swiper/swiper-bundle.min.css', '/vendor/aos/aos.css'];
$pageStyles = [];
$preloadImages = ['/images/music-launch-hero-bg.webp'];

// Footer always loads Bootstrap first; these follow in the original order.
$pageScripts = [
    ['src' => '/vendor/swiper/swiper-bundle.min.js', 'defer' => true],
    ['src' => '/vendor/aos/aos.js', 'defer' => true],
    ['src' => '/js/music-launch-event.js', 'defer' => true],
];

$hasStudioVideo = is_file(BASE_PATH . '/videos/music-studio.mp4');

require BASE_PATH . '/includes/header.php';
?>
<main id="music-launch-main">

<!-- ================= HERO ================= -->
<section class="music-launch-hero-section-main" aria-labelledby="music-launch-hero-title">
    <img src="/images/music-launch-hero-bg.webp" class="music-launch-hero-section-main__bg" width="1440" height="686" alt="Music producer working at a mixing console in a recording studio" fetchpriority="high">
    <div class="music-launch-hero-section-main__shade" aria-hidden="true"></div>
    <div class="container-fluid music-launch-container">
        <div class="row">
            <div class="col-12 col-lg-8 col-xl-7">
                <div class="music-launch-hero-section-main__content">
                    <p class="music-launch-eyebrow" data-aos="fade-up">Music Production &amp; Mixing</p>
                    <h1 class="music-launch-hero-section-main__title" id="music-launch-hero-title" data-aos="fade-up" data-aos-delay="80">
                        <span class="d-block">Make Your Music.</span>
                        <span class="d-block music-launch-text-gradient">Shape Your Sound.</span>
                    </h1>
                    <p class="music-launch-hero-section-main__description" data-aos="fade-up" data-aos-delay="160">
                        Learn how to create music from the ground up, or take your existing tracks to a professional-sounding finish. Explore two practical courses designed for curious beginners, musicians, singers and performers.
                    </p>
                    <div class="d-flex flex-wrap music-launch-hero-section-main__actions" data-aos="fade-up" data-aos-delay="240">
                        <a href="/music/course-application.php" class="music-launch-btn music-launch-btn--gold">
                            Apply Course
                            <i class="fa-solid fa-arrow-right music-launch-btn__icon" aria-hidden="true"></i>
                        </a>
                        <a href="/music/masterclass-register.php" class="music-launch-btn music-launch-btn--outline">
                            Book a Trial
                            <i class="fa-solid fa-arrow-right music-launch-btn__icon" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= INTRO + VIDEO ================= -->
<section class="music-launch-about-section-main" aria-labelledby="music-launch-about-title">
    <div class="container-fluid music-launch-container">
        <div class="row">
            <div class="col-12 col-lg-5">
                <h2 class="music-launch-about-section-main__title" id="music-launch-about-title" data-aos="fade-up"><span>A place for</span> <span>beginners</span> <span>and musicians</span></h2>
                <span class="music-launch-about-section-main__underline" aria-hidden="true" data-aos="fade-right"></span>
            </div>
            <div class="col-12 col-lg-7">
                <div class="music-launch-about-section-main__copy" data-aos="fade-up" data-aos-delay="100">
                    <p>New to music production?&nbsp; You do not need previous production experience to begin. An interest in music and a willingness to explore are a great starting point. Basic musical understanding is recommended for the Music Production course.</p>
                    <p>Already sing, play an instrument or perform? Develop the skills to produce your own songs, record performances and shape your sound with greater creative control.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!--
    Studio video: put the file at videos/music-studio.mp4 (or change the <source> below).
    The Figma thumbnail is the poster. Nothing autoplays; the video plays in place with
    native controls (play/pause, seek, volume, fullscreen).
-->
<section class="music-launch-video-section-main" aria-label="Studio video">
    <div class="container-fluid music-launch-container">
        <div class="music-launch-video-section-main__frame" data-aos="zoom-in">
            <video class="music-launch-video-section-main__video" poster="/images/music-launch-studio-video.webp"
                   preload="<?= $hasStudioVideo ? 'metadata' : 'none' ?>" playsinline width="1180" height="679"
                   aria-label="Student producing music at a studio desk with monitors, speakers and a mixing console">
<?php if ($hasStudioVideo): ?>
                <source src="/videos/music-studio.mp4" type="video/mp4">
<?php endif; ?>
            </video>
            <button type="button" class="music-launch-video-section-main__play" aria-label="Play studio video">
                <i class="fa-solid fa-play" aria-hidden="true"></i>
            </button>
        </div>
    </div>
</section>

<!-- ================= COURSES ================= -->
<section class="music-launch-courses-section-main" id="music-launch-courses" aria-labelledby="music-launch-courses-title">
    <div class="container-fluid music-launch-container">
        <h2 class="music-launch-courses-section-main__title" id="music-launch-courses-title" data-aos="fade-up">Explore <span class="music-launch-text-gradient">our courses</span></h2>
        <p class="music-launch-courses-section-main__lead" data-aos="fade-up" data-aos-delay="80">Learn to build a track from scratch or polish the recordings you already have.</p>

        <div class="row g-4 music-launch-courses-section-main__grid">
            <!-- Course 01 -->
            <div class="col-12 col-lg-6" data-aos="fade-up">
                <article class="music-launch-course-card" id="music-launch-course-production">
                    <div class="music-launch-course-card__media">
                        <img src="/images/music-launch-course-production.webp" class="music-launch-course-card__image music-launch-course-card__image--top" width="614" height="443" loading="lazy" alt="Three people producing music around a mixing desk and laptop">
                        <span class="music-launch-course-card__badge">Course 01</span>
                        <h3 class="music-launch-course-card__title">Music Production</h3>
                    </div>
                    <div class="music-launch-course-card__body">
                        <p class="music-launch-course-card__description">Turn musical ideas into complete productions. Learn to build a track using a digital audio workstation (DAW), from setting up a project and creating musical parts to recording, arranging and exporting your production.</p>
                        <ul class="music-launch-course-card__chips">
                            <li>16 sessions</li>
                            <li>1–1.5 hours each</li>
                        </ul>
                        <p class="music-launch-course-card__format">Format: Practical and project-based</p>
                    </div>
                    <details class="music-launch-course-card__details">
                        <summary class="music-launch-course-card__summary">
                            <span>Requirements</span>
                            <span class="music-launch-course-card__toggle" aria-hidden="true"><i class="fa-solid fa-plus"></i></span>
                        </summary>
                        <div class="music-launch-course-card__curriculum">
                            <h4 class="music-launch-course-card__eyebrow">What You’ll Explore</h4>
                            <ol class="music-launch-course-card__list">
                                <li><span class="music-launch-course-card__num">01</span><p><strong>Getting started:</strong> Understand the production process, DAWs, project setup and essential musical foundations.</p></li>
                                <li><span class="music-launch-course-card__num">02</span><p><strong>Creating music:</strong> Work with MIDI, virtual instruments, drums, grooves, chords, basslines, melodies and sound selection.</p></li>
                                <li><span class="music-launch-course-card__num">03</span><p><strong>Building a song:</strong> Develop song structure, arrangement, transitions and musical movement.</p></li>
                                <li><span class="music-launch-course-card__num">04</span><p><strong>Recording and vocal production:</strong> Record vocals or instruments, edit takes, build vocal arrangements and use creative effects.</p></li>
                                <li><span class="music-launch-course-card__num">05</span><p><strong>Finishing your production:</strong> Apply basic mixing, use reference tracks, troubleshoot sessions and export a complete demo or production.</p></li>
                            </ol>
                            <div class="music-launch-course-card__block">
                                <h4>Course Outcome</h4>
                                <p>Develop a practical understanding of the production workflow and turn a musical idea into a structured demo or track. Progress depends on practice between sessions.</p>
                            </div>
                            <div class="music-launch-course-card__block">
                                <h4>Who Is It For?</h4>
                                <p>For aspiring producers, songwriters, singers, instrumentalists and music enthusiasts. No previous music production experience is required. Basic musical understanding is recommended.</p>
                            </div>
                            <div class="music-launch-course-card__block">
                                <h4>What You’ll Need</h4>
                                <p>A laptop or computer, a DAW and headphones are essential. A MIDI keyboard, microphone and audio interface can be useful, but are not compulsory for every session.</p>
                            </div>
                        </div>
                    </details>
                </article>
            </div>

            <!-- Course 02 -->
            <div class="col-12 col-lg-6" data-aos="fade-up" data-aos-delay="120">
                <article class="music-launch-course-card" id="music-launch-course-mixing">
                    <div class="music-launch-course-card__media">
                        <img src="/images/music-launch-course-mixing.webp" class="music-launch-course-card__image" width="614" height="353" loading="lazy" alt="Hands adjusting faders on a digital mixing console">
                        <span class="music-launch-course-card__badge">Course 02</span>
                        <h3 class="music-launch-course-card__title">Mixing &amp; Mastering</h3>
                    </div>
                    <div class="music-launch-course-card__body">
                        <p class="music-launch-course-card__description">Give your music clarity, balance and impact. Learn how to shape recorded or produced tracks through mixing, then prepare a polished final version that translates clearly across playback systems.</p>
                        <ul class="music-launch-course-card__chips">
                            <li>16 sessions</li>
                            <li>1–1.5 hours each</li>
                        </ul>
                        <p class="music-launch-course-card__format">Format: Listening and hands-on mixing</p>
                    </div>
                    <details class="music-launch-course-card__details">
                        <summary class="music-launch-course-card__summary">
                            <span>Requirements</span>
                            <span class="music-launch-course-card__toggle" aria-hidden="true"><i class="fa-solid fa-plus"></i></span>
                        </summary>
                        <!-- NOTE: Figma uses the same curriculum copy as Course 01 here (likely placeholder). Reproduced as designed. -->
                        <div class="music-launch-course-card__curriculum">
                            <h4 class="music-launch-course-card__eyebrow">What You’ll Explore</h4>
                            <ol class="music-launch-course-card__list">
                                <li><span class="music-launch-course-card__num">01</span><p><strong>Getting started:</strong> Understand the production process, DAWs, project setup and essential musical foundations.</p></li>
                                <li><span class="music-launch-course-card__num">02</span><p><strong>Creating music:</strong> Work with MIDI, virtual instruments, drums, grooves, chords, basslines, melodies and sound selection.</p></li>
                                <li><span class="music-launch-course-card__num">03</span><p><strong>Building a song:</strong> Develop song structure, arrangement, transitions and musical movement.</p></li>
                                <li><span class="music-launch-course-card__num">04</span><p><strong>Recording and vocal production:</strong> Record vocals or instruments, edit takes, build vocal arrangements and use creative effects.</p></li>
                                <li><span class="music-launch-course-card__num">05</span><p><strong>Finishing your production:</strong> Apply basic mixing, use reference tracks, troubleshoot sessions and export a complete demo or production.</p></li>
                            </ol>
                            <div class="music-launch-course-card__block">
                                <h4>Course Outcome</h4>
                                <p>Develop a practical understanding of the production workflow and turn a musical idea into a structured demo or track. Progress depends on practice between sessions.</p>
                            </div>
                            <div class="music-launch-course-card__block">
                                <h4>Who Is It For?</h4>
                                <p>For aspiring producers, songwriters, singers, instrumentalists and music enthusiasts. No previous music production experience is required. Basic musical understanding is recommended.</p>
                            </div>
                            <div class="music-launch-course-card__block">
                                <h4>What You’ll Need</h4>
                                <p>A laptop or computer, a DAW and headphones are essential. A MIDI keyboard, microphone and audio interface can be useful, but are not compulsory for every session.</p>
                            </div>
                        </div>
                    </details>
                </article>
            </div>
        </div>
    </div>
</section>


<!-- ================= COURSE OVERVIEW ================= -->
<section class="music-launch-overview-section-main" aria-labelledby="music-launch-overview-title">
    <div class="container-fluid music-launch-container">
        <div class="row align-items-center">
            <div class="col-12 col-lg-6">
                <h2 class="music-launch-overview-section-main__title" id="music-launch-overview-title" data-aos="fade-up">Everything you need to <span class="music-launch-text-gradient">make real music.</span></h2>
                <p class="music-launch-overview-section-main__lead" data-aos="fade-up" data-aos-delay="80">Start with a musical idea or a track you’ve already recorded. Choose Music Production or Mixing &amp; Mastering and learn by working on music.</p>
                <a href="/music/course-application.php" class="music-launch-btn music-launch-btn--gold music-launch-overview-section-main__btn" data-aos="fade-up" data-aos-delay="160">
                   Apply Course
                    <i class="fa-solid fa-arrow-right music-launch-btn__icon" aria-hidden="true"></i>
                </a>
            </div>
            <div class="col-12 col-lg-6">
                <ul class="music-launch-overview-section-main__grid" data-aos="fade-up">
                    <li class="music-launch-overview-section-main__tile music-launch-overview-section-main__tile--tl music-launch-overview-section-main__tile--gold is-active">16 sessions.<br>Build your<br>foundation.</li>
                    <li class="music-launch-overview-section-main__tile music-launch-overview-section-main__tile--tr">Watch.<br>Make.<br>Repeat.</li>
                    <li class="music-launch-overview-section-main__tile music-launch-overview-section-main__tile--bl">Train your ears. Refine your mix.</li>
                    <li class="music-launch-overview-section-main__tile music-launch-overview-section-main__tile--br">Production.<br>Mixing.<br>Mastering.</li>
                    <li class="music-launch-overview-section-main__badge" aria-hidden="true"><img src="/images/music-launch-overview-wave-badge.svg" width="162" height="162" alt=""></li>
                </ul>
            </div>
        </div>
    </div>
</section>

<!-- ================= WHAT YOU'LL LEARN & MASTER ================= -->
<section class="music-launch-learn-section-main" aria-labelledby="music-launch-learn-title">
    <div class="container-fluid music-launch-container">
        <div class="text-center music-launch-learn-section-main__head">
            <h2 class="music-launch-learn-section-main__title" id="music-launch-learn-title" data-aos="fade-up">What You'll <span class="music-launch-text-gradient">Learn &amp; Master</span></h2>
            <p class="music-launch-learn-section-main__lead" data-aos="fade-up" data-aos-delay="80">Learn to create, produce, mix, and master professional-quality music.</p>
        </div>
        <div class="row music-launch-learn-section-main__body">
            <div class="col-12 col-lg-5">
                <!-- Topic list: all topics are always shown. The highlight follows the scroll position
                     (and the hovered topic); it does not switch the image on the right. -->
                <div class="music-launch-learn-section-main__list" role="list" aria-label="Course topics" data-aos="fade-up">
                    <div class="music-launch-learn-section-main__item music-launch-learn-section-main__item--left is-active" role="listitem">
                        <span class="music-launch-learn-section-main__number" aria-hidden="true">01</span>
                        <span class="music-launch-learn-section-main__text">
                            <span class="music-launch-learn-section-main__item-title">Music Production Fundamentals</span>
                            <span class="music-launch-learn-section-main__item-desc">Understand the basics of music production, DAWs, workflow, and how to turn your musical ideas into reality.</span>
                        </span>
                    </div>
                    <div class="music-launch-learn-section-main__item music-launch-learn-section-main__item--right" role="listitem">
                        <span class="music-launch-learn-section-main__number" aria-hidden="true">02</span>
                        <span class="music-launch-learn-section-main__text">
                            <span class="music-launch-learn-section-main__item-title">Sound Design &amp; Synthesis</span>
                            <span class="music-launch-learn-section-main__item-desc">Explore synthesizers, sound effects, sampling, and creative techniques to build unique sounds.</span>
                        </span>
                    </div>
                    <div class="music-launch-learn-section-main__item music-launch-learn-section-main__item--left" role="listitem">
                        <span class="music-launch-learn-section-main__number" aria-hidden="true">03</span>
                        <span class="music-launch-learn-section-main__text">
                            <span class="music-launch-learn-section-main__item-title">Beat Making &amp; Arrangement</span>
                            <span class="music-launch-learn-section-main__item-desc">Learn rhythm creation, drum programming, melodies, layering, and arranging tracks that flow naturally</span>
                        </span>
                    </div>
                    <div class="music-launch-learn-section-main__item music-launch-learn-section-main__item--right" role="listitem">
                        <span class="music-launch-learn-section-main__number" aria-hidden="true">04</span>
                        <span class="music-launch-learn-section-main__text">
                            <span class="music-launch-learn-section-main__item-title">Mixing &amp; Audio Processing</span>
                            <span class="music-launch-learn-section-main__item-desc">Discover EQ, compression, reverb, delay, and other essential techniques to achieve a balanced, polished mix.</span>
                        </span>
                    </div>
                    <div class="music-launch-learn-section-main__item music-launch-learn-section-main__item--left" role="listitem">
                        <span class="music-launch-learn-section-main__number" aria-hidden="true">05</span>
                        <span class="music-launch-learn-section-main__text">
                            <span class="music-launch-learn-section-main__item-title">Mastering &amp; Final Production</span>
                            <span class="music-launch-learn-section-main__item-desc">Learn final mastering techniques, loudness control, audio export, and how to prepare your track for release.</span>
                        </span>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-7">
                <!-- Static image: sticky beside the topic list on desktop (≥ 992px), normal flow on mobile. -->
                <div class="music-launch-learn-section-main__panel" data-aos="fade-up" data-aos-delay="100">
                    <figure class="music-launch-learn-section-main__figure">
                        <img src="/images/music-launch-learn-daw.webp" width="1455" height="817" loading="lazy" alt="Music production software session with channel rack, playlist and mixer">
                    </figure>
                    <p class="music-launch-learn-section-main__description">Understand the basics of music production, DAWs, workflow, and how to turn your musical ideas into reality.</p>
                    <a href="#music-launch-courses" class="music-launch-btn music-launch-btn--gold">
                        Explore Courses
                        <i class="fa-solid fa-arrow-right music-launch-btn__icon" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= INSTRUCTORS ================= -->
<section class="music-launch-instructors-section-main" aria-labelledby="music-launch-instructors-title">
    <div class="container-fluid music-launch-container">
        <div class="text-center music-launch-instructors-section-main__head">
            <h2 class="music-launch-instructors-section-main__title" id="music-launch-instructors-title" data-aos="fade-up">Learn with <span class="music-launch-text-gradient">our instructors</span></h2>
            <p class="music-launch-instructors-section-main__lead" data-aos="fade-up" data-aos-delay="80">Get to know the creative professionals guiding your learning.</p>
        </div>

        <!--
            One slide per instructor card (photo, name, specialisation). Copy a whole
            <div class="swiper-slide">…</div> block to add one. Desktop shows 3 cards; the arrows and
            progress line appear automatically whenever there are more cards than fit on screen.
            PLACEHOLDERS: cards 2 and 3 reproduce Figma's placeholder cards (empty photo, "Dhyan").
            They carry data-instructor-placeholder="true": replace them with real instructors.
        -->
        <div class="swiper music-launch-instructors-swiper" aria-roledescription="carousel" aria-label="Instructors">
            <div class="swiper-wrapper">
                <div class="swiper-slide">
                    <article class="music-launch-instructor-card">
                        <div class="music-launch-instructor-card__photo"><img src="/images/music-launch-instructor-dhyan-color.webp" width="403" height="485" loading="lazy" alt="Dhyan Dinesh smiling while playing an acoustic guitar"></div>
                        <h3 class="music-launch-instructor-card__name">Dhyan</h3>
                        <p class="music-launch-instructor-card__role">Music Production</p>
                    </article>
                </div>
                <div class="swiper-slide" data-instructor-placeholder="true">
                    <article class="music-launch-instructor-card">
                        <div class="music-launch-instructor-card__photo"></div>
                        <h3 class="music-launch-instructor-card__name">Dhyan</h3>
                        <p class="music-launch-instructor-card__role">Music Production</p>
                    </article>
                </div>
                <div class="swiper-slide" data-instructor-placeholder="true">
                    <article class="music-launch-instructor-card">
                        <div class="music-launch-instructor-card__photo"></div>
                        <h3 class="music-launch-instructor-card__name">Dhyan</h3>
                        <p class="music-launch-instructor-card__role">Music Production</p>
                    </article>
                </div>
            </div>
        </div>
        <div class="d-flex align-items-center music-launch-instructors-section-main__controls">
            <div class="music-launch-instructors-section-main__progress" aria-hidden="true">
                <span class="music-launch-instructors-section-main__progress-fill"></span>
            </div>
            <div class="d-flex music-launch-instructors-section-main__navigation">
                <button type="button" class="music-launch-instructors-section-main__arrow music-launch-instructors-prev" aria-label="Previous instructor">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                </button>
                <button type="button" class="music-launch-instructors-section-main__arrow music-launch-instructors-next" aria-label="Next instructor">
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    </div>
</section>

<!-- ================= BEFORE / AFTER AUDIO ================= -->
<!--
    Audio flow: the centre play button plays Before (raw) then After (produced) automatically,
    as one timeline: left half of the waveform = raw audio, right half = produced audio.
    The Before/After pills are status indicators only (not clickable).
    Audio configuration: set data-audio-before / data-audio-after to the two files
    (any browser-supported format). Developers can preview replacement files locally
    by opening the page with ?audio-dev in the URL (nothing is uploaded).
-->
<section class="music-launch-audio-section-main" aria-labelledby="music-launch-audio-title"
         data-audio-before="/audio/before-audio.mp3"
         data-audio-after="/audio/after-audio.mp3"
         data-audio-default="before">
    <div class="container-fluid music-launch-container">
        <h2 class="music-launch-audio-section-main__title" id="music-launch-audio-title" data-aos="fade-up">
            <span class="d-block music-launch-audio-section-main__title-top">Hear the Difference.</span>
            <span class="d-block music-launch-text-gradient">Feel the Transformation.</span>
        </h2>
        <p class="music-launch-audio-section-main__lead" data-aos="fade-up" data-aos-delay="80">Experience how music production transforms raw sounds into a polished, professional musical experience.</p>

        <div class="music-launch-audio-section-main__player" data-aos="fade-up" data-aos-delay="120">
            <div class="d-flex justify-content-between music-launch-audio-section-main__labels" aria-hidden="true">
                <div class="music-launch-audio-section-main__label">
                    <span class="music-launch-audio-section-main__toggle is-active" data-audio-track="before">
                        <span class="music-launch-audio-section-main__sound-icon"><i></i><i></i><i></i><i></i></span>Before
                    </span>
                    <span class="music-launch-audio-section-main__caption">Raw Audio</span>
                </div>
                <div class="music-launch-audio-section-main__label music-launch-audio-section-main__label--after">
                    <span class="music-launch-audio-section-main__toggle" data-audio-track="after">
                        <span class="music-launch-audio-section-main__sound-icon"><i></i><i></i><i></i><i></i></span>After
                    </span>
                    <span class="music-launch-audio-section-main__caption">Produced Audio</span>
                </div>
            </div>
            <div class="music-launch-audio-section-main__waveform">
                <!-- Fallback bar heights come from Figma; they are replaced by the real waveform once an audio file is decoded. -->
                <div class="music-launch-audio-section-main__bars" data-audio-half="0"
                     data-fallback="11.98,17.97,8.78,15.81,28.1,40.39,19.32,12.29,17.56,15.81,33.37,21.07,56.2,19.32,40.39,21.07,14.05,8.78,12.29"></div>
                <button type="button" class="music-launch-audio-section-main__play-button" aria-label="Play raw audio, then produced audio">
                    <i class="fa-solid fa-play" aria-hidden="true"></i>
                </button>
                <div class="music-launch-audio-section-main__bars" data-audio-half="1"
                     data-fallback="14.05,21.07,31.61,40.39,56.2,84.3,103.61,91.32,72,50.93,36.88,26.34,33.37,45.66,36.88,24.59,19.32,29.86,22.83,15.81,12.29,8.78"></div>
            </div>
            <p class="visually-hidden" aria-live="polite" data-audio-status></p>
        </div>
    </div>
</section>

<!-- ================= PROJECTS ================= -->
<!-- Each card's mini player plays its data-project-audio file; previous/next move to the neighbouring card.
     The four files in audio/projects/ are DEMO clips (tools/make-demo-audio.py --projects):
     replace them with real project audio under the same names. -->
<section class="music-launch-projects-section-main" aria-labelledby="music-launch-projects-title">
    <div class="container-fluid music-launch-container">
        <div class="text-center music-launch-projects-section-main__head">
            <h2 class="music-launch-projects-section-main__title" id="music-launch-projects-title" data-aos="fade-up">Projects &amp; <span class="music-launch-text-gradient">work</span></h2>
            <p class="music-launch-projects-section-main__lead" data-aos="fade-up" data-aos-delay="80">Explore the kinds of projects you can work on in class, from building your first beat to preparing a finished mix.</p>
        </div>
        <div class="row music-launch-projects-section-main__grid">
            <div class="col-12 col-sm-6 col-xl-3" data-aos="fade-up">
                <article class="music-launch-project-card" data-project-audio="/audio/projects/beat-arrangement.mp3">
                    <div class="music-launch-project-card__art">
                        <div class="music-launch-project-card__player">
                            <button type="button" class="music-launch-project-card__skip" data-project-prev aria-label="Previous project sample"><i class="fa-solid fa-backward-step" aria-hidden="true"></i></button>
                            <button type="button" class="music-launch-project-card__play" data-project-play aria-label="Play Beat &amp; Arrangement sample"><i class="fa-solid fa-play" aria-hidden="true"></i></button>
                            <button type="button" class="music-launch-project-card__skip" data-project-next aria-label="Next project sample"><i class="fa-solid fa-forward-step" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <a href="#music-launch-course-production" class="music-launch-project-card__heading" aria-label="Beat &amp; Arrangement — explore Music Production"><span class="music-launch-project-card__title">Beat &amp; Arrangement</span><i class="fa-solid fa-arrow-right music-launch-project-card__arrow" aria-hidden="true"></i></a>
                    <span class="music-launch-project-card__course">Music Production</span>
                    <span class="music-launch-project-card__text">Build a beat and arrange it into a track.</span>
                </article>
            </div>
            <div class="col-12 col-sm-6 col-xl-3" data-aos="fade-up" data-aos-delay="100">
                <article class="music-launch-project-card" data-project-audio="/audio/projects/vocal-production.mp3">
                    <div class="music-launch-project-card__art">
                        <div class="music-launch-project-card__player">
                            <button type="button" class="music-launch-project-card__skip" data-project-prev aria-label="Previous project sample"><i class="fa-solid fa-backward-step" aria-hidden="true"></i></button>
                            <button type="button" class="music-launch-project-card__play" data-project-play aria-label="Play Vocal Production sample"><i class="fa-solid fa-play" aria-hidden="true"></i></button>
                            <button type="button" class="music-launch-project-card__skip" data-project-next aria-label="Next project sample"><i class="fa-solid fa-forward-step" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <a href="#music-launch-course-production" class="music-launch-project-card__heading" aria-label="Vocal Production — explore Music Production"><span class="music-launch-project-card__title">Vocal Production</span><i class="fa-solid fa-arrow-right music-launch-project-card__arrow" aria-hidden="true"></i></a>
                    <span class="music-launch-project-card__course">Music Production</span>
                    <span class="music-launch-project-card__text">Record, edit and layer a vocal performance.</span>
                </article>
            </div>
            <div class="col-12 col-sm-6 col-xl-3" data-aos="fade-up" data-aos-delay="200">
                <article class="music-launch-project-card" data-project-audio="/audio/projects/mix-a-multitrack.mp3">
                    <div class="music-launch-project-card__art">
                        <div class="music-launch-project-card__player">
                            <button type="button" class="music-launch-project-card__skip" data-project-prev aria-label="Previous project sample"><i class="fa-solid fa-backward-step" aria-hidden="true"></i></button>
                            <button type="button" class="music-launch-project-card__play" data-project-play aria-label="Play Mix a Multitrack sample"><i class="fa-solid fa-play" aria-hidden="true"></i></button>
                            <button type="button" class="music-launch-project-card__skip" data-project-next aria-label="Next project sample"><i class="fa-solid fa-forward-step" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <a href="#music-launch-course-mixing" class="music-launch-project-card__heading" aria-label="Mix a Multitrack — explore Mixing &amp; Mastering"><span class="music-launch-project-card__title">Mix a Multitrack</span><i class="fa-solid fa-arrow-right music-launch-project-card__arrow" aria-hidden="true"></i></a>
                    <span class="music-launch-project-card__course">Mixing &amp; Mastering</span>
                    <span class="music-launch-project-card__text">Balance instruments and vocals with EQ and compression.</span>
                </article>
            </div>
            <div class="col-12 col-sm-6 col-xl-3" data-aos="fade-up" data-aos-delay="300">
                <article class="music-launch-project-card" data-project-audio="/audio/projects/final-master.mp3">
                    <div class="music-launch-project-card__art">
                        <div class="music-launch-project-card__player">
                            <button type="button" class="music-launch-project-card__skip" data-project-prev aria-label="Previous project sample"><i class="fa-solid fa-backward-step" aria-hidden="true"></i></button>
                            <button type="button" class="music-launch-project-card__play" data-project-play aria-label="Play Final Master sample"><i class="fa-solid fa-play" aria-hidden="true"></i></button>
                            <button type="button" class="music-launch-project-card__skip" data-project-next aria-label="Next project sample"><i class="fa-solid fa-forward-step" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <a href="#music-launch-course-mixing" class="music-launch-project-card__heading" aria-label="Final Master — explore Mixing &amp; Mastering"><span class="music-launch-project-card__title">Final Master</span><i class="fa-solid fa-arrow-right music-launch-project-card__arrow" aria-hidden="true"></i></a>
                    <span class="music-launch-project-card__course">Mixing &amp; Mastering</span>
                    <span class="music-launch-project-card__text">Refine a mix and prepare it for final export.</span>
                </article>
            </div>
        </div>
    </div>
</section>

<!-- ================= WEBINARS ================= -->
<section class="music-launch-webinars-section-main" id="music-launch-webinars" aria-label="Upcoming webinars">
    <div class="container-fluid music-launch-container">

        <!--
            One slide per webinar. To add a webinar, copy a whole <div class="swiper-slide">…</div>
            block and update its details. Pagination dots, loop and autoplay adjust automatically.
        -->
        <div class="swiper music-launch-webinars-swiper" aria-roledescription="carousel" aria-label="Upcoming webinars">
            <div class="swiper-wrapper">
                <!-- Slide 1: real webinar from Figma -->
                <div class="swiper-slide">
                    <article class="music-launch-webinar-card">
                        <div class="music-launch-webinar-card__main">
                            <p class="music-launch-webinar-card__eyebrow">Upcoming webinars</p>
                            <ul class="music-launch-webinar-card__list">
                                <li><h3 class="music-launch-webinar-card__title">Music Production 101</h3></li>
                                <li><p>Learn the basics of music production, from beat-making to creating your own track.</p></li>
                                <li><p><strong>Instructor :</strong>&nbsp; Dhyan Dinesh&nbsp; |&nbsp; Music Producer</p></li>
                                <li><p><strong>Who it’s for :</strong> Beginners, aspiring music producers, and music enthusiasts.</p></li>
                            </ul>
                            <div class="music-launch-webinar-card__meta">
                                <div class="music-launch-webinar-card__meta-item">
                                    <span class="music-launch-webinar-card__icon" aria-hidden="true"><i class="fa-regular fa-calendar-days"></i></span>
                                    <p><strong>Date :</strong><br><time datetime="2027-01-12">12 / Jan / 2027</time></p>
                                </div>
                                <span class="music-launch-webinar-card__divider" aria-hidden="true"></span>
                                <div class="music-launch-webinar-card__meta-item">
                                    <span class="music-launch-webinar-card__icon" aria-hidden="true"><i class="fa-regular fa-clock"></i></span>
                                    <p><strong>Time:</strong><br>10:00AM IST</p>
                                </div>
                            </div>
                        </div>
                        <div class="music-launch-webinar-card__aside">
                            <p class="music-launch-webinar-card__eyebrow">Free webinars &amp; masterclasses</p>
                            <p class="music-launch-webinar-card__heading">Curious About Music Production? <span class="music-launch-text-gradient">Start Here.</span></p>
                            <p class="music-launch-webinar-card__text">Join our free webinars and masterclasses. Explore new techniques, discover how music is made and learn directly from experienced professionals. No commitment — just music and learning.</p>
                            <!-- Registration URL not provided in Figma: replace # with the real link. -->
                            <a href="/music/masterclass-register.php" class="music-launch-btn music-launch-btn--gold music-launch-btn--xl">
                                Register Free
                                <i class="fa-solid fa-arrow-right music-launch-btn__icon music-launch-btn__icon--diagonal" aria-hidden="true"></i>
                            </a>
                        </div>
                    </article>
                </div>
                <!-- ============ DEMO DATA (slides 2 and 3) ============
                     Placeholder webinars added only to test the carousel. They are marked
                     data-webinar-demo="true" and show a "Demo data" label. They are NOT real
                     scheduled events: replace or delete these two slides before going live. -->
                <div class="swiper-slide" data-webinar-demo="true">
                    <article class="music-launch-webinar-card">
                        <div class="music-launch-webinar-card__main">
                            <p class="music-launch-webinar-card__eyebrow">Upcoming webinars <span class="music-launch-webinar-card__demo-badge">Demo data</span></p>
                            <ul class="music-launch-webinar-card__list">
                                <li><h3 class="music-launch-webinar-card__title">Mixing &amp; Mastering Essentials</h3></li>
                                <li><p>Discover essential mixing techniques, balance your tracks and create a clean, professional sound.</p></li>
                                <li><p><strong>Instructor :</strong>&nbsp; Demo Instructor&nbsp; |&nbsp; Mixing Engineer</p></li>
                                <li><p><strong>Who it’s for :</strong> Music producers, independent artists and aspiring sound engineers.</p></li>
                            </ul>
                            <div class="music-launch-webinar-card__meta">
                                <div class="music-launch-webinar-card__meta-item">
                                    <span class="music-launch-webinar-card__icon" aria-hidden="true"><i class="fa-regular fa-calendar-days"></i></span>
                                    <p><strong>Date :</strong><br><time datetime="2027-01-19">19 / Jan / 2027</time></p>
                                </div>
                                <span class="music-launch-webinar-card__divider" aria-hidden="true"></span>
                                <div class="music-launch-webinar-card__meta-item">
                                    <span class="music-launch-webinar-card__icon" aria-hidden="true"><i class="fa-regular fa-clock"></i></span>
                                    <p><strong>Time:</strong><br>11:00AM IST</p>
                                </div>
                            </div>
                        </div>
                        <div class="music-launch-webinar-card__aside">
                            <p class="music-launch-webinar-card__eyebrow">Free webinars &amp; masterclasses</p>
                            <p class="music-launch-webinar-card__heading">Curious About Music Production? <span class="music-launch-text-gradient">Start Here.</span></p>
                            <p class="music-launch-webinar-card__text">Join our free webinars and masterclasses. Explore new techniques, discover how music is made and learn directly from experienced professionals. No commitment — just music and learning.</p>
                            <!-- DEMO webinar: registration is intentionally not connected to any service. -->
                            <a href="/music/masterclass-register.php" class="music-launch-btn music-launch-btn--gold music-launch-btn--xl" data-webinar-demo-register>
                                Register Free
                                <i class="fa-solid fa-arrow-right music-launch-btn__icon music-launch-btn__icon--diagonal" aria-hidden="true"></i>
                            </a>
                        </div>
                    </article>
                </div>
                <div class="swiper-slide" data-webinar-demo="true">
                    <article class="music-launch-webinar-card">
                        <div class="music-launch-webinar-card__main">
                            <p class="music-launch-webinar-card__eyebrow">Upcoming webinars <span class="music-launch-webinar-card__demo-badge">Demo data</span></p>
                            <ul class="music-launch-webinar-card__list">
                                <li><h3 class="music-launch-webinar-card__title">Beat Making &amp; Sound Design</h3></li>
                                <li><p>Explore creative beat-making techniques, digital instruments and sound design to produce your own unique music.</p></li>
                                <li><p><strong>Instructor :</strong>&nbsp; Demo Instructor&nbsp; |&nbsp; Music Producer</p></li>
                                <li><p><strong>Who it’s for :</strong> Beginners, beat makers and electronic music enthusiasts.</p></li>
                            </ul>
                            <div class="music-launch-webinar-card__meta">
                                <div class="music-launch-webinar-card__meta-item">
                                    <span class="music-launch-webinar-card__icon" aria-hidden="true"><i class="fa-regular fa-calendar-days"></i></span>
                                    <p><strong>Date :</strong><br><time datetime="2027-01-26">26 / Jan / 2027</time></p>
                                </div>
                                <span class="music-launch-webinar-card__divider" aria-hidden="true"></span>
                                <div class="music-launch-webinar-card__meta-item">
                                    <span class="music-launch-webinar-card__icon" aria-hidden="true"><i class="fa-regular fa-clock"></i></span>
                                    <p><strong>Time:</strong><br>10:00AM IST</p>
                                </div>
                            </div>
                        </div>
                        <div class="music-launch-webinar-card__aside">
                            <p class="music-launch-webinar-card__eyebrow">Free webinars &amp; masterclasses</p>
                            <p class="music-launch-webinar-card__heading">Curious About Music Production? <span class="music-launch-text-gradient">Start Here.</span></p>
                            <p class="music-launch-webinar-card__text">Join our free webinars and masterclasses. Explore new techniques, discover how music is made and learn directly from experienced professionals. No commitment — just music and learning.</p>
                            <!-- DEMO webinar: registration is intentionally not connected to any service. -->
                            <a href="/music/masterclass-register.php" class="music-launch-btn music-launch-btn--gold music-launch-btn--xl" data-webinar-demo-register>
                                Register Free
                                <i class="fa-solid fa-arrow-right music-launch-btn__icon music-launch-btn__icon--diagonal" aria-hidden="true"></i>
                            </a>
                        </div>
                    </article>
                </div>
                <!-- ============ END DEMO DATA ============ -->
            </div>
        </div>
        <div class="music-launch-webinars-section-main__pagination"></div>
    </div>
</section>

<!-- ================= TOOLS ================= -->
<section class="music-launch-sponsors-section-main" aria-labelledby="music-launch-sponsors-title">
    <img src="/images/music-launch-tools-bg.svg" class="music-launch-sponsors-section-main__bg" alt="" loading="lazy">
    <div class="container-fluid music-launch-container">
        <p class="music-launch-sponsors-section-main__eyebrow" data-aos="fade-up">Tools of the studio</p>
        <h2 class="music-launch-sponsors-section-main__title" id="music-launch-sponsors-title" data-aos="fade-up" data-aos-delay="60">Cutting-edge <span class="music-launch-text-gradient">hardware &amp; software</span></h2>
        <p class="music-launch-sponsors-section-main__lead" data-aos="fade-up" data-aos-delay="120">Get to know the tools covered in the courses, from capturing a performance to polishing the final mix.</p>

        <div class="music-launch-sponsors-section-main__grid" data-aos="fade-in">
            <span class="music-launch-sponsors-section-main__vline music-launch-sponsors-section-main__vline--1" aria-hidden="true"></span>
            <span class="music-launch-sponsors-section-main__vline music-launch-sponsors-section-main__vline--2" aria-hidden="true"></span>
            <span class="music-launch-sponsors-section-main__vline music-launch-sponsors-section-main__vline--3" aria-hidden="true"></span>
            <span class="music-launch-sponsors-section-main__hline" aria-hidden="true"></span>

            <div class="music-launch-sponsors-section-main__cell music-launch-sponsors-section-main__cell--top music-launch-sponsors-section-main__cell--fl">
                <img src="/images/music-launch-tool-fl-studio.png" class="music-launch-tool-image" width="102" height="102" alt="FL Studio" loading="lazy">
            </div>
            <div class="music-launch-sponsors-section-main__cell music-launch-sponsors-section-main__cell--top music-launch-sponsors-section-main__cell--fabfilter">
                <img src="/images/music-launch-tool-fabfilter.png" class="music-launch-tool-image" width="103" height="105" alt="FabFilter" loading="lazy">
            </div>
            <div class="music-launch-sponsors-section-main__cell music-launch-sponsors-section-main__cell--top music-launch-sponsors-section-main__cell--ableton">
                <img src="/images/music-launch-tool-ableton.png" class="music-launch-tool-image" width="103" height="103" alt="Ableton Live" loading="lazy">
            </div>
            <div class="music-launch-sponsors-section-main__cell music-launch-sponsors-section-main__cell--top music-launch-sponsors-section-main__cell--izotope">
                <img src="/images/music-launch-tool-izotope.png" class="music-launch-tool-image" width="203" height="76" alt="iZotope" loading="lazy">
            </div>
            <div class="music-launch-sponsors-section-main__cell music-launch-sponsors-section-main__cell--bottom music-launch-sponsors-section-main__cell--logic">
                <span class="music-launch-tool-sprite music-launch-tool-sprite--logic"><img src="/images/music-launch-tools-sprite.png" alt="Logic Pro" loading="lazy"></span>
            </div>
            <div class="music-launch-sponsors-section-main__cell music-launch-sponsors-section-main__cell--bottom music-launch-sponsors-section-main__cell--waves">
                <span class="music-launch-tool-logo music-launch-tool-logo--waves"><img src="/images/music-launch-tool-waves-mask.png" alt="Waves" loading="lazy"></span>
            </div>
            <div class="music-launch-sponsors-section-main__cell music-launch-sponsors-section-main__cell--bottom music-launch-sponsors-section-main__cell--cubase">
                <span class="music-launch-tool-crop music-launch-tool-crop--cubase"><img src="/images/music-launch-tool-cubase.png" alt="Steinberg Cubase" loading="lazy"></span>
            </div>
            <div class="music-launch-sponsors-section-main__cell music-launch-sponsors-section-main__cell--bottom music-launch-sponsors-section-main__cell--ni">
                <img src="/images/music-launch-tool-native-instruments.png" class="music-launch-tool-image" width="138" height="98" alt="Native Instruments" loading="lazy">
            </div>
        </div>
    </div>
</section>

<!-- ================= FAQ ================= -->
<section class="music-launch-faq-section-main" aria-labelledby="music-launch-faq-title">
    <div class="container-fluid music-launch-container">
        <h2 class="music-launch-faq-section-main__title" id="music-launch-faq-title" data-aos="fade-up">Frequently asked <span class="music-launch-text-gradient">questions</span></h2>
        <div class="accordion music-launch-faq-section-main__list" id="music-launch-faq-accordion">
            <div class="accordion-item music-launch-faq-section-main__item" data-aos="fade-up">
                <h3 class="accordion-header music-launch-faq-section-main__header" id="music-launch-faq-heading-1">
                    <button class="accordion-button collapsed music-launch-faq-section-main__question" type="button" data-bs-toggle="collapse" data-bs-target="#music-launch-faq-answer-1" aria-expanded="false" aria-controls="music-launch-faq-answer-1">
                        <span>Do I need previous music production experience?</span>
                        <span class="music-launch-faq-section-main__toggle-icon" aria-hidden="true"><i class="fa-solid fa-plus"></i><i class="fa-solid fa-minus"></i></span>
                    </button>
                </h3>
                <div id="music-launch-faq-answer-1" class="accordion-collapse collapse" aria-labelledby="music-launch-faq-heading-1" data-bs-parent="#music-launch-faq-accordion">
                    <div class="accordion-body music-launch-faq-section-main__answer">No previous music production experience is required for the Music Production course. Basic musical understanding is recommended. For Mixing &amp; Mastering, basic DAW familiarity is recommended.</div>
                </div>
            </div>
            <div class="accordion-item music-launch-faq-section-main__item" data-aos="fade-up">
                <h3 class="accordion-header music-launch-faq-section-main__header" id="music-launch-faq-heading-2">
                    <button class="accordion-button collapsed music-launch-faq-section-main__question" type="button" data-bs-toggle="collapse" data-bs-target="#music-launch-faq-answer-2" aria-expanded="false" aria-controls="music-launch-faq-answer-2">
                        <span>Can singers and instrumentalists join?</span>
                        <span class="music-launch-faq-section-main__toggle-icon" aria-hidden="true"><i class="fa-solid fa-plus"></i><i class="fa-solid fa-minus"></i></span>
                    </button>
                </h3>
                <div id="music-launch-faq-answer-2" class="accordion-collapse collapse" aria-labelledby="music-launch-faq-heading-2" data-bs-parent="#music-launch-faq-accordion">
                    <div class="accordion-body music-launch-faq-section-main__answer">Yes. Both courses can support singers, instrumentalists and musicians who want greater control over creating and shaping their music.</div>
                </div>
            </div>
            <div class="accordion-item music-launch-faq-section-main__item" data-aos="fade-up">
                <h3 class="accordion-header music-launch-faq-section-main__header" id="music-launch-faq-heading-3">
                    <button class="accordion-button collapsed music-launch-faq-section-main__question" type="button" data-bs-toggle="collapse" data-bs-target="#music-launch-faq-answer-3" aria-expanded="false" aria-controls="music-launch-faq-answer-3">
                        <span>What is the difference between the two courses?</span>
                        <span class="music-launch-faq-section-main__toggle-icon" aria-hidden="true"><i class="fa-solid fa-plus"></i><i class="fa-solid fa-minus"></i></span>
                    </button>
                </h3>
                <div id="music-launch-faq-answer-3" class="accordion-collapse collapse" aria-labelledby="music-launch-faq-heading-3" data-bs-parent="#music-launch-faq-accordion">
                    <div class="accordion-body music-launch-faq-section-main__answer">Music Production focuses on creating and arranging a track, recording and developing it into a production. Mixing &amp; Mastering focuses on balancing, refining and preparing recorded or produced music for final delivery.</div>
                </div>
            </div>
            <div class="accordion-item music-launch-faq-section-main__item" data-aos="fade-up">
                <h3 class="accordion-header music-launch-faq-section-main__header" id="music-launch-faq-heading-4">
                    <button class="accordion-button collapsed music-launch-faq-section-main__question" type="button" data-bs-toggle="collapse" data-bs-target="#music-launch-faq-answer-4" aria-expanded="false" aria-controls="music-launch-faq-answer-4">
                        <span>How long is each course?</span>
                        <span class="music-launch-faq-section-main__toggle-icon" aria-hidden="true"><i class="fa-solid fa-plus"></i><i class="fa-solid fa-minus"></i></span>
                    </button>
                </h3>
                <div id="music-launch-faq-answer-4" class="accordion-collapse collapse" aria-labelledby="music-launch-faq-heading-4" data-bs-parent="#music-launch-faq-accordion">
                    <div class="accordion-body music-launch-faq-section-main__answer">Each course has 16 sessions, with every session lasting approximately 1–1.5 hours.</div>
                </div>
            </div>
            <div class="accordion-item music-launch-faq-section-main__item" data-aos="fade-up">
                <h3 class="accordion-header music-launch-faq-section-main__header" id="music-launch-faq-heading-5">
                    <button class="accordion-button collapsed music-launch-faq-section-main__question" type="button" data-bs-toggle="collapse" data-bs-target="#music-launch-faq-answer-5" aria-expanded="false" aria-controls="music-launch-faq-answer-5">
                        <span>Who can enroll?</span>
                        <span class="music-launch-faq-section-main__toggle-icon" aria-hidden="true"><i class="fa-solid fa-plus"></i><i class="fa-solid fa-minus"></i></span>
                    </button>
                </h3>
                <div id="music-launch-faq-answer-5" class="accordion-collapse collapse" aria-labelledby="music-launch-faq-heading-5" data-bs-parent="#music-launch-faq-accordion">
                    <div class="accordion-body music-launch-faq-section-main__answer">The learning paths are grouped into Kids (8–15 years) and Adults (15+ years).</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= CTA ================= -->
<section class="music-launch-cta-section-main" aria-labelledby="music-launch-cta-title">
    <div class="music-launch-cta-section-main__backdrop" aria-hidden="true">
        <img src="/images/music-launch-cta-bg.webp" class="music-launch-cta-section-main__photo" width="1440" height="414" loading="lazy" alt="">
        <img src="/images/music-launch-cta-sound-circle.svg" class="music-launch-cta-section-main__decoration" width="929" height="929" loading="lazy" alt="">
    </div>
    <div class="container-fluid music-launch-container">
        <div class="music-launch-cta-section-main__content" data-aos="fade-up">
            <h2 class="music-launch-cta-section-main__title" id="music-launch-cta-title">Your music. Your sound. Your next step.</h2>
            <p class="music-launch-cta-section-main__lead">Start with curiosity, build your skills and bring your own music to life.</p>
            <div class="d-flex flex-wrap music-launch-cta-section-main__actions">
                <a href="/music/course-application.php?course=Music+Production" class="music-launch-btn music-launch-btn--gold">
                    Explore Music Production
                    <i class="fa-solid fa-arrow-right music-launch-btn__icon" aria-hidden="true"></i>
                </a>
                <a href="/music/course-application.php?course=Mixing+%26+Mastering" class="music-launch-btn music-launch-btn--outline">
                    Explore Mixing &amp; Mastering
                    <i class="fa-solid fa-arrow-right music-launch-btn__icon" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </div>
</section>

</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>
