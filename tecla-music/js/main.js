document.addEventListener('DOMContentLoaded', () => {
  const bubbles = new BubbleSystem('bubbles-canvas');

  let audioCtx = null;
  let demoBuffer = null;
  let currentBuffer = null;
  let currentSource = null;            // 'demo' | 'file'
  let difficulty = 'normal';

  const $ = id => document.getElementById(id);
  const btnStart = $('btn-start');
  const statusText = $('loading-status');
  const fileLabel = $('file-name');
  const btnDemo = $('btn-use-demo');

  // En iPhone, que el sonido salga aunque el interruptor de silencio esté activado (iOS 17+)
  try { if (navigator.audioSession) navigator.audioSession.type = 'playback'; } catch (_) {}

  const getCtx = () => {
    if (!audioCtx){
      const AC = window.AudioContext || window.webkitAudioContext;
      audioCtx = new AC();
    }
    return audioCtx;
  };

  // Desbloqueo del audio en el primer toque (requisito de iOS/Android)
  const unlock = () => {
    const ctx = getCtx();
    if (ctx.state === 'suspended') ctx.resume();
    try {
      const b = ctx.createBuffer(1, 1, 22050), s = ctx.createBufferSource();
      s.buffer = b; s.connect(ctx.destination); s.start(0);
    } catch (_) {}
    window.removeEventListener('pointerdown', unlock, true);
    window.removeEventListener('keydown', unlock, true);
  };
  window.addEventListener('pointerdown', unlock, true);
  window.addEventListener('keydown', unlock, true);

  // decodeAudioData compatible con navegadores viejos (versión con callbacks)
  const decode = (ctx, arrayBuffer) => new Promise((resolve, reject) => {
    try {
      const p = ctx.decodeAudioData(arrayBuffer, resolve, reject);
      if (p && typeof p.then === 'function') p.then(resolve, reject);
    } catch (err){ reject(err); }
  });

  // file.arrayBuffer() no existe en iOS antiguos: respaldo con FileReader
  const readFile = (file) => file.arrayBuffer ? file.arrayBuffer() : new Promise((resolve, reject) => {
    const fr = new FileReader();
    fr.onload = () => resolve(fr.result);
    fr.onerror = () => reject(fr.error);
    fr.readAsArrayBuffer(file);
  });

  const setReady = (buffer, source, label) => {
    currentBuffer = buffer;
    currentSource = source;
    fileLabel.textContent = label;
    btnDemo.hidden = source === 'demo' || !demoBuffer;
    btnStart.disabled = false;
  };

  const screens = {
    start: $('start-screen'),
    settings: $('settings-modal'),
    game: $('game-screen'),
    results: $('results-screen')
  };
  const showScreen = (name) => {
    Object.values(screens).forEach(s => s.classList.add('hidden'));
    screens[name].classList.remove('hidden');
    bubbles.setActive(name === 'start' || name === 'settings');
  };

  const game = new RhythmGame('game-canvas', (results) => {
    $('res-score').textContent = results.score.toLocaleString();
    $('res-max-combo').textContent = `${results.maxCombo}x`;
    $('res-acc').textContent = `${results.accuracy}%`;
    $('res-breakdown').textContent =
      `Perfect: ${results.stats.perfect} | Great: ${results.stats.great} | Good: ${results.stats.good} | Miss: ${results.stats.miss}`;
    showScreen('results');
  });

  // 1. Música por defecto (se genera al cargar la página)
  statusText.textContent = 'Preparando música por defecto...';
  DemoSong.render().then((buf) => {
    demoBuffer = buf;
    if (!currentBuffer || currentSource === 'demo'){
      setReady(buf, 'demo', `🎵 ${DemoSong.TITLE}`);
      statusText.textContent = `¡Listo! Duración: ${Math.round(buf.duration)}s. Puedes jugar o subir tu propia canción.`;
    }
  }).catch((err) => {
    console.error('No se pudo generar la música demo:', err);
    statusText.textContent = 'No se pudo generar la música demo. Sube una canción para jugar.';
  });

  btnDemo.addEventListener('click', () => {
    if (!demoBuffer) return;
    setReady(demoBuffer, 'demo', `🎵 ${DemoSong.TITLE}`);
    statusText.textContent = 'Usando la música demo.';
  });

  // 2. Carga y decodificación del audio del usuario
  $('audio-upload').addEventListener('change', async (e) => {
    const file = e.target.files && e.target.files[0];
    e.target.value = '';                             // permite volver a elegir el mismo archivo
    if (!file) return;

    fileLabel.textContent = file.name;
    btnStart.disabled = true;
    statusText.textContent = 'Leyendo y decodificando audio...';

    try {
      const ctx = getCtx();
      const data = await readFile(file);
      const buffer = await decode(ctx, data);
      if (!buffer || buffer.duration < 3) throw new Error('El audio es demasiado corto.');
      setReady(buffer, 'file', `🎵 ${file.name}`);
      statusText.textContent = `¡Listo! Duración: ${Math.round(buffer.duration)}s`;
    } catch (err){
      console.error('Error decodificando audio:', err);
      statusText.textContent = 'No se pudo leer este audio en tu dispositivo. Prueba con un MP3 o M4A estándar (no protegido).';
      if (currentBuffer){ btnStart.disabled = false; fileLabel.textContent = currentSource === 'demo' ? `🎵 ${DemoSong.TITLE}` : fileLabel.textContent; }
    }
  });

  // 3. Iniciar partida
  btnStart.addEventListener('click', async () => {
    if (!currentBuffer) return;
    try {
      const ctx = getCtx();
      if (ctx.state !== 'running') await ctx.resume();

      statusText.textContent = 'Generando notas...';
      await new Promise(r => setTimeout(r, 30));     // deja que se pinte el mensaje

      const beatmap = currentSource === 'demo'
        ? DemoSong.beatmap(difficulty)
        : AudioAnalyzer.generateBeatmap(currentBuffer, difficulty);

      if (!beatmap || beatmap.length === 0){
        statusText.textContent = 'No se detectaron golpes rítmicos. Prueba otra dificultad o canción.';
        return;
      }

      statusText.textContent = '';
      showScreen('game');
      requestAnimationFrame(() => game.start(ctx, currentBuffer, beatmap));
    } catch (err){
      statusText.textContent = 'Error al iniciar la partida. Vuelve a intentarlo.';
      console.error('Error iniciando partida:', err);
    }
  });

  // Navegación
  $('btn-open-settings').addEventListener('click', () => showScreen('settings'));
  $('btn-close-settings').addEventListener('click', () => showScreen('start'));
  $('btn-exit-game').addEventListener('click', () => { game.stop(false); showScreen('start'); });
  $('btn-back-menu').addEventListener('click', () => showScreen('start'));

  // Si la pestaña se oculta en pleno juego, se detiene para no desincronizar
  document.addEventListener('visibilitychange', () => {
    if (document.hidden && game.isPlaying){ game.stop(false); showScreen('start'); statusText.textContent = 'Partida detenida al salir de la página.'; }
  });

  // 4. Reasignación de teclas
  const arrowsLabel = ['←', '↓', '↑', '→'];
  const keybindButtons = document.querySelectorAll('.keybind-btn');
  let listeningLane = null;
  const formatKeyCode = (code) => code.replace(/^Key/, '').replace(/^Digit/, '');
  const refreshKeybindLabels = () => keybindButtons.forEach((btn) => {
    const lane = Number(btn.dataset.lane);
    btn.textContent = `${arrowsLabel[lane]} : ${formatKeyCode(game.laneKeys[lane])}`;
  });
  refreshKeybindLabels();

  keybindButtons.forEach((btn) => btn.addEventListener('click', () => {
    keybindButtons.forEach(b => b.classList.remove('listening'));
    listeningLane = Number(btn.dataset.lane);
    btn.classList.add('listening');
    btn.textContent = `${arrowsLabel[listeningLane]} : Pulsa tecla...`;
  }));

  window.addEventListener('keydown', (e) => {
    if (listeningLane === null) return;
    e.preventDefault(); e.stopPropagation();
    if (e.code !== 'Escape') game.setLaneKey(listeningLane, e.code);
    listeningLane = null;
    keybindButtons.forEach(b => b.classList.remove('listening'));
    refreshKeybindLabels();
  }, true);

  // 5. Personalización
  const customBg = $('custom-bg');
  const gameDimmer = $('game-dimmer');

  $('scroll-speed').addEventListener('input', (e) => {
    const val = Number(e.target.value);
    $('val-speed').textContent = val;
    game.updateSettings({ scrollSpeed: val });
  });

  $('offset').addEventListener('input', (e) => {
    const val = Number(e.target.value);
    $('val-offset').textContent = val > 0 ? `+${val}` : val;
    game.updateSettings({ offsetMs: val });
  });

  $('difficulty-select').addEventListener('change', (e) => { difficulty = e.target.value; });
  $('arrow-shape').addEventListener('change', (e) => game.updateSettings({ arrowShape: e.target.value }));

  ['color-left', 'color-down', 'color-up', 'color-right'].forEach((id, index) => {
    $(id).addEventListener('input', (e) => {
      const updated = [...game.settings.laneColors];
      updated[index] = e.target.value;
      game.updateSettings({ laneColors: updated });
    });
  });

  $('bg-color').addEventListener('input', (e) => { customBg.style.backgroundColor = e.target.value; });
  $('bg-image-upload').addEventListener('change', (e) => {
    const file = e.target.files[0];
    if (!file) return;
    customBg.style.backgroundImage = `url(${URL.createObjectURL(file)})`;
  });
  $('btn-clear-bg').addEventListener('click', () => { customBg.style.backgroundImage = 'none'; });
  $('bg-dim').addEventListener('input', (e) => {
    const val = Number(e.target.value);
    $('val-dim').textContent = val;
    gameDimmer.style.background = `rgba(0, 0, 0, ${val / 100})`;
  });
  $('bubble-color').addEventListener('input', (e) => bubbles.setColor(e.target.value));
});
