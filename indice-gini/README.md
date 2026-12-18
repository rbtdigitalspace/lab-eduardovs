# Índice de Gini: desigualdad y poder de discriminación

Herramienta web interactiva para **entender y calcular el índice de Gini** en sus dos usos más comunes:

1. **Desigualdad de ingresos** (curva de Lorenz), el uso clásico en economía.
2. **Poder de discriminación de un modelo predictivo** (curva ROC), el uso estándar en analítica: mora, fuga de clientes, deserción de alumnos, etc.

Es un solo archivo `index.html` hecho con HTML y JavaScript puro. No necesita librerías, servidor ni internet.

---

## Qué incluye

### 1. Laboratorio de desigualdad (curva de Lorenz)
- Un deslizador para mover la desigualdad y ver cómo cambian la curva y el Gini.
- Un selector de orden del eje X: *del más pobre al más rico* (curva abajo) o *del más rico al más pobre* (curva arriba).
- Una interpretación en texto que sigue el orden elegido.

### 2. Laboratorio de modelos predictivos (curva ROC)
- Un deslizador para mover la calidad del modelo y ver cómo cambian la curva, el AUC y el Gini.
- Un selector de orden: *del más propenso al menos propenso* (curva arriba) o al revés (curva abajo).
- Un ejemplo con números concretos que relaciona cada punto (X, Y) de la curva con personas reales de la lista.
- Una tabla de lectura habitual del Gini (débil, aceptable, bueno, muy alto).
- Una nota que explica por qué una curva va arriba y la otra abajo, y por qué el Gini no cambia.

### 3. Calculadora con tus datos
- Datos de ejemplo precargados (2,000 filas) o subir tu propio CSV.
- Eliges el **campo target** (obligatorio) y el **campo score** (opcional).
  - **Sin score:** calcula el Gini de desigualdad de la columna (por ejemplo, ingresos).
  - **Con score:** calcula el Gini y el AUC del modelo.
- Selector de **sentido del score**: por defecto, *a mayor score, más propenso al evento*.
- Aviso si el Gini sale negativo, que casi siempre significa que el sentido del score está al revés.
- **Tabla paso a paso:** muestra fila por fila cómo se obtiene cada par (X, Y) que forma la curva. Al tocar una fila, su punto se marca en la gráfica.
- **Resumen por cortes del 10 %:** muestra los puntos de la curva y el área de cada tramo (trapecios), y compara el AUC aproximado con el exacto.

---

## Cómo usarlo

1. Descarga `index.html`.
2. Ábrelo con doble clic en cualquier navegador moderno (Chrome, Edge, Firefox).
3. Explora los laboratorios o carga tus datos en la calculadora.

También puedes subirlo tal cual a cualquier hosting estático (GitHub Pages, Hostinger, etc.).

---

## Formato del CSV

- Primera fila con los nombres de las columnas.
- Separador: coma `,`, punto y coma `;` o tabulación. Se detecta solo.
- Con separador `;` se aceptan decimales con coma (`0,75`).
- **Target:** solo `0` y `1`, con `1 = tuvo el evento` (mora, fuga, deserción…).
- **Score:** numérico. Por defecto se asume que *a mayor score, más propenso al evento*.

Ejemplo:

```csv
id,ingreso_mensual,evento,score
1,1480,0,372
2,2310,1,488
3,950,0,401
```

El botón **"Descargar CSV de ejemplo"** genera un archivo con este formato.

---

## Cómo se calcula

### Curva ROC (modelo predictivo)
1. Se ordenan las filas **del más propenso al menos propenso** según el score.
2. Se recorren una por una con dos contadores:
   - si la fila tiene el evento, suma 1 en *acumulado con evento*;
   - si no lo tiene, suma 1 en *acumulado sin evento*.
3. Cada fila da un punto:
   - **X** = acumulado sin evento ÷ total sin evento
   - **Y** = acumulado con evento ÷ total con evento
4. El área bajo la curva es el **AUC**, y:

```
Gini = 2 × AUC − 1
```

El AUC exacto se calcula por rangos (Mann-Whitney), promediando los empates.

### Curva de Lorenz (desigualdad)
1. Se ordenan los valores de menor a mayor.
2. **X** = filas recorridas ÷ total de filas; **Y** = valor acumulado ÷ suma total.

```
Gini = 1 − 2 × (área bajo la curva de Lorenz)
```

### Lectura del Gini
En los dos casos, el Gini mide **cuánto se aleja la curva de la diagonal**. La diagonal representa "todos iguales" o "modelo al azar". Si inviertes el orden del eje X, la curva se voltea, pero el Gini no cambia.

| Gini del modelo | Lectura habitual* |
|---|---|
| menos de 0.30 | Débil |
| 0.30 – 0.50 | Aceptable |
| 0.50 – 0.70 | Bueno |
| más de 0.70 | Muy alto: revisar sobreajuste |

\*Referencia común, no una norma: depende del problema y de la población.

---

## Tecnología

- HTML5 + CSS + JavaScript sin dependencias.
- Gráficos dibujados en `<canvas>`.
- Modo claro y oscuro automático.
- Adaptado a celular.

---

## Autor

**Eduardo Vásquez Soria (RBT)**, RBT Digital Solutions · Lima, Perú.
