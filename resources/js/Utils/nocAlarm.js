// Source counterpart of the alarm helpers already present in the deployed NOC bundle.
let audioContext = null;
let activeSirenStop = null;

export const initNocAudioContext = () => {
    if (typeof window === 'undefined') return null;
    if (!audioContext) {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (AudioContext) audioContext = new AudioContext();
    }
    if (audioContext?.state === 'suspended') audioContext.resume().catch(() => {});
    return audioContext;
};

export const stopActiveNocSiren = () => {
    if (typeof activeSirenStop === 'function') {
        try { activeSirenStop(); } catch {}
        activeSirenStop = null;
    }
};

export const playNocChime = (frequency = 880, duration = 0.16) => {
    try {
        const context = initNocAudioContext();
        if (!context) return;
        const now = context.currentTime;
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(frequency, now);
        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.exponentialRampToValueAtTime(0.2, now + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + duration);
        oscillator.connect(gain);
        gain.connect(context.destination);
        oscillator.start(now);
        oscillator.stop(now + duration + 0.04);
    } catch {}
};

export const playNocSoftWarningBeep = () => {
    try {
        const context = initNocAudioContext();
        if (!context) return;
        const now = context.currentTime;
        [{ frequency: 659.25, start: 0, duration: 0.12 }, { frequency: 523.25, start: 0.15, duration: 0.18 }]
            .forEach(({ frequency, start, duration }) => {
                const oscillator = context.createOscillator();
                const gain = context.createGain();
                oscillator.type = 'triangle';
                oscillator.frequency.setValueAtTime(frequency, now + start);
                gain.gain.setValueAtTime(0.0001, now + start);
                gain.gain.exponentialRampToValueAtTime(0.18, now + start + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + start + duration);
                oscillator.connect(gain);
                gain.connect(context.destination);
                oscillator.start(now + start);
                oscillator.stop(now + start + duration + 0.05);
            });
    } catch {}
};

export const playNocSiren = () => {
    try {
        const context = initNocAudioContext();
        if (!context) return;
        stopActiveNocSiren();
        const now = context.currentTime;
        const cycles = 3;
        const halfCycle = 0.42;
        const duration = cycles * halfCycle * 2;
        const low = 620;
        const high = 960;
        const primary = context.createOscillator();
        const secondary = context.createOscillator();
        const filter = context.createBiquadFilter();
        const gain = context.createGain();
        primary.type = 'sawtooth';
        secondary.type = 'triangle';
        secondary.detune.setValueAtTime(6, now);
        filter.type = 'lowpass';
        filter.Q.setValueAtTime(2.2, now);
        primary.frequency.setValueAtTime(low, now);
        secondary.frequency.setValueAtTime(low, now);
        filter.frequency.setValueAtTime(low * 2.4, now);
        for (let cycle = 0; cycle < cycles; cycle++) {
            const peak = now + cycle * halfCycle * 2 + halfCycle;
            const trough = now + (cycle + 1) * halfCycle * 2;
            for (const oscillator of [primary, secondary]) {
                oscillator.frequency.linearRampToValueAtTime(high, peak);
                oscillator.frequency.linearRampToValueAtTime(low, trough);
            }
            filter.frequency.linearRampToValueAtTime(high * 2.2, peak);
            filter.frequency.linearRampToValueAtTime(low * 2.4, trough);
        }
        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.exponentialRampToValueAtTime(0.22, now + 0.05);
        gain.gain.setValueAtTime(0.22, Math.max(now + 0.06, now + duration - 0.14));
        gain.gain.exponentialRampToValueAtTime(0.0001, now + duration + 0.04);
        primary.connect(filter);
        secondary.connect(filter);
        filter.connect(gain);
        gain.connect(context.destination);
        let stopped = false;
        const stop = () => {
            if (stopped) return;
            stopped = true;
            try {
                const time = context.currentTime;
                gain.gain.cancelScheduledValues(time);
                gain.gain.setValueAtTime(Math.max(gain.gain.value, 0.0001), time);
                gain.gain.exponentialRampToValueAtTime(0.0001, time + 0.04);
                primary.stop(time + 0.05);
                secondary.stop(time + 0.05);
            } catch {}
            if (activeSirenStop === stop) activeSirenStop = null;
        };
        activeSirenStop = stop;
        primary.onended = () => { if (activeSirenStop === stop) activeSirenStop = null; };
        primary.start(now);
        secondary.start(now);
        primary.stop(now + duration + 0.08);
        secondary.stop(now + duration + 0.08);
    } catch (error) {
        console.warn('NOC Siren playback error:', error);
    }
};

export const speakMitraDownAlert = (text) => {
    try {
        if (typeof window === 'undefined' || !('speechSynthesis' in window) || !text) return;
        window.speechSynthesis.cancel();
        const utterance = new SpeechSynthesisUtterance(text);
        utterance.lang = 'id-ID';
        utterance.rate = 1.02;
        utterance.pitch = 1;
        utterance.volume = 0.95;
        window.speechSynthesis.speak(utterance);
    } catch {}
};
