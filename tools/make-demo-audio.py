#!/usr/bin/env python3
"""
Generate the two DEMO tracks for the Before/After audio player.

One original composition (written in this file, no samples or third-party audio)
is rendered twice from the same notes, so both files have exactly the same music
and length:

  audio/before-audio.mp3  "raw" demo recording: dry, mono, unbalanced levels,
                          muddy low-mids, harsh hi-hats, hum and hiss, quiet, no compression
  audio/after-audio.mp3   "produced" version: balanced levels, EQ (low cut, cleaned mids,
                          presence and air), compression, stereo panning, delay and reverb,
                          limited to -1 dBFS

Replace either file with real audio at any time (same file names): no JavaScript changes needed.

With --projects it instead writes four DEMO clips for the "Projects & work" card players to
audio/projects/ (beat-arrangement, vocal-production, mix-a-multitrack, final-master).
Needs: python3 with numpy and scipy, and ffmpeg (libmp3lame).   Run:  python3 tools/make-demo-audio.py
"""
import pathlib, subprocess, tempfile, wave
import numpy as np
from scipy import signal

SR = 44100
BPM = 100
BEAT = 60 / BPM               # 0.6 s
BAR = 4 * BEAT                # 2.4 s
BARS = 10                     # 24 s
LENGTH = BARS * BAR
N = int(LENGTH * SR)
rng = np.random.default_rng(2027)   # fixed seed: same output every run

def midi_hz(n): return 440.0 * 2 ** ((n - 69) / 12)
def t_of(n): return np.arange(n) / SR

def adsr(n, a=0.005, d=0.1, s=0.7, r=0.1):
    env = np.full(n, s, dtype=float)
    na, nd, nr = int(a * SR), int(d * SR), int(r * SR)
    na = max(1, min(na, n)); env[:na] = np.linspace(0, 1, na)
    nd = max(1, min(nd, n - na)); env[na:na + nd] = np.linspace(1, s, nd)
    nr = max(1, min(nr, n)); env[-nr:] *= np.linspace(1, 0, nr)
    return env

def place(track, sig, start):
    i = int(start * SR)
    if i >= len(track): return
    j = min(len(track), i + len(sig))
    track[i:j] += sig[:j - i]

# ---------------- instruments ----------------
def kick():
    n = int(0.45 * SR); t = t_of(n)
    f = 45 + 90 * np.exp(-t * 30)
    ph = 2 * np.pi * np.cumsum(f) / SR
    return np.sin(ph) * np.exp(-t * 7) + 0.25 * np.sin(ph * 2) * np.exp(-t * 25)

def snare():
    n = int(0.3 * SR); t = t_of(n)
    noise = rng.standard_normal(n) * np.exp(-t * 18)
    b, a = signal.butter(2, [1200, 8000], 'band', fs=SR)
    return 0.7 * signal.lfilter(b, a, noise) + 0.5 * np.sin(2 * np.pi * 185 * t) * np.exp(-t * 30)

def hat(open_=False):
    n = int((0.25 if open_ else 0.06) * SR); t = t_of(n)
    b, a = signal.butter(4, 7000, 'high', fs=SR)
    return signal.lfilter(b, a, rng.standard_normal(n)) * np.exp(-t * (12 if open_ else 70))

def bass(note, dur):
    n = int(dur * SR); t = t_of(n); f = midi_hz(note)
    saw = 2 * ((t * f) % 1) - 1
    b, a = signal.butter(2, 380, 'low', fs=SR)
    return (0.6 * signal.lfilter(b, a, saw) + 0.5 * np.sin(2 * np.pi * f * t)) * adsr(n, 0.005, 0.15, 0.6, 0.06)

def pad(notes, dur):
    n = int(dur * SR); t = t_of(n); out = np.zeros(n)
    for note in notes:
        for det in (-0.12, 0.0, 0.12):
            f = midi_hz(note + det)
            out += 2 * ((t * f + rng.random()) % 1) - 1
    b, a = signal.butter(2, 1800, 'low', fs=SR)
    return signal.lfilter(b, a, out / (3 * len(notes))) * adsr(n, 0.25, 0.3, 0.8, 0.4)

def pluck(note, dur):
    n = int(dur * SR); t = t_of(n); f = midi_hz(note)
    tri = 2 * np.abs(2 * ((t * f) % 1) - 1) - 1
    return (0.8 * tri + 0.3 * np.sin(2 * np.pi * 2 * f * t) * np.exp(-t * 6)) * adsr(n, 0.004, 0.25, 0.35, 0.12)

# ---------------- composition (A minor, Am - F - C - G) ----------------
CHORDS = [[57, 60, 64], [53, 57, 60], [48, 52, 55], [55, 59, 62]]   # Am F C G
ROOTS = [45, 41, 36, 43]
# 2-bar melody phrase (beat offset, midi note, length in beats); answered on the second pass
PHRASE_A = [(0, 76, .5), (.5, 74, .5), (1, 72, 1), (2, 69, .5), (2.5, 72, .5), (3, 74, 1),
            (4, 72, .5), (4.5, 69, .5), (5, 67, 1), (6, 69, 1.5), (7.5, 71, .5)]
PHRASE_B = [(0, 72, .5), (.5, 74, .5), (1, 76, 1), (2, 79, .5), (2.5, 76, .5), (3, 74, 1),
            (4, 72, .5), (4.5, 74, .5), (5, 71, 1), (6, 69, 2)]

def render_stems():
    st = {k: np.zeros(N) for k in ('kick', 'snare', 'hats', 'bass', 'pad', 'lead')}
    for bar in range(BARS):
        t0 = bar * BAR
        chord, root = CHORDS[bar % 4], ROOTS[bar % 4]
        st['pad'] += 0  # keep key order
        place(st['pad'], pad(chord, BAR + 0.3), t0)
        if bar >= 1:   # drums enter in bar 2
            for b in (0, 2.5): place(st['kick'], kick(), t0 + b * BEAT)
            if bar % 2: place(st['kick'], kick() * 0.7, t0 + 3.5 * BEAT)
            for b in (1, 3): place(st['snare'], snare(), t0 + b * BEAT)
            for e in range(8): place(st['hats'], hat(open_=(e == 7)) * (1.0 if e % 2 == 0 else 0.6), t0 + e * BEAT / 2)
        if bar >= 1:   # bass
            for b, off in ((0, 0), (1.5, 0), (2, 12), (3, 7)):
                place(st['bass'], bass(root + off, BEAT * (0.9 if b != 1.5 else 0.45)), t0 + b * BEAT)
        if bar >= 2 and bar < BARS - 0:   # melody from bar 3
            phrase = PHRASE_A if (bar // 2) % 2 == 1 else PHRASE_B
            if bar % 2 == 0:
                for beat, note, ln in phrase:
                    place(st['lead'], pluck(note, ln * BEAT * 0.95), t0 + beat * BEAT)
    return st

# ---------------- processing helpers ----------------
def filt(x, kind, f, order=2):
    b, a = signal.butter(order, f, kind, fs=SR)
    return signal.lfilter(b, a, x)

def peaking(x, f0, gain_db, q=1.0):
    A = 10 ** (gain_db / 40); w = 2 * np.pi * f0 / SR; al = np.sin(w) / (2 * q)
    b = [1 + al * A, -2 * np.cos(w), 1 - al * A]; a = [1 + al / A, -2 * np.cos(w), 1 - al / A]
    return signal.lfilter(np.array(b) / a[0], np.array(a) / a[0], x)

def compress(x, thresh_db=-18, ratio=3.0, attack=0.01, release=0.15, makeup_db=0):
    env_in = np.abs(x) if x.ndim == 1 else np.max(np.abs(x), axis=1)
    # smoothed envelope via one-pole filters (attack and release approximated with two passes)
    ea = np.exp(-1 / (attack * SR)); er = np.exp(-1 / (release * SR))
    fast = signal.lfilter([1 - ea], [1, -ea], env_in)
    env = np.maximum(fast, signal.lfilter([1 - er], [1, -er], env_in))
    lvl = 20 * np.log10(env + 1e-9)
    gr = np.where(lvl > thresh_db, (thresh_db - lvl) * (1 - 1 / ratio), 0.0)
    g = 10 ** ((gr + makeup_db) / 20)
    return x * (g if x.ndim == 1 else g[:, None])

def reverb_ir(seconds=1.6, seed=7):
    r = np.random.default_rng(seed); n = int(seconds * SR); t = t_of(n)
    ir = r.standard_normal((n, 2)) * np.exp(-t * 4.2)[:, None]
    ir[:, 0] = filt(ir[:, 0], 'low', 6000); ir[:, 1] = filt(ir[:, 1], 'low', 6000)
    return ir / np.max(np.abs(ir))

def pan(x, p):  # p -1 left .. +1 right, constant power
    a = (p + 1) * np.pi / 4
    return np.stack([x * np.cos(a), x * np.sin(a)], axis=1)

def limit(x, ceiling_db=-1.0):
    peak = np.max(np.abs(x)); target = 10 ** (ceiling_db / 20)
    y = np.tanh(x / peak * 1.25) / np.tanh(1.25)   # gentle soft clip
    return y * target

def fades(x, fin=0.02, fout=1.2):
    a, b = int(fin * SR), int(fout * SR)
    x[:a] *= np.linspace(0, 1, a)[:, None] if x.ndim > 1 else np.linspace(0, 1, a)
    x[-b:] *= np.linspace(1, 0, b)[:, None] if x.ndim > 1 else np.linspace(1, 0, b)
    return x

# ---------------- the two mixes ----------------
def mix_raw(st):
    """A rough demo: one mono room mic, unbalanced, muddy, harsh hats, hum + hiss, no processing."""
    lv = dict(kick=0.45, snare=0.35, hats=0.55, bass=0.25, pad=0.65, lead=0.95)
    m = sum(st[k] * v for k, v in lv.items())
    m = peaking(m, 300, +7, 0.8)            # boxy, muddy room
    m = filt(m, 'low', 9000)                # dull top
    t = t_of(N)
    m += 0.012 * np.sin(2 * np.pi * 50 * t) + 0.006 * np.sin(2 * np.pi * 150 * t)   # mains hum
    m += 0.006 * rng.standard_normal(N)     # hiss
    m = m / np.max(np.abs(m)) * 10 ** (-9 / 20)   # quiet, peaks at -9 dBFS
    return fades(np.stack([m, m], axis=1))

def mix_produced(st):
    """Balanced, EQ'd, compressed, stereo, with space; limited to -1 dBFS."""
    kick_ = compress(peaking(filt(st['kick'], 'high', 35), 60, +3, 1.0), -20, 4, 0.005, 0.1)
    snare_ = compress(peaking(filt(st['snare'], 'high', 120), 4500, +3, 0.9), -22, 4, 0.003, 0.12)
    hats_ = peaking(filt(st['hats'], 'high', 600), 9000, -3, 0.8)
    bass_ = compress(peaking(filt(st['bass'], 'high', 35), 300, -4, 1.2), -24, 4, 0.01, 0.2)
    pad_ = peaking(filt(st['pad'], 'high', 180), 350, -4, 0.9)
    lead_ = compress(peaking(filt(st['lead'], 'high', 200), 3000, +3, 0.9), -20, 3, 0.005, 0.15)

    bus = (pan(kick_, 0) * 0.85 + pan(snare_, 0.05) * 0.6 + pan(hats_, 0.35) * 0.22 +
           pan(bass_, 0) * 0.75 + pan(pad_, -0.45) * 0.28 + pan(pad_, 0.45) * 0.28 + pan(lead_, 0.1) * 0.5)
    # stereo delay on the lead (dotted eighth)
    d = int(BEAT * 0.75 * SR)
    delay = np.zeros_like(bus); delay[d:, 0] = lead_[:-d] * 0.16; delay[2 * d:, 1] = lead_[:-2 * d] * 0.11
    bus += delay
    # reverb send: pad, lead, snare
    send = pan(pad_, 0) * 0.25 + pan(lead_, 0) * 0.3 + pan(snare_, 0) * 0.2
    ir = reverb_ir()
    wet = np.stack([signal.fftconvolve(send[:, c], ir[:, c])[:N] for c in range(2)], axis=1)
    bus += wet * 0.12
    bus = peaking(bus.T, 11000, +2, 0.7).T                    # air
    bus = compress(bus, -14, 2.0, 0.02, 0.25, makeup_db=2)    # glue
    return fades(limit(bus, -1.0))

def write_mp3(x, out):
    x = np.clip(x, -1, 1)
    pcm = (x * 32767).astype('<i2')
    with tempfile.TemporaryDirectory() as tmp:
        wav = pathlib.Path(tmp) / 'mix.wav'
        with wave.open(str(wav), 'wb') as w:
            w.setnchannels(2); w.setsampwidth(2); w.setframerate(SR); w.writeframes(pcm.tobytes())
        subprocess.run(['ffmpeg', '-loglevel', 'error', '-y', '-i', str(wav), '-codec:a', 'libmp3lame',
                        '-b:a', '192k', '-metadata', 'title=Music Launch demo (' + out.stem + ')',
                        '-metadata', 'comment=Original demo audio generated by tools/make-demo-audio.py',
                        str(out)], check=True)

def project_clips(st):
    """DEMO clips for the four Projects & work cards (same original composition)."""
    silent = np.zeros(N)
    beat = dict(st, lead=silent)                                   # drums, bass and chords only
    vocal = dict(st, kick=silent * 0, snare=st['snare'] * 0.3, hats=st['hats'] * 0.3,
                 bass=st['bass'] * 0.5, lead=st['lead'] * 1.4)     # lead line featured (stands in for a vocal)
    mix = mix_produced(st)
    mix = mix / np.max(np.abs(mix)) * 10 ** (-4 / 20)              # balanced mix before mastering: more headroom
    return {'beat-arrangement': mix_produced(beat), 'vocal-production': mix_produced(vocal),
            'mix-a-multitrack': mix, 'final-master': mix_produced(st)}

if __name__ == '__main__':
    import sys
    root = pathlib.Path(__file__).resolve().parent.parent
    (root / 'audio').mkdir(exist_ok=True)
    stems = render_stems()
    if '--projects' in sys.argv:
        (root / 'audio' / 'projects').mkdir(exist_ok=True)
        for name, x in project_clips(stems).items():
            write_mp3(x, root / 'audio' / 'projects' / (name + '.mp3'))
        print('Wrote 4 DEMO project clips to audio/projects/ (%.1f s each)' % LENGTH)
    else:
        write_mp3(mix_raw(stems), root / 'audio' / 'before-audio.mp3')
        write_mp3(mix_produced(stems), root / 'audio' / 'after-audio.mp3')
        print('Wrote audio/before-audio.mp3 and audio/after-audio.mp3 (%.1f s each)' % LENGTH)
