# Speed Test · versión ligera

Prueba de velocidad que mide **ping, descarga y carga** entre tu equipo y este hosting, y muestra **cómo se llega al resultado**: cada medición, cuáles se descartan y por qué, y la estadística detrás del número final.

Es un solo archivo `index.php`. Usa PHP, `fetch`, `XMLHttpRequest` y `canvas`, sin librerías.

> Es una prueba ligera de unas 30 mediciones por fase, pensada para mostrar el proceso más que un valor exacto. Mide la velocidad hasta este hosting, no "tu internet" en general. Speedtest y Fast.com pueden hacer pruebas más largas porque reparten la carga entre miles de servidores en todo el mundo.

---

## Qué mide

| Fase | Conexiones | Duración | Mediciones | Se descarta (arranque) |
|---|---|---|---|---|
| Ping | 1 | ~2 s | 10 | la primera |
| Descarga | 1 | 4 s | ~20 | 1 s |
| Descarga | 4 | 8 s | ~40 | 2 s |
| Carga | 4 | 6 s | ~30 | 1,5 s |

Se toma una medición cada 200 ms, unas 100 en total. Cada una se clasifica como:

- **Válida:** entra en el cálculo.
- **Arranque:** primeros segundos, mientras la conexión acelera.
- **Atípica:** fuera del rango intercuartílico (IQR) y a más de 10 % de la mediana.
- **Compresión:** viajaron menos bytes de los que llegaron.
- **Caché:** no viajó nada por la red; vino de la memoria del navegador.

El resultado oficial es la **mediana** de las válidas, con promedio, mínimo, máximo, desviación estándar, coeficiente de variación y el rango P10–P90.

## Cómo funciona

El mismo `index.php` muestra la página y atiende las mediciones según la acción:

| Acción | Qué hace |
|---|---|
| *(ninguna)* | Muestra la página |
| `?accion=iniciar` | Entrega un **boleto** para una prueba, o la rechaza |
| `?accion=ping` | Responde vacío, lo más rápido posible |
| `?accion=descarga` | Envía datos aleatorios, que no se pueden comprimir |
| `?accion=carga` | Recibe datos y los descarta |
| `?accion=finalizar` | Cierra el boleto y anota la prueba en el registro |

**Detección de compresión y caché:** el navegador, mediante la API *Resource Timing*, informa por cada petición `transferSize` (los bytes que viajaron por la red) y `decodedBodySize` (los que llegaron). Si viajaron 0 bytes, vino de la caché. Si viajaron muchos menos, vino comprimido.

## Modo laboratorio

Dos interruptores que **arruinan la prueba a propósito** para ver que los filtros funcionan:

- **Permitir compresión:** el servidor envía "AAAA…" comprimido; viaja muy poco y llega mucho.
- **Permitir caché:** se pide siempre la misma dirección, y el navegador la reutiliza.

Las velocidades salen infladas (miles de Mbps) y la app las detecta y descarta.

## Protección del hosting

No pide contraseña. Los límites los pone el **servidor**, no el navegador:

- Cada prueba necesita un **boleto**; sin él, el servidor no envía ni recibe datos.
- **Tope de MB por fase:** 30, 80 y 40 MB, como máximo 150 MB por prueba. Si la conexión es muy rápida, la fase termina antes.
- 1 prueba cada **60 s** y máximo **10 por hora** por visitante.
- Máximo **3 pruebas a la vez** en todo el sitio.
- Oculto a buscadores (`noindex`).

Todos los valores se ajustan en la sección **CONFIGURACIÓN** al inicio del archivo.

## Datos privados

El script busca `private_html` subiendo carpetas y crea `private_html/<integrante>/speed-test/`, que no es accesible desde la web ni se sobrescribe al desplegar desde GitHub. Ahí guarda:

- `config.json`: el **interruptor de apagado** (`"habilitado": false` desactiva la prueba) y la sal que anonimiza al visitante.
- `uso.csv`: el registro de cada prueba (fecha, visitante anónimo, modo, MB consumidos y resultados). **Nunca se guarda la IP.**
- `boletos/` y `limites/`: archivos temporales que se borran solos.

Si no encuentra `private_html`, usa una carpeta `_datos` bloqueada con `.htaccess` y lo avisa en el pie de página.

## Requisitos

PHP 8.1 o superior en cualquier hosting compartido. No necesita base de datos ni instalación.

---

**Autor:** Eduardo Vásquez Soria · [RBT Digital Space](https://github.com/rbtdigitalspace) · Hub de Innovación de RBT Digital Solutions E.I.R.L.
