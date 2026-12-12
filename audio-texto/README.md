# Voz a texto con IA en el navegador (Whisper)

Piloto de **Web AI** del Hub de Innovación de **RBT Digital Solutions**.

Es una página web de un solo archivo (`index.html`) que graba audio con el micrófono y lo transcribe con **Whisper**, el modelo de reconocimiento de voz de OpenAI. El modelo se ejecuta **en el equipo del usuario** con [Transformers.js](https://huggingface.co/docs/transformers.js) y WebAssembly: no hay servidor y el audio nunca sale de la computadora.

<!-- Agrega aquí una captura de pantalla: ![Vista de la aplicación](captura.png) -->

---

## Qué hace

- **Graba audio** con un clic, con cronómetro y medidor de volumen en tiempo real.
- **Transcribe con Whisper** y va mostrando el texto a medida que se genera.
- Permite **subir un archivo de audio** (por ejemplo, la grabación de una clase o reunión).
- Puedes **editar el texto** y **copiarlo con un clic** para pegarlo en cualquier lugar.
- Con el modo **acumular**, cada grabación se agrega al final del texto, así puedes dictar por partes.
- Puedes elegir el **modelo** (Tiny, Base o Small) y el **idioma** (español, inglés, portugués o detección automática).
- **Muestra métricas**:
  - duración del audio,
  - tiempo de proceso,
  - velocidad respecto al tiempo real,
  - tiempo de carga del modelo.
- Incluye un **reproductor** para escuchar lo grabado.

---

## Modelos disponibles

| Modelo | Tamaño aprox. | Uso recomendado |
|---|---|---|
| Tiny | ~40 MB | Celulares o pruebas rápidas; menos preciso. |
| Base | ~80 MB | Equilibrio entre velocidad y precisión. |
| Small | ~250 MB | Mejor precisión; más lento. |

El modelo se descarga la primera vez y queda en la **caché del navegador**. Desde ahí, la página funciona **incluso sin internet**.

**Prueba real** (PC, CPU, modelo Small, modo de respaldo): un audio de **24 s** se procesó en **30 s**, con una transcripción en español sin errores.

---

## Cómo usarlo

### En línea (recomendado)
Sube `index.html` a un hosting con **https**, como Hostinger o GitHub Pages. El navegador solo permite usar el micrófono en páginas seguras.

### En la PC
- **Doble clic** en `index.html` con Chrome: funciona, en modo de respaldo y posiblemente sin caché.
- O sirve la carpeta en local:

```bash
python -m http.server 8000
```

Luego abre `http://localhost:8000`.

### En el celular
Ábrelo desde la versión publicada en **https**. Si entras por la IP de tu PC (`http://192.168...`), el navegador bloquea el micrófono. Al inicio conviene usar el modelo **Tiny**.

---

## Cómo funciona

```
 Micrófono ──▶ MediaRecorder ──▶ Web Audio API ──▶ Whisper (Transformers.js) ──▶ Texto
              (graba trozos)    (mono, 16 kHz,     (ONNX Runtime Web +
                                 Float32Array)      WebAssembly, en CPU)
```

1. **Grabación**: `MediaRecorder` captura el audio. Un `AnalyserNode` calcula el volumen (RMS) para el medidor.
2. **Preparación**: un `AudioContext` a 16 kHz decodifica y remuestrea el audio. Si es estéreo, lo pasa a mono promediando los canales. Es el formato que exige Whisper.
3. **Transcripción**: el audio se envía al motor de IA. Whisper procesa ventanas de 30 s con solapamiento de 5 s, para que los audios largos no corten palabras.
4. **Resultado**: un `TextStreamer` va enviando el texto parcial. Al terminar, se muestra el texto completo y las métricas.

### Motor de IA: Worker o modo de respaldo

La IA consume mucha CPU, así que corre en un **Web Worker**: un hilo aparte que evita que la página se congele.

- Al iniciar, el Worker avisa cuando la librería cargó bien.
- Si falla o no responde en 15 s (puede pasar al abrir el archivo con doble clic), la página carga **el mismo código en el hilo principal** (modo de respaldo). El resultado es idéntico; solo la interfaz puede pausarse un poco durante la transcripción.

El mensaje de estado indica en qué modo quedó el motor.

---

## Configuración técnica

| Elemento | Valor |
|---|---|
| Librería | `@huggingface/transformers` v3 (desde jsDelivr) |
| Modelos | `Xenova/whisper-tiny`, `Xenova/whisper-base`, `Xenova/whisper-small` |
| Dispositivo | `wasm` (CPU), sin depender de la GPU |
| Precisión | `q8` (pesos cuantizados a 8 bits) |
| Audio | Mono, 16 000 Hz, `Float32Array` |
| Ventanas | `chunk_length_s: 30`, `stride_length_s: 5` |

---

## Requisitos y notas

- Navegadores modernos: Chrome, Edge, Firefox. En iPhone, iOS 15 o superior.
- Se necesita conexión solo para la primera descarga del modelo.
- Fijar el idioma mejora la precisión frente a la detección automática.
- Para cambiar de modelo después de cargarlo, recarga la página.
- **Mejora pendiente**: habilitar varios núcleos de CPU con los encabezados COOP/COEP en el servidor, que podría acelerar la transcripción de 2 a 3 veces.

---

## Tecnologías

- [Whisper](https://github.com/openai/whisper) (OpenAI): modelo de reconocimiento de voz
- [Transformers.js](https://huggingface.co/docs/transformers.js) (Hugging Face): IA en JavaScript
- [ONNX Runtime Web](https://onnxruntime.ai) + WebAssembly
- MediaRecorder API, Web Audio API, Web Workers
- HTML, CSS y JavaScript sin frameworks

---

## Contexto

Este proyecto forma parte del **Hub de Innovación de RBT Digital Solutions**, que trabaja en cuatro frentes: **Web AI**, **Web Interactions**, **Web Business** y **Web Analytics**.

Es el piloto de **Web AI** y demuestra que un modelo de IA real puede correr en el navegador, sin costo por uso y protegiendo la privacidad: el audio nunca sale del equipo del usuario.

---

## Autor

**Eduardo Vásquez Soria (RBT)** · [RBT Digital Solutions](https://www.rbtsoftperu.com)

## Licencia

Por definir.
