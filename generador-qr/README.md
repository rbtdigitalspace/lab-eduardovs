# Generador de QR

Herramienta web para convertir una URL o un texto en código QR y descargarlo como imagen.

## ¿Qué hace?
- Genera un código QR a partir de cualquier URL o texto, con tildes y ñ incluidas.
- Permite elegir el nivel de corrección de errores: L, M, Q o H.
- Muestra cuántos cuadros tiene el QR y su versión.
- Descarga el código como imagen PNG en 512, 1024 o 2048 px.

## ¿Cómo se usa?
1. Escribe o pega una URL o un texto.
2. Elige el nivel de corrección (M es el recomendado; Q para impresos).
3. Presiona **Generar QR**.
4. Elige el tamaño y presiona **Descargar**.

## Consejos
- Mientras más corto el texto, menos cuadros y más fácil de escanear.
- Para imprimir (afiches, tarjetas, anuncios), usa el nivel **Q** y el tamaño **2048 px**.
- Un nivel de corrección más alto permite leer el QR aunque esté sucio, doblado o tenga algo encima.

## Tecnologías
HTML, CSS, JavaScript, Canvas y la librería [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator).

## Próximos pasos
Base para un sistema de anuncios con QR dinámico: un mismo QR impreso que muestra el anuncio mientras está vigente, y un mensaje de cierre cuando termina.

## Autor
Eduardo Vásquez Soria · Hub de Innovación RBT Digital Space
