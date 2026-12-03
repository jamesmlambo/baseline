{{-- NOTIF-01: alert sounds, made in the browser (no sound files). Settings are kept per device in localStorage. --}}
<script>
    (() => {
        if (window.LodgeSounds) {
            return;
        }

        const PREFS = 'lodge-sounds';
        const RECENT = 'lodge-sounds-recent';
        let context = null;

        const prefs = () => {
            try {
                return Object.assign({ on: true, volume: 0.7, repeat: true }, JSON.parse(localStorage.getItem(PREFS) || '{}'));
            } catch (error) {
                return { on: true, volume: 0.7, repeat: true };
            }
        };

        const audio = () => {
            if (! context) {
                const AudioContext = window.AudioContext || window.webkitAudioContext;
                context = AudioContext ? new AudioContext() : null;
            }

            return context;
        };

        const changed = () => window.dispatchEvent(new CustomEvent('lodge-sounds-changed'));

        // Browsers only allow sound after the person has clicked or typed on the page once.
        const unlock = () => {
            const audioContext = audio();

            if (audioContext && audioContext.state === 'suspended') {
                audioContext.resume().then(changed).catch(() => {});
            } else {
                changed();
            }
        };

        ['pointerdown', 'keydown', 'touchstart'].forEach((name) => window.addEventListener(name, unlock, { passive: true }));

        // A soft bell: a sine tone with a few overtones that die away.
        const bell = (audioContext, out, start, frequency, length, level = 1, overtones = [[1, 1], [2, 0.35], [3, 0.12]]) => {
            overtones.forEach(([multiple, amount]) => {
                const tone = audioContext.createOscillator();
                const volume = audioContext.createGain();
                const fade = length / (multiple > 1 ? multiple * 0.7 : 1);

                tone.type = 'sine';
                tone.frequency.value = frequency * multiple;
                volume.gain.setValueAtTime(0.0001, start);
                volume.gain.exponentialRampToValueAtTime(level * amount, start + 0.01);
                volume.gain.exponentialRampToValueAtTime(0.0001, start + fade);
                tone.connect(volume).connect(out);
                tone.start(start);
                tone.stop(start + length + 0.05);
            });
        };

        const bright = [[1, 1], [2, 0.5], [3, 0.25]];
        const counterBell = [[1, 1], [2.76, 0.45], [5.4, 0.2]];

        const SOUNDS = {
            // Guest request or message: three rising bells, easy to hear across reception.
            guest: (c, o, t) => {
                [[659.25, 0], [830.61, 0.16], [987.77, 0.32]].forEach(([frequency, delay]) => bell(c, o, t + delay, frequency, 1.1));
                bell(c, o, t + 0.32, 1318.51, 1.4, 0.5);
            },
            // Something is late or going wrong: a quick two-tone call, three times.
            urgent: (c, o, t) => {
                for (let i = 0; i < 3; i++) {
                    bell(c, o, t + i * 0.42, 987.77, 0.3, 1, bright);
                    bell(c, o, t + i * 0.42 + 0.18, 739.99, 0.3, 1, bright);
                }
            },
            // New booking: a happy rising chord.
            booking: (c, o, t) => [523.25, 659.25, 783.99, 1046.5].forEach((frequency, i) => bell(c, o, t + i * 0.11, frequency, 0.9, 0.8)),
            email: (c, o, t) => bell(c, o, t, 880, 0.7, 0.6),
            payment: (c, o, t) => {
                bell(c, o, t, 1046.5, 0.6, 0.6);
                bell(c, o, t + 0.14, 783.99, 0.8, 0.6);
            },
            // Kitchen: a counter bell, twice.
            kitchen: (c, o, t) => [0, 0.5].forEach((delay) => bell(c, o, t + delay, 1567.98, 1.6, 0.8, counterBell)),
            // New task: ding-dong.
            task: (c, o, t) => {
                bell(c, o, t, 880, 0.9);
                bell(c, o, t + 0.28, 659.25, 1.2);
            },
            message: (c, o, t) => {
                bell(c, o, t, 1174.66, 0.35, 0.6);
                bell(c, o, t + 0.12, 1567.98, 0.45, 0.6);
            },
            soft: (c, o, t) => bell(c, o, t, 659.25, 0.8, 0.45),
        };

        const play = (name, always = false) => {
            const settings = prefs();
            const audioContext = audio();

            if ((! always && ! settings.on) || ! audioContext || ! SOUNDS[name]) {
                return false;
            }

            if (audioContext.state === 'suspended') {
                audioContext.resume().catch(() => {});
            }

            const out = audioContext.createGain();
            const limiter = audioContext.createDynamicsCompressor();
            out.gain.value = Math.max(0, Math.min(1, settings.volume)) * 0.4;
            out.connect(limiter).connect(audioContext.destination);
            SOUNDS[name](audioContext, out, audioContext.currentTime + 0.02);

            return true;
        };

        // With several tabs open, each alert sounds once.
        const playedRecently = (key) => {
            if (! key) {
                return false;
            }

            try {
                const now = Date.now();
                const recent = JSON.parse(localStorage.getItem(RECENT) || '{}');

                Object.keys(recent).forEach((known) => {
                    if (now - recent[known] > 120000) {
                        delete recent[known];
                    }
                });

                const seen = key in recent;
                recent[key] = now;
                localStorage.setItem(RECENT, JSON.stringify(recent));

                return seen;
            } catch (error) {
                return false;
            }
        };

        window.addEventListener('lodge-alert', (event) => {
            const detail = event.detail || {};

            if ((detail.repeat && ! prefs().repeat) || playedRecently(detail.key)) {
                return;
            }

            play(detail.sound);
        });

        window.LodgeSounds = {
            play,
            prefs,
            unlock,
            save: (changes) => {
                localStorage.setItem(PREFS, JSON.stringify(Object.assign(prefs(), changes)));
                changed();
            },
            ready: () => context !== null && context.state === 'running',
        };
    })();
</script>
