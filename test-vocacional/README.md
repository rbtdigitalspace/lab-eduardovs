# Test vocacional con IA — Piloto del Hub de Innovación

Un test vocacional **conversacional**: la IA hace preguntas abiertas y, en cada respuesta, detecta evidencias del modelo **RIASEC de Holland** (una respuesta puede aportar a varias dimensiones). Al final genera un informe con el perfil y rutas de estudio.

Objetivo del piloto: aprender a construir un sistema con **API REST** en PHP que consume la **API de Claude**.

---

## 1. Estructura (de lo macro a lo micro)

```
public_html/eduardovs/test-vocacional/      ← este repositorio (va a GitHub)
├── index.html                 Las 3 pantallas: inicio, conversación, informe
├── assets/
│   ├── app.js                 Lógica del navegador (llama a la API REST)
│   └── estilos.css
├── api/                       ← la API REST del proyecto
│   ├── _bootstrap.php         Común a todos: sesión, config, utilidades
│   ├── claude.php             Cliente de la API de Claude (reutilizable)
│   ├── iniciar.php            POST  empieza un test
│   ├── responder.php          POST  procesa una respuesta
│   ├── estado.php             GET   estado actual (radar, recuperar sesión)
│   └── informe.php            POST  genera el informe final
├── data/riasec.json           Definición de las 6 dimensiones y carreras de ejemplo
├── config_plantilla.php       Plantilla de configuración SIN clave
└── README.md

private_html/eduardovs/test-vocacional/     ← NO va a GitHub
└── config.php                 Clave de la API, modelos y límites
```

Tres bloques:
1. **Navegador** (`index.html` + `assets/`): muestra el chat, el radar y el informe.
2. **API REST** (`api/`): recibe peticiones, guarda el estado en la sesión y llama a Claude.
3. **Datos** (`data/` + sesión de PHP): no hay base de datos; el test vive en la sesión y se borra al cerrar.

## 2. La regla del espejo (dónde van los secretos)

Lo público va en `public_html`; lo secreto, en la **misma ruta** dentro de `private_html`:

```
public_html/eduardovs/test-vocacional/   →   private_html/eduardovs/test-vocacional/config.php
```

`api/_bootstrap.php` toma su propia ruta, reemplaza `public_html` por `private_html` y carga `config.php`. Nadie escribe rutas a mano, y la misma regla sirve para las credenciales de base de datos en proyectos futuros.

En tu computadora (sin `private_html`) puedes crear `config.local.php` en la raíz del proyecto; está en `.gitignore`.

## 3. Endpoints

| Endpoint | Método | Cuerpo | Respuesta |
|---|---|---|---|
| `api/iniciar.php` | POST | `{"nombre": "Ana"}` (opcional) | `{pregunta, estado}` |
| `api/responder.php` | POST | `{"respuesta": "texto"}` | `{pregunta, evidencias_nuevas, estado}` |
| `api/estado.php` | GET | — | `{estado, conversacion, informe}` |
| `api/informe.php` | POST | — | `{informe, estado}` |

`estado` = `{turnos, avance, puntajes: {R: {puntaje, evidencias}, ...}, codigo, terminado}`

Códigos HTTP usados: `200` ok, `400` falta un dato, `405` método equivocado, `409` el test no está en el paso correcto, `429` límite de uso, `502` falló la IA.

### Pruébalos sin la interfaz (consola del navegador, en la página del test)

```js
await fetch('api/iniciar.php', {method: 'POST', body: JSON.stringify({nombre: 'Ana'})}).then(r => r.json())
await fetch('api/responder.php', {method: 'POST', body: JSON.stringify({respuesta: 'Me gusta armar cosas y ayudar a mis primos con matemáticas'})}).then(r => r.json())
await fetch('api/estado.php').then(r => r.json())
```

## 4. Cómo usa la IA

**En cada respuesta** (`responder.php`) se hace **una sola llamada** a Claude (Haiku) obligándolo a usar la herramienta `procesar_respuesta`, que devuelve en JSON:
- `evidencias`: lista de `{dimension, intensidad (-1, 1, 2, 3), frase}` encontradas en la respuesta.
- `siguiente_pregunta`: la próxima pregunta.

PHP valida cada evidencia, suma los puntajes y decide cuándo termina el test: las 6 dimensiones con al menos 2 evidencias y 8 turnos como mínimo, o 15 turnos como máximo. **La IA detecta; PHP calcula.** Así el resultado es auditable.

Al system prompt se le inyecta en cada turno cuánta evidencia tiene cada dimensión, para que pregunte por lo que falta.

**El informe** (`informe.php`) usa Claude Sonnet con la herramienta `entregar_informe`. El código RIASEC (por ejemplo `SIA`) lo calcula PHP; la IA solo redacta e interpreta con las frases del joven.

## 5. Instalación en Hostinger

1. Sube el contenido de este repositorio a `public_html/eduardovs/test-vocacional/`.
2. Copia `config_plantilla.php` a `private_html/eduardovs/test-vocacional/config.php` y pega tu clave de API.
3. Abre `https://tu-dominio/test-vocacional/` (o la ruta que corresponda) y haz un test completo.
4. Si algo falla, revisa el `error_log` de la carpeta `api/`.

## 6. Costos aproximados

- Conversación con Haiku: alrededor de $0.001 por respuesta.
- Informe con Sonnet: alrededor de $0.03.
- **Test completo: unos $0.04.** Con `modelo_informe = claude-haiku-5-5` baja a menos de $0.01.

Los límites por sesión y por día están en `config.php`.

## 7. Ideas para seguir aprendiendo

- Guardar resultados en MySQL (con consentimiento) usando la misma regla del espejo para las credenciales.
- Agregar inteligencias múltiples o valores laborales como otra capa de evidencias.
- Modo voz con el reconocimiento de voz del navegador.
- Un panel para un orientador que vea resultados agregados y anónimos.

> Aviso: este test se basa en el modelo RIASEC y en una conversación con IA. Es una orientación, no un diagnóstico ni una prueba psicológica validada.
