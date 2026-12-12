# Análisis de atípicos con Python en el navegador

Piloto de **Web Analytics** del Hub de Innovación de **RBT Digital Solutions**.

Es una página web de un solo archivo (`index.html`) que ejecuta **Python real dentro del navegador** con [Pyodide](https://pyodide.org) (CPython compilado a WebAssembly), junto con `numpy` y `matplotlib`. No necesita servidor ni instalación: los cálculos y los gráficos se hacen en el equipo del usuario.

<!-- Agrega aquí una captura de pantalla: ![Vista de la aplicación](captura.png) -->

---

## Qué hace

1. **Lee los datos**: valores separados por comas, punto y coma, espacios o saltos de línea. Puedes pegar una columna de Excel directamente.
2. **Detecta valores atípicos** con un diagrama de cajas (regla de Tukey, 1.5 · RIC):
   - Muestra Q1, mediana, Q3, rango intercuartílico (RIC) y límites inferior y superior.
   - Numera los datos de menor a mayor y marca en rojo los atípicos, con su número de orden en el gráfico.
3. **Trata los datos** según los números de orden que indiques (por ejemplo `1, 30` o `28-30`). Puedes:
   - excluirlos,
   - reemplazarlos por la **media** del resto,
   - reemplazarlos por la **mediana** del resto.
4. **Grafica la distribución resultante**, eligiendo el gráfico según los datos:
   - **Gráfico de barras** si hay 10 valores distintos o menos.
   - **Histograma** si hay más, con clases según la regla de Sturges y líneas de media y mediana.
5. **Compara los estadísticos antes y después del tratamiento**: n, media, mediana, moda, desviación estándar, mínimo y máximo.
6. **Exporta el código Python** en dos bloques con botón de copiar:
   - **Bloque 1**: funciones y lógica del procesamiento.
   - **Bloque 2**: script de ejemplo generado con tus datos y el tratamiento que aplicaste.

   Así puedes replicar el análisis en **Google Colab, Jupyter o Spyder (Anaconda)** sin cambiar una línea.

---

## Cómo usarlo

### Opción 1: GitHub Pages
Activa GitHub Pages en el repositorio (Settings → Pages) y abre la URL que te asigna.

### Opción 2: Local
Sirve la carpeta con un servidor local. No conviene abrir el archivo con doble clic, porque algunas funciones del navegador, como copiar al portapapeles, requieren `http://localhost` o `https://`.

```bash
python -m http.server 8000
```

Luego abre `http://localhost:8000` en el navegador.

### Opción 3: Colab o Spyder
1. En la página, abre **"Ver el código Python"**.
2. Pulsa **"Copiar script completo"**.
3. Pégalo en una celda de Colab o en un archivo `.py` de Spyder y ejecútalo.

Requisitos fuera del navegador: Python 3.9+, `numpy` y `matplotlib`.

```bash
pip install numpy matplotlib
```

> La primera carga en el navegador descarga unos 30–40 MB (intérprete de Python, numpy y matplotlib). Las siguientes visitas cargan desde la caché del navegador.

---

## Cómo funciona

```
┌──────────────── Navegador ────────────────┐
│                                            │
│  HTML + JavaScript  ──texto──▶  Python     │
│  (interfaz)                     (Pyodide / │
│                     ◀──JSON──   WebAssembly│
│  pinta tablas e                 numpy +    │
│  imágenes PNG                   matplotlib)│
└────────────────────────────────────────────┘
```

- El código Python vive dentro de un `<script type="text/python">` en el propio HTML.
- Al cargar la página, JavaScript ejecuta `loadPyodide()`, luego `loadPackage(["numpy", "matplotlib"])` y finalmente `runPython()`, que define las funciones.
- `py.globals.get("analizar")` trae la función de Python a JavaScript, que la llama como si fuera propia.
- Python devuelve un **texto JSON** con los resultados y los gráficos en PNG codificados en base64, listos para usarse en `<img src="...">`.

### Funciones principales (Python)

| Función | Qué hace |
|---|---|
| `parse_datos(txt)` | Convierte el texto ingresado en una lista de números y reporta los valores no válidos. |
| `cuartiles(x)` | Calcula Q1, mediana, Q3, RIC y los límites de 1.5 · RIC. |
| `estadisticos(x)` | Calcula media, mediana, moda(s), desviación estándar muestral, mínimo y máximo. |
| `analizar(txt)` | Paso 1: ordena los datos, detecta atípicos y genera el diagrama de cajas. |
| `parse_orden(s, n)` | Interpreta números de orden y rangos (`"1, 5-7"`). |
| `imputar(txt, orden, metodo)` | Paso 2: excluye o reemplaza datos y genera el gráfico y la comparación. |

---

## Criterios estadísticos

| Elemento | Criterio |
|---|---|
| Cuartiles | Percentil con interpolación lineal (`numpy.percentile`), equivalente a `CUARTIL.INC` de Excel. |
| Atípicos | Valores menores que Q1 − 1.5·RIC o mayores que Q3 + 1.5·RIC (Tukey). |
| Reemplazo | La media o mediana de reemplazo se calcula **solo con los datos no seleccionados**, para que los atípicos no la contaminen. |
| Desviación estándar | Muestral (`ddof=1`, divide entre n − 1), equivalente a `DESVEST.M` de Excel. |
| Moda | Sobre valores exactos; si todos aparecen una vez, se informa "sin moda". Puede haber varias modas. |
| Histograma | Número de clases por la regla de Sturges: k = ⌈log₂(n) + 1⌉. |
| Barras vs. histograma | Barras si hay 10 valores distintos o menos; histograma si hay más. |

Después del tratamiento se vuelven a calcular los cuartiles, y la página avisa si aparecen atípicos nuevos.

---

## Notas

- Los decimales deben escribirse con **punto** (`12.5`), porque la coma es el separador de datos.
- Se necesitan al menos 4 valores para el análisis.
- Funciona en navegadores modernos (Chrome, Edge, Firefox, Safari). No requiere GPU.

---

## Tecnologías

- [Pyodide](https://pyodide.org): Python en WebAssembly
- [NumPy](https://numpy.org): cálculo numérico
- [Matplotlib](https://matplotlib.org): gráficos
- HTML, CSS y JavaScript sin frameworks

---

## Contexto

Este proyecto forma parte del **Hub de Innovación de RBT Digital Solutions**, que trabaja en cuatro frentes: **Web AI**, **Web Interactions**, **Web Business** y **Web Analytics**. Es el primer piloto de Web Analytics y busca demostrar que la misma lógica estadística puede correr en el navegador, en Colab o en un entorno local, sin depender de un servidor.

---

## Autor

**Eduardo Vásquez Soria (RBT)** · [RBT Digital Solutions](https://www.rbtsoftperu.com)

## Licencia

Por definir.
