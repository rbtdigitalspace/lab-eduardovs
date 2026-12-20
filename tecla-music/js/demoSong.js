/**
 * Canción demo generada por código (sin archivos ni internet).
 * Se sintetiza muestra por muestra en JavaScript y su mapa de notas
 * sale de la propia partitura, así que queda perfectamente sincronizado.
 */
class DemoSong {
  static TITLE = 'Neon Pulse (música demo)';
  static BPM = 128;
  static BARS = 40;
  static T0 = 0.3;                                   // silencio inicial (s)

  static get beat(){ return 60 / this.BPM; }
  static get eighth(){ return this.beat / 2; }
  static get bar(){ return this.beat * 4; }
  static barStart(b){ return this.T0 + b * this.bar; }

  // Progresión Am – F – C – G
  static CHORDS = [[57, 60, 64], [53, 57, 60], [48, 52, 55], [55, 59, 62]];
  static BASS = [45, 41, 48, 43];

  // Melodía de 4 compases: [posición en corcheas, nota MIDI, duración en corcheas]
  static PHRASE_A = [
    [0, 76, 2], [2, 74, 1], [3, 72, 1], [4, 69, 2], [6, 72, 2],
    [8, 69, 2], [10, 72, 1], [11, 74, 1], [12, 72, 3], [15, 69, 1],
    [16, 67, 2], [18, 72, 2], [20, 76, 2], [22, 74, 1], [23, 72, 1],
    [24, 74, 2], [26, 71, 2], [28, 67, 4]
  ];
  static PHRASE_B = [
    [0, 76, 2], [2, 74, 1], [3, 72, 1], [4, 69, 2], [6, 72, 2],
    [8, 69, 2], [10, 72, 1], [11, 74, 1], [12, 72, 3], [15, 69, 1],
    [16, 67, 2], [18, 72, 2], [20, 76, 2], [22, 79, 1], [23, 81, 1],
    [24, 79, 2], [26, 76, 2], [28, 81, 4]
  ];

  static section(b){
    if (b < 4)  return { name: 'intro',  pad: 1, hat: 1 };
    if (b < 12) return { name: 'groove', kick: 1, hat: 1, bass: 1 };
    if (b < 20) return { name: 'build',  kick: 1, snare: 1, hat: 1, bass: 1, lead: 1 };
    if (b < 24) return { name: 'break',  pad: 1, lead: 1 };
    if (b < 36) return { name: 'drop',   kick: 1, snare: 1, hat: 1, bass: 1, pad: 1, lead: 1 };
    return             { name: 'outro',  kick: 1, hat: 1, pad: 1 };
  }

  /** Lista de eventos musicales (la "partitura"). */
  static events(){
    if (this._events) return this._events;
    const ev = { kick: [], snare: [], hat: [], bass: [], pad: [], lead: [] };
    for (let b = 0; b < this.BARS; b++){
      const s = this.section(b), t0 = this.barStart(b), ch = b % 4;
      for (let q = 0; q < 4; q++){
        const t = t0 + q * this.beat;
        if (s.kick) ev.kick.push({ t, b, q });
        if (s.snare && (q === 1 || q === 3)) ev.snare.push({ t, b, q });
      }
      if (s.hat) for (let e = 0; e < 8; e++)
        ev.hat.push({ t: t0 + e * this.eighth, b, e, off: e % 2 === 1, vol: s.name === 'drop' ? (e % 2 ? 0.22 : 0.1) : 0.08 });
      if (s.bass) for (let e = 0; e < 8; e++)
        ev.bass.push({ t: t0 + e * this.eighth, midi: this.BASS[ch] + (e % 4 === 3 ? 12 : 0), dur: this.eighth * 0.9 });
      if (s.pad) ev.pad.push({ t: t0, chord: this.CHORDS[ch], dur: this.bar });
      if (s.lead && ch === 0){
        const phrase = (b === 16 || b === 28 || b === 32) ? this.PHRASE_B : this.PHRASE_A;
        for (const [pos, midi, len] of phrase)
          ev.lead.push({ t: t0 + pos * this.eighth, midi, dur: len * this.eighth * 0.95, b: b + Math.floor(pos / 8), sec: s.name });
      }
    }
    return (this._events = ev);
  }

  /**
   * Sintetiza la canción muestra por muestra (rápido incluso en celulares)
   * y devuelve un AudioBuffer listo para reproducir.
   */
  static async render(){
    await new Promise(r => setTimeout(r, 0));
    const sr = 44100;
    const len = Math.ceil((this.T0 + this.BARS * this.bar + 2) * sr);
    const L = new Float32Array(len), R = new Float32Array(len);
    const leadBus = new Float32Array(len);
    const f = m => 440 * Math.pow(2, (m - 69) / 12);
    const TAU = Math.PI * 2;

    // filtro biquad (fórmulas RBJ)
    const biquad = (type, freq, q) => {
      const w = TAU * freq / sr, cs = Math.cos(w), al = Math.sin(w) / (2 * q);
      let b0, b1, b2;
      if (type === 'lp'){ b0 = (1 - cs) / 2; b1 = 1 - cs; b2 = b0; }
      else if (type === 'hp'){ b0 = (1 + cs) / 2; b1 = -(1 + cs); b2 = b0; }
      else { b0 = al; b1 = 0; b2 = -al; }                    // pasa banda
      const a0 = 1 + al, a1 = -2 * cs, a2 = 1 - al;
      let x1 = 0, x2 = 0, y1 = 0, y2 = 0;
      return x => { const y = (b0 * x + b1 * x1 + b2 * x2 - a1 * y1 - a2 * y2) / a0; x2 = x1; x1 = x; y2 = y1; y1 = y; return y; };
    };
    // envolvente: subida lineal y caída exponencial hasta ~0 al final
    const envAt = (i, att, n) => i < att ? i / att : Math.exp(-6.9 * (i - att) / Math.max(1, n - att));
    const wave = (type, ph) => {
      const x = ph - Math.floor(ph);
      if (type === 'saw') return 2 * x - 1;
      if (type === 'square') return x < 0.5 ? 0.8 : -0.8;
      if (type === 'tri') return 1 - 4 * Math.abs(x - 0.5);
      return Math.sin(TAU * x);
    };
    const mix = (buf, i, v) => { if (i >= 0 && i < len) buf[i] += v; };

    const tone = (t, freq, type, vol, attack, dur, cutoff, panL = 1, panR = 1, bus = null) => {
      const s0 = Math.floor(t * sr), n = Math.floor(dur * sr), att = Math.max(1, Math.floor(attack * sr));
      const lp = biquad('lp', cutoff, 0.8); let ph = 0; const inc = freq / sr;
      for (let i = 0; i < n; i++){
        const v = lp(wave(type, ph)) * vol * envAt(i, att, n); ph += inc;
        if (bus) mix(bus, s0 + i, v); else { mix(L, s0 + i, v * panL); mix(R, s0 + i, v * panR); }
      }
    };
    const noiseHit = (t, dur, type, freq, vol, q = 1, panL = 1, panR = 1) => {
      const s0 = Math.floor(t * sr), n = Math.floor(dur * sr), flt = biquad(type, freq, q);
      for (let i = 0; i < n; i++){
        const v = flt(Math.random() * 2 - 1) * vol * envAt(i, 20, n);
        mix(L, s0 + i, v * panL); mix(R, s0 + i, v * panR);
      }
    };

    const ev = this.events();
    for (const k of ev.kick){
      const s0 = Math.floor(k.t * sr), n = Math.floor(0.38 * sr); let ph = 0;
      for (let i = 0; i < n; i++){
        const tt = i / sr, fr = 42 + 108 * Math.exp(-tt / 0.045);
        ph += fr / sr;
        const v = Math.sin(TAU * ph) * 0.95 * envAt(i, 60, n);
        mix(L, s0 + i, v); mix(R, s0 + i, v);
      }
    }
    for (const s of ev.snare){
      noiseHit(s.t, 0.18, 'bp', 1800, 0.9, 0.8);
      tone(s.t, 190, 'tri', 0.3, 0.002, 0.1, 2000);
    }
    ev.hat.forEach((h, idx) => noiseHit(h.t, h.off ? 0.09 : 0.04, 'hp', 7500, h.vol * 1.6, 0.7, idx % 2 ? 0.7 : 1, idx % 2 ? 1 : 0.7));
    for (const n of ev.bass) tone(n.t, f(n.midi), 'saw', 0.3, 0.005, n.dur, 650);
    for (const p of ev.pad) for (const m of p.chord){
      tone(p.t, f(m) * Math.pow(2, -7 / 1200), 'saw', 0.05, 0.25, p.dur, 1400, 1, 0.35);
      tone(p.t, f(m) * Math.pow(2, 7 / 1200), 'saw', 0.05, 0.25, p.dur, 1400, 0.35, 1);
    }
    for (const n of ev.lead) tone(n.t, f(n.midi), 'square', 0.1, 0.008, n.dur, 3200, 1, 1, leadBus);

    // melodía con eco (rebota entre izquierda y derecha)
    const d = Math.floor(this.eighth * 3 * sr);
    const echo = new Float32Array(len);
    for (let i = 0; i < len; i++){
      echo[i] = leadBus[i] + (i >= d ? echo[i - d] * 0.3 : 0);
      const wetV = i >= d ? echo[i - d] * 0.3 : 0;
      L[i] += leadBus[i] + ((Math.floor(i / d) % 2) ? wetV : 0);
      R[i] += leadBus[i] + ((Math.floor(i / d) % 2) ? 0 : wetV);
    }

    // normalizar y saturación suave para que no sature
    let peak = 0;
    for (let i = 0; i < len; i++) peak = Math.max(peak, Math.abs(L[i]), Math.abs(R[i]));
    const g = peak > 0 ? 1.8 / peak : 1;
    for (let i = 0; i < len; i++){ L[i] = Math.tanh(L[i] * g) * 0.9; R[i] = Math.tanh(R[i] * g) * 0.9; }

    let buffer;
    try { buffer = new AudioBuffer({ length: len, sampleRate: sr, numberOfChannels: 2 }); }
    catch (_){
      const OAC = window.OfflineAudioContext || window.webkitOfflineAudioContext;
      buffer = new OAC(2, 1, sr).createBuffer(2, len, sr);
    }
    buffer.getChannelData(0).set(L);
    buffer.getChannelData(1).set(R);
    return buffer;
  }

  /** Mapa de notas según dificultad, sacado de la partitura. */
  static beatmap(difficulty = 'normal'){
    const ev = this.events(), out = [];
    const add = (t, lane, pri, chord = false) => out.push({ t, lane, pri, chord });
    const DRUM_LANES = [1, 2, 0, 3];                  // zigzag por tiempo del compás
    const leadLane = m => ({ 67: 0, 69: 1, 71: 1, 72: 2, 74: 2, 76: 3, 79: 3, 81: 3 })[m] ?? 1;
    const neighbor = l => (l < 3 ? l + 1 : l - 1);
    const gap = { easy: 0.85, normal: 0.42, hard: 0.2, expert: 0.11 }[difficulty] ?? 0.42;

    for (const k of ev.kick){
      const sec = this.section(k.b).name;
      if (difficulty === 'easy'){
        if (k.q === 0 || k.q === 2) add(k.t, k.b % 2 ? (k.q ? 3 : 0) : (k.q ? 2 : 1), 2);
      } else {
        add(k.t, DRUM_LANES[k.q], 2);
        if ((difficulty === 'hard' || difficulty === 'expert') && sec === 'drop' && k.q === 0)
          add(k.t, neighbor(DRUM_LANES[k.q]), 2, true);               // acorde en el 1 del compás
        if (difficulty === 'expert' && sec === 'drop' && k.q === 2)
          add(k.t, neighbor(DRUM_LANES[k.q]), 2, true);
      }
    }
    for (const n of ev.lead){
      const inBreak = n.sec === 'break';
      if (difficulty === 'easy' || difficulty === 'normal'){ if (inBreak) add(n.t, leadLane(n.midi), 1); }
      else add(n.t, leadLane(n.midi), inBreak ? 1 : 0);
    }
    if (difficulty === 'expert')
      for (const h of ev.hat) if (h.off && this.section(h.b).name !== 'intro')
        add(h.t, (DRUM_LANES[Math.floor(h.e / 2)] + 2) % 4, 0);

    // ordenar, quitar duplicados y respetar la separación mínima
    out.sort((a, b) => a.t - b.t || b.pri - a.pri);
    const res = []; let lastT = -1;
    for (const n of out){
      const same = Math.abs(n.t - lastT) < 0.005;
      if (same){
        if (!n.chord) continue;                       // solo se apilan los acordes pedidos
        if (res.some(r => Math.abs(r.time - n.t) < 0.005 && r.lane === n.lane)) continue;
      } else if (n.t - lastT < gap - 0.005) continue;
      res.push({ time: n.t, lane: n.lane, hit: false, missed: false });
      lastT = n.t;
    }
    return res;
  }
}
