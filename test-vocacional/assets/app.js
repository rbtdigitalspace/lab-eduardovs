/**
 * app.js — Lógica del navegador.
 *
 * Bloques:
 *   1. api(): única función que habla con el servidor (fetch a los endpoints REST).
 *   2. Pantallas: inicio, test e informe.
 *   3. Chat: pintar mensajes y enviar respuestas.
 *   4. Radar SVG: dibuja los 6 puntajes RIASEC sin librerías.
 *   5. Informe: convierte el JSON del informe en HTML.
 */
(function () {
  'use strict';

  const DIMS = ['R', 'I', 'A', 'S', 'E', 'C'];
  let RIASEC = {};          // codigo -> {nombre, color, ...}
  let ocupado = false;

  const $ = id => document.getElementById(id);

  // ---------------------------------------------------------------
  // 1. Comunicación con la API REST
  // ---------------------------------------------------------------
  async function api(endpoint, metodo, cuerpo) {
    const opciones = { method: metodo, headers: {} };
    if (cuerpo !== undefined) {
      opciones.headers['Content-Type'] = 'application/json';
      opciones.body = JSON.stringify(cuerpo);
    }
    const r = await fetch('api/' + endpoint, opciones);
    let datos = {};
    try { datos = await r.json(); } catch (e) { /* respuesta vacía o no JSON */ }
    if (!r.ok) throw new Error(datos.error || 'Ocurrió un error (' + r.status + ').');
    return datos;
  }

  function escapar(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  // ---------------------------------------------------------------
  // 2. Pantallas
  // ---------------------------------------------------------------
  function mostrar(pantalla) {
    ['pantalla-inicio', 'pantalla-test', 'pantalla-informe'].forEach(id => $(id).classList.toggle('oculto', id !== pantalla));
    window.scrollTo(0, 0);
  }

  async function empezar() {
    const boton = $('btn-empezar');
    boton.disabled = true;
    try {
      const datos = await api('iniciar.php', 'POST', { nombre: $('nombre').value.trim() });
      $('mensajes').innerHTML = '';
      agregarMensaje('ia', datos.pregunta);
      actualizarEstado(datos.estado);
      mostrar('pantalla-test');
      $('respuesta').focus();
    } catch (e) {
      alert(e.message);
    }
    boton.disabled = false;
  }

  // ---------------------------------------------------------------
  // 3. Chat
  // ---------------------------------------------------------------
  function agregarMensaje(clase, texto) {
    const d = document.createElement('div');
    d.className = 'msg ' + clase;
    d.textContent = texto;
    $('mensajes').appendChild(d);
    $('mensajes').scrollTop = $('mensajes').scrollHeight;
    return d;
  }

  function agregarEvidencias(evidencias) {
    if (!evidencias || !evidencias.length) return;
    const d = document.createElement('div');
    d.className = 'chip-evidencia';
    d.innerHTML = 'Detecté: ' + evidencias.map(e => {
      const info = RIASEC[e.dimension] || {};
      const signo = e.intensidad < 0 ? '−' : '+' + e.intensidad;
      return '<span style="background:' + escapar(info.color || '#888') + '" title="' + escapar(e.frase) + '">' +
        escapar(info.nombre || e.dimension) + ' ' + signo + '</span>';
    }).join('');
    $('mensajes').appendChild(d);
  }

  async function enviarRespuesta(ev) {
    ev.preventDefault();
    const texto = $('respuesta').value.trim();
    if (!texto || ocupado) return;
    ocupado = true;
    $('respuesta').value = '';
    agregarMensaje('joven', texto);
    const espera = agregarMensaje('ia', 'Pensando…');
    try {
      const datos = await api('responder.php', 'POST', { respuesta: texto });
      espera.remove();
      agregarEvidencias(datos.evidencias_nuevas);
      agregarMensaje('ia', datos.pregunta);
      actualizarEstado(datos.estado);
    } catch (e) {
      espera.remove();
      agregarMensaje('error', e.message);
      $('respuesta').value = texto;   // para que no tenga que escribir de nuevo
    }
    ocupado = false;
    $('respuesta').focus();
  }

  function actualizarEstado(estado) {
    if (!estado) return;
    $('avance-num').textContent = estado.avance + '%';
    $('barra-relleno').style.width = estado.avance + '%';
    dibujarRadar($('radar'), estado.puntajes);
    $('leyenda').innerHTML = DIMS.map(d =>
      '<li><b style="color:' + escapar((RIASEC[d] || {}).color) + '">' + d + '</b>' +
      escapar((RIASEC[d] || {}).nombre || '') + ' · ' + Math.max(0, estado.puntajes[d].puntaje) + '</li>').join('');
    const terminado = estado.terminado;
    $('zona-final').classList.toggle('oculto', !terminado);
    $('formulario').classList.toggle('oculto', terminado);
    $('btn-informe-anticipado').classList.toggle('oculto', terminado || estado.turnos < 5);
  }

  async function pedirInforme(ev) {
    const boton = ev.currentTarget;
    if (boton.id === 'btn-informe-anticipado' && !confirm('¿Terminar ahora? Con más respuestas el informe sale más preciso.')) return;
    boton.disabled = true;
    const textoOriginal = boton.textContent;
    boton.textContent = 'Preparando tu informe…';
    try {
      const datos = await api('informe.php', 'POST', {});
      pintarInforme(datos.informe, datos.estado);
      mostrar('pantalla-informe');
    } catch (e) {
      alert(e.message);
    }
    boton.disabled = false;
    boton.textContent = textoOriginal;
  }

  // ---------------------------------------------------------------
  // 4. Radar SVG
  // ---------------------------------------------------------------
  function dibujarRadar(svg, puntajes) {
    const cx = 150, cy = 150, r = 100;
    const maximo = Math.max(4, ...DIMS.map(d => puntajes[d].puntaje));
    const punto = (i, f) => {
      const ang = (-90 + i * 60) * Math.PI / 180;
      return [cx + r * f * Math.cos(ang), cy + r * f * Math.sin(ang)];
    };
    let html = '';
    [1 / 3, 2 / 3, 1].forEach(f => {
      html += '<polygon points="' + DIMS.map((_, i) => punto(i, f).join(',')).join(' ') + '" fill="none" stroke="#e2e0ef"/>';
    });
    DIMS.forEach((d, i) => {
      const [x, y] = punto(i, 1);
      const [lx, ly] = punto(i, 1.22);
      html += '<line x1="' + cx + '" y1="' + cy + '" x2="' + x + '" y2="' + y + '" stroke="#e2e0ef"/>';
      html += '<text x="' + lx + '" y="' + (ly + 5) + '" text-anchor="middle" font-size="15" font-weight="700" fill="' +
        escapar((RIASEC[d] || {}).color || '#555') + '">' + d + '</text>';
    });
    const valores = DIMS.map((d, i) => punto(i, Math.max(0, puntajes[d].puntaje) / maximo));
    html += '<polygon points="' + valores.map(p => p.join(',')).join(' ') + '" fill="rgba(75,63,214,.22)" stroke="#4b3fd6" stroke-width="2"/>';
    valores.forEach(([x, y]) => { html += '<circle cx="' + x + '" cy="' + y + '" r="3.5" fill="#4b3fd6"/>'; });
    svg.innerHTML = html;
  }

  // ---------------------------------------------------------------
  // 5. Informe
  // ---------------------------------------------------------------
  function pintarInforme(inf, estado) {
    const lista = arr => '<ul>' + (arr || []).map(x => '<li>' + escapar(x) + '</li>').join('') + '</ul>';
    const dims = (inf.dimensiones || []).map(d => {
      const info = RIASEC[d.codigo] || {};
      return '<div class="dim" style="border-color:' + escapar(info.color) + '"><b>' + escapar(d.codigo + ' · ' + (info.nombre || '')) +
        '</b><br>' + escapar(d.comentario) + '</div>';
    }).join('');
    const rutas = (inf.rutas || []).map(r =>
      '<div class="ruta"><div class="tipo">' + escapar(r.tipo) + '</div><div class="nombre">' + escapar(r.nombre) +
      '</div><p>' + escapar(r.por_que) + '</p></div>').join('');

    $('informe').innerHTML =
      '<div class="cabecera">' +
        '<svg class="radar-informe" viewBox="0 0 300 300"></svg>' +
        '<div><div class="etiqueta">Informe vocacional' + (inf.nombre ? ' de ' + escapar(inf.nombre) : '') + ' · ' + escapar(inf.fecha) + '</div>' +
        '<div class="codigo">' + escapar(inf.codigo) + '</div><h1>' + escapar(inf.titulo) + '</h1></div>' +
      '</div>' +
      '<p>' + escapar(inf.resumen) + '</p>' +
      '<h2>Tus intereses principales</h2>' + dims +
      '<h2>Fortalezas que mostraste</h2>' + lista(inf.fortalezas) +
      '<h2>Rutas para explorar</h2><div class="rutas">' + rutas + '</div>' +
      '<h2>Siguientes pasos</h2>' + lista(inf.siguientes_pasos) +
      '<div class="nota">' + escapar(inf.nota_confianza) +
        '<br><br>Este informe se basa en el modelo RIASEC de Holland y en una conversación con IA. Es una orientación para explorar, no un diagnóstico ni una prueba psicológica. Conversa tus resultados con un orientador, tu familia o personas que trabajen en las carreras que te interesen.</div>';
    dibujarRadar($('informe').querySelector('.radar-informe'), estado.puntajes);
  }

  // ---------------------------------------------------------------
  // Arranque: carga RIASEC y recupera un test en curso si existe
  // ---------------------------------------------------------------
  async function arrancar() {
    try {
      const datos = await fetch('data/riasec.json').then(r => r.json());
      datos.dimensiones.forEach(d => { RIASEC[d.codigo] = d; });
    } catch (e) { /* el radar funciona igual sin colores */ }

    try {
      const datos = await api('estado.php', 'GET');
      if (datos.estado) {
        datos.conversacion.forEach(m => agregarMensaje(m.rol, m.texto));
        actualizarEstado(datos.estado);
        if (datos.informe) {
          pintarInforme(datos.informe, datos.estado);
          mostrar('pantalla-informe');
        } else {
          mostrar('pantalla-test');
        }
      }
    } catch (e) { /* sin test previo: se queda en inicio */ }
  }

  $('btn-empezar').addEventListener('click', empezar);
  $('nombre').addEventListener('keydown', e => { if (e.key === 'Enter') empezar(); });
  $('formulario').addEventListener('submit', enviarRespuesta);
  $('respuesta').addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); $('formulario').requestSubmit(); }
  });
  $('btn-informe').addEventListener('click', pedirInforme);
  $('btn-informe-anticipado').addEventListener('click', pedirInforme);
  $('btn-reiniciar').addEventListener('click', () => { if (confirm('¿Empezar de nuevo? Se borrará esta conversación.')) mostrar('pantalla-inicio'); });
  $('btn-nuevo').addEventListener('click', () => mostrar('pantalla-inicio'));

  arrancar();
})();
