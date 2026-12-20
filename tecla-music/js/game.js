// Polyfill de roundRect para navegadores antiguos (Safari < 16)
if (!CanvasRenderingContext2D.prototype.roundRect){
  CanvasRenderingContext2D.prototype.roundRect = function (x, y, w, h, r){
    r = Math.min(r, w / 2, h / 2);
    this.moveTo(x + r, y); this.arcTo(x + w, y, x + w, y + h, r); this.arcTo(x + w, y + h, x, y + h, r);
    this.arcTo(x, y + h, x, y, r); this.arcTo(x, y, x + w, y, r); this.closePath();
  };
}

class RhythmGame {
  constructor(canvasId, onFinishCallback){
    this.canvas = document.getElementById(canvasId);
    this.ctx = this.canvas.getContext('2d');
    this.onFinish = onFinishCallback;

    this.audioCtx = null;
    this.sourceNode = null;
    this.audioBuffer = null;
    this.beatmap = [];

    this.isPlaying = false;
    this.startTime = 0;
    this.w = 800; this.h = 600;

    this.score = 0;
    this.combo = 0;
    this.maxCombo = 0;
    this.stats = { perfect: 0, great: 0, good: 0, miss: 0 };
    this.feedback = { text: '', color: '#fff', alpha: 0 };

    this.keyPressed = [false, false, false, false];
    this.laneKeys = ['ArrowLeft', 'ArrowDown', 'ArrowUp', 'ArrowRight'];
    this.pointers = new Map();                       // dedo/puntero → carril
    this.isTouch = window.matchMedia && matchMedia('(pointer: coarse)').matches;

    this.settings = {
      scrollSpeed: 700,
      arrowShape: 'arrow',
      laneColors: ['#ff4d6d', '#00b4d8', '#06d6a0', '#ffd166'],
      offsetMs: 0                                    // ajuste manual de sincronía
    };

    this.resize();
    this.bindEvents();
  }

  resize(){
    const parentH = this.canvas.parentElement ? this.canvas.parentElement.clientHeight : 0;
    const hud = document.querySelector('.hud');
    const hudH = hud ? hud.offsetHeight : 70;
    this.w = window.innerWidth || 800;
    this.h = Math.max(320, (parentH > 120 ? parentH : window.innerHeight) - hudH);
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    this.canvas.width = Math.round(this.w * dpr);
    this.canvas.height = Math.round(this.h * dpr);
    this.canvas.style.width = this.w + 'px';
    this.canvas.style.height = this.h + 'px';
    this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }

  updateSettings(newSettings){ Object.assign(this.settings, newSettings); }

  setLaneKey(lane, code){
    if (lane < 0 || lane > 3 || !code) return;
    const existingLane = this.laneKeys.indexOf(code);
    if (existingLane !== -1 && existingLane !== lane) this.laneKeys[existingLane] = this.laneKeys[lane];
    this.laneKeys[lane] = code;
    return [...this.laneKeys];
  }

  // Geometría de la pista (más ancha en pantallas táctiles)
  layout(){
    const laneWidth = this.isTouch ? Math.min(150, this.w / 4.2) : Math.min(110, this.w / 5);
    const trackW = laneWidth * 4;
    return { laneWidth, trackW, startX: (this.w - trackW) / 2, receptorY: this.h - (this.isTouch ? 120 : 110) };
  }

  laneFromX(clientX){
    const r = this.canvas.getBoundingClientRect();
    const { laneWidth, startX } = this.layout();
    return Math.max(0, Math.min(3, Math.floor((clientX - r.left - startX) / laneWidth)));
  }

  bindEvents(){
    window.addEventListener('resize', () => this.resize());
    window.addEventListener('orientationchange', () => setTimeout(() => this.resize(), 300));

    window.addEventListener('keydown', (e) => {
      if (!this.isPlaying || e.repeat) return;
      const lane = this.laneKeys.indexOf(e.code);
      if (lane !== -1){ e.preventDefault(); this.keyPressed[lane] = true; this.handleHit(lane); }
    });
    window.addEventListener('keyup', (e) => {
      const lane = this.laneKeys.indexOf(e.code);
      if (lane !== -1) this.keyPressed[lane] = false;
    });

    // Toques en pantalla (multitáctil) y clic con mouse
    const down = (e) => {
      if (!this.isPlaying) return;
      e.preventDefault();
      this.isTouch = this.isTouch || e.pointerType === 'touch';
      const lane = this.laneFromX(e.clientX);
      this.pointers.set(e.pointerId, lane);
      this.keyPressed[lane] = true;
      this.handleHit(lane);
    };
    const up = (e) => {
      const lane = this.pointers.get(e.pointerId);
      if (lane === undefined) return;
      this.pointers.delete(e.pointerId);
      if (![...this.pointers.values()].includes(lane)) this.keyPressed[lane] = false;
    };
    this.canvas.addEventListener('pointerdown', down);
    this.canvas.addEventListener('pointerup', up);
    this.canvas.addEventListener('pointercancel', up);
    this.canvas.addEventListener('pointerleave', up);
    this.canvas.addEventListener('contextmenu', e => e.preventDefault());
  }

  // Tiempo de la canción compensando la latencia de salida del dispositivo
  songTime(){
    const lat = (this.audioCtx.outputLatency || this.audioCtx.baseLatency || 0) + this.settings.offsetMs / 1000;
    return this.audioCtx.currentTime - this.startTime - lat;
  }

  start(audioCtx, audioBuffer, beatmap){
    this.resize();
    this.audioCtx = audioCtx;
    this.audioBuffer = audioBuffer;
    this.beatmap = beatmap.map(n => ({ ...n, hit: false, missed: false })).sort((a, b) => a.time - b.time);

    this.score = 0; this.combo = 0; this.maxCombo = 0;
    this.stats = { perfect: 0, great: 0, good: 0, miss: 0 };
    this.feedback.alpha = 0;
    this.keyPressed = [false, false, false, false];
    this.pointers.clear();

    this.sourceNode = this.audioCtx.createBufferSource();
    this.sourceNode.buffer = this.audioBuffer;
    this.sourceNode.connect(this.audioCtx.destination);
    this.sourceNode.onended = () => { if (this.isPlaying) this.stop(true); };

    this.startTime = this.audioCtx.currentTime + 0.15;
    this.sourceNode.start(this.startTime);
    this.isPlaying = true;

    this.updateHUD();
    requestAnimationFrame(() => this.loop());
  }

  stop(completed = false){
    this.isPlaying = false;
    if (this.sourceNode){
      this.sourceNode.onended = null;
      try { this.sourceNode.stop(); } catch (_) {}
      try { this.sourceNode.disconnect(); } catch (_) {}
      this.sourceNode = null;
    }
    if (completed && this.onFinish){
      this.onFinish({ score: this.score, maxCombo: this.maxCombo, accuracy: this.calculateAccuracy(), stats: this.stats });
    }
  }

  handleHit(lane){
    const t = this.songTime();
    let targetNote = null, minDiff = Infinity;

    for (const note of this.beatmap){
      if (note.time > t + 0.2) break;
      if (note.lane === lane && !note.hit && !note.missed){
        const diff = Math.abs(note.time - t);
        if (diff < minDiff){ minDiff = diff; targetNote = note; }
      }
    }

    if (targetNote && minDiff <= 0.16){
      targetNote.hit = true;
      this.combo++;
      if (this.combo > this.maxCombo) this.maxCombo = this.combo;
      if (minDiff <= 0.05){ this.score += 300 + this.combo * 5; this.stats.perfect++; this.showFeedback('PERFECT', '#38bdf8'); }
      else if (minDiff <= 0.10){ this.score += 150 + this.combo * 2; this.stats.great++; this.showFeedback('GREAT', '#06d6a0'); }
      else { this.score += 50; this.stats.good++; this.showFeedback('GOOD', '#ffd166'); }
      this.updateHUD();
    }
  }

  showFeedback(text, color){ this.feedback = { text, color, alpha: 1 }; }

  calculateAccuracy(){
    const total = this.stats.perfect + this.stats.great + this.stats.good + this.stats.miss;
    if (total === 0) return 100;
    const weighted = this.stats.perfect + this.stats.great * 0.7 + this.stats.good * 0.4;
    return Math.round((weighted / total) * 100);
  }

  updateHUD(){
    document.getElementById('hud-score').textContent = this.score.toLocaleString();
    document.getElementById('hud-combo').textContent = `${this.combo}x`;
    document.getElementById('hud-acc').textContent = `${this.calculateAccuracy()}%`;
  }

  loop(){
    if (!this.isPlaying) return;

    const t = this.songTime();
    const { w, h, ctx } = this;
    const { laneWidth, trackW, startX, receptorY } = this.layout();
    ctx.clearRect(0, 0, w, h);

    ctx.fillStyle = 'rgba(10, 15, 28, 0.75)';
    ctx.fillRect(startX, 0, trackW, h);

    // barra de progreso de la canción
    const prog = Math.max(0, Math.min(1, t / this.audioBuffer.duration));
    ctx.fillStyle = 'rgba(255,255,255,0.12)'; ctx.fillRect(startX, 0, trackW, 4);
    ctx.fillStyle = '#38bdf8'; ctx.fillRect(startX, 0, trackW * prog, 4);

    for (let i = 0; i < 4; i++){
      const lx = startX + i * laneWidth;
      if (this.keyPressed[i]){
        const grad = ctx.createLinearGradient(0, receptorY - 180, 0, receptorY + 40);
        grad.addColorStop(0, 'rgba(0,0,0,0)');
        grad.addColorStop(1, this.settings.laneColors[i] + '55');
        ctx.fillStyle = grad;
        ctx.fillRect(lx, receptorY - 180, laneWidth, 220);
      }
      ctx.strokeStyle = 'rgba(255,255,255,0.08)';
      ctx.strokeRect(lx, 0, laneWidth, h);
      this.drawNoteShape(lx + laneWidth / 2, receptorY, laneWidth * 0.36, i, this.settings.laneColors[i], true, this.keyPressed[i]);
    }

    // zona táctil marcada bajo los receptores
    if (this.isTouch){
      ctx.fillStyle = 'rgba(255,255,255,0.04)';
      ctx.fillRect(startX, receptorY + laneWidth * 0.45, trackW, h);
      ctx.fillStyle = 'rgba(255,255,255,0.35)'; ctx.font = '600 12px system-ui, sans-serif'; ctx.textAlign = 'center';
      ctx.fillText('Toca el carril cuando la nota llegue', w / 2, h - 14);
    }

    for (const note of this.beatmap){
      if (note.hit || note.missed) continue;
      if (t - note.time > 0.16){
        note.missed = true; this.combo = 0; this.stats.miss++;
        this.showFeedback('MISS', '#ef4444'); this.updateHUD();
        continue;
      }
      const y = receptorY - (note.time - t) * this.settings.scrollSpeed;
      if (y < -60) break;                            // las siguientes están aún más arriba
      if (y <= h + 50){
        const cx = startX + note.lane * laneWidth + laneWidth / 2;
        this.drawNoteShape(cx, y, laneWidth * 0.36, note.lane, this.settings.laneColors[note.lane], false, false);
      }
    }

    if (this.feedback.alpha > 0){
      ctx.save();
      ctx.globalAlpha = this.feedback.alpha;
      ctx.font = '800 28px Segoe UI, system-ui, sans-serif';
      ctx.textAlign = 'center';
      ctx.fillStyle = this.feedback.color;
      ctx.fillText(this.feedback.text, w / 2, receptorY - 110);
      ctx.restore();
      this.feedback.alpha -= 0.03;
    }

    requestAnimationFrame(() => this.loop());
  }

  drawNoteShape(x, y, size, lane, color, isReceptor, isPressed){
    const ctx = this.ctx;
    ctx.save();
    ctx.translate(x, y);
    if (isPressed) ctx.scale(0.9, 0.9);
    const shape = this.settings.arrowShape;

    if (shape === 'circle'){
      ctx.beginPath(); ctx.arc(0, 0, size, 0, Math.PI * 2);
      if (isReceptor){ ctx.strokeStyle = color; ctx.lineWidth = 4; ctx.stroke(); }
      else { ctx.fillStyle = color; ctx.fill(); ctx.strokeStyle = '#ffffff'; ctx.lineWidth = 2.5; ctx.stroke(); }
    } else if (shape === 'bar'){
      const bw = size * 2.1, bh = size * 0.65;
      ctx.beginPath(); ctx.roundRect(-bw / 2, -bh / 2, bw, bh, 8);
      if (isReceptor){ ctx.strokeStyle = color; ctx.lineWidth = 3; ctx.stroke(); }
      else { ctx.fillStyle = color; ctx.fill(); }
    } else {
      const rotations = [Math.PI, Math.PI / 2, -Math.PI / 2, 0];
      ctx.rotate(rotations[lane]);
      ctx.beginPath();
      ctx.moveTo(size, 0);
      ctx.lineTo(-size * 0.2, -size * 0.85);
      ctx.lineTo(-size * 0.2, -size * 0.35);
      ctx.lineTo(-size, -size * 0.35);
      ctx.lineTo(-size, size * 0.35);
      ctx.lineTo(-size * 0.2, size * 0.35);
      ctx.lineTo(-size * 0.2, size * 0.85);
      ctx.closePath();
      if (isReceptor){ ctx.strokeStyle = 'rgba(255,255,255,0.45)'; ctx.lineWidth = 3; ctx.stroke(); }
      else { ctx.fillStyle = color; ctx.fill(); ctx.strokeStyle = '#ffffff'; ctx.lineWidth = 2; ctx.stroke(); }
    }
    ctx.restore();
  }
}
