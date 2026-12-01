# Pizarra

Pizarra web para escribir o dibujar a mano alzada con **mouse** (PC), **dedo** (celular) o **lápiz** (tablet), y guardar el resultado como imagen PNG.

Es un solo archivo `index.html`, hecho con HTML, CSS y JavaScript nativos. No usa librerías.

🔗 **Demo:** https://eduardovs.rbtdigitalspace.com/pizarra/

---

## Características

- **Pincel** con trazo suave (curvas entre puntos, no líneas quebradas).
- **8 colores** fijos y selector de color libre.
- **Grosor:** 3 tamaños rápidos y un deslizador (1 a 40 px).
- **Borrador** que borra de verdad, sin pintar de blanco.
- **Deshacer y rehacer** trazo por trazo.
- **Limpiar** la hoja; también se puede deshacer.
- **Fondo de guía:** hoja blanca, cuadriculada o rayada. La guía solo se ve en pantalla y no se exporta.
- **Guardar PNG**, con opción de fondo transparente (útil para firmas).

## Se adapta a cada dispositivo

| Dispositivo | Barra de herramientas | Detalles |
|---|---|---|
| PC | Arriba | Atajos: `Ctrl+Z` deshacer, `Ctrl+Y` rehacer, `B` pincel, `E` borrador |
| Celular | Abajo, al alcance del pulgar | Colores y grosor en un panel que se abre con el círculo; la página no se mueve al dibujar |
| Tablet en horizontal | A la izquierda, en columna | Con lápiz: el grosor cambia con la presión y se ignora la palma apoyada |

## Cómo funciona por dentro

1. **La hoja** es un `<canvas>`. Se dibuja al doble o triple de resolución en pantallas de alta densidad, para que el trazo no salga borroso.
2. **Pointer Events** (`pointerdown`, `pointermove`, `pointerup`) unifican mouse, dedo y lápiz. `pointerType` dice cuál está dibujando.
3. **Trazo suave:** cada tramo es una curva que va del punto medio de un segmento al punto medio del siguiente.
4. **El historial guarda datos, no imágenes:** cada trazo guarda su herramienta, color, grosor y lista de puntos. Para deshacer se quita el último trazo y se redibuja todo. Por eso, al girar la pantalla, el dibujo no se pierde.
5. **El borrador** usa el modo `destination-out` del canvas, que deja la zona transparente.
6. **Guardar** copia la hoja a un canvas invisible, le agrega fondo blanco si corresponde y la descarga como `pizarra-AAAA-MM-DD-HHMM.png`.

El código está comentado en español y dividido en 7 bloques, para leerlo como una guía: estado, preparar la hoja, captar el puntero, dibujar el trazo, historial, exportar e interfaz.

## Cómo usarlo

No necesita instalación, servidor ni base de datos. Basta con abrir `index.html` en el navegador o subir la carpeta a cualquier hosting.

## Próximas versiones

- **v2:** formas (líneas y círculos), balde de relleno, zoom con dos dedos.
- **v3:** módulo de firmas con recuadro pequeño y recorte automático. Es una firma manuscrita digitalizada, no una firma digital con certificado.
- **v4:** guardar apuntes en el servidor e integrarlo con historial de apuntes.

---

**Autor:** Eduardo Vásquez Soria · [RBT Digital Space](https://github.com/rbtdigitalspace) · Hub de Innovación de RBT Digital Solutions E.I.R.L.
