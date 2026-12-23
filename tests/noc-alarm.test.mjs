import test from 'node:test';
import assert from 'node:assert/strict';

const load = () => import(`../resources/js/Utils/nocAlarm.js?test=${Math.random()}`);
function fakeAudio() {
    const oscillators = [];
    const parameter = () => ({ value: 0.2, setValueAtTime() {}, exponentialRampToValueAtTime() {}, linearRampToValueAtTime() {}, cancelScheduledValues() {} });
    class AudioContext {
        currentTime = 10;
        state = 'running';
        destination = {};
        createOscillator() {
            const node = { frequency: parameter(), detune: parameter(), stops: [], connect() {}, start() {}, stop(at) { this.stops.push(at); } };
            oscillators.push(node);
            return node;
        }
        createGain() { return { gain: parameter(), connect() {} }; }
        createBiquadFilter() { return { frequency: parameter(), Q: parameter(), connect() {} }; }
    }
    return { AudioContext, oscillators };
}

test('SSR and browsers without audio do not throw', async () => {
    const alarm = await load();
    assert.equal(alarm.initNocAudioContext(), null);
    assert.doesNotThrow(() => { alarm.playNocChime(); alarm.playNocSoftWarningBeep(); alarm.playNocSiren(); alarm.stopActiveNocSiren(); alarm.speakMitraDownAlert('Tes'); });
    globalThis.window = {};
    try { assert.equal(alarm.initNocAudioContext(), null); } finally { delete globalThis.window; }
});

test('chimes and warning beeps stop on a bounded schedule', async () => {
    const fake = fakeAudio();
    globalThis.window = { AudioContext: fake.AudioContext };
    try {
        const alarm = await load();
        alarm.playNocChime();
        alarm.playNocSoftWarningBeep();
        assert.equal(fake.oscillators.length, 3);
        assert.ok(fake.oscillators.every(node => node.stops.length === 1 && node.stops[0] > 10 && node.stops[0] < 11));
    } finally { delete globalThis.window; }
});

test('a new siren stops the previous one and acknowledge is idempotent', async () => {
    const fake = fakeAudio();
    globalThis.window = { AudioContext: fake.AudioContext };
    try {
        const alarm = await load();
        alarm.playNocSiren();
        alarm.playNocSiren();
        assert.equal(fake.oscillators.length, 4);
        assert.equal(fake.oscillators[0].stops.length, 2);
        alarm.stopActiveNocSiren();
        alarm.stopActiveNocSiren();
        assert.ok(fake.oscillators.every(node => node.stops.length === 2));
    } finally { delete globalThis.window; }
});

test('voice announcement retains Indonesian language and cancels queued speech', async () => {
    const spoken = [];
    let cancelled = 0;
    globalThis.window = { speechSynthesis: { cancel() { cancelled++; }, speak(message) { spoken.push(message); } } };
    globalThis.SpeechSynthesisUtterance = class { constructor(text) { this.text = text; } };
    try {
        const alarm = await load();
        alarm.speakMitraDownAlert('Tes mitra down');
        assert.equal(cancelled, 1);
        assert.equal(spoken[0].lang, 'id-ID');
        assert.equal(spoken[0].text, 'Tes mitra down');
    } finally { delete globalThis.window; delete globalThis.SpeechSynthesisUtterance; }
});
