# Piloto PSI · Deriva de datos en el tiempo

**Frente:** Web Analytics · **Autor:** Eduardo Vásquez (RBT Digital Solutions) · **Versión:** 2.3 (dic 2026)

## ¿Qué resuelve?
Un modelo predictivo (por ejemplo, un score de riesgo) se desarrolla con datos de un rango de fechas: la **base**. Con el tiempo los clientes cambian, llegan campos vacíos o columnas que ya no se alimentan, y el modelo pierde precisión.

Este piloto mide ese cambio con el **PSI (Population Stability Index)**, comparando la base contra ventanas de 1, 2, 3, 6 o 12 meses hacia adelante.

## Características
- Carga de un CSV propio (una tabla con columna de fecha) o data de ejemplo: cartera de créditos 2022–2026 con deriva simulada.
- Detección automática de la columna de fecha y del tipo de cada variable (continua, discreta, ordinal, nominal o excluir), editable.
- Definición del rango de modelamiento; la data anterior a la base queda fuera del análisis.
- Dos modos de comparación: contra la **base fija** (deriva acumulada) o contra la **ventana anterior** (saltos bruscos).
- Mapa de calor del PSI por variable y ventana, con semáforo.
- Detalle por variable: evolución del PSI, distribución apilada por ventana, histograma superpuesto y aporte de cada tramo.
- Genera el código Python equivalente para Google Colab o Spyder (en Colab pide subir el CSV).

## Fórmula
PSI = Σ (%ventana − %base) × ln(%ventana / %base)

| PSI | Interpretación |
|---|---|
| < 0,10 | Estable |
| 0,10 – 0,25 | Vigilar |
| > 0,25 | La población cambió: recalibrar o reentrenar |

Los tramos de las variables continuas se definen por percentiles de la base (deciles por defecto) y quedan fijos. Los tramos en 0% se reemplazan por 0,0001 para evitar ln(0).

## Tecnologías
- HTML, CSS y JavaScript
- Python en el navegador con **Pyodide** (pandas, NumPy)
- **Chart.js** para los gráficos y **highlight.js** para el código

## Uso
Abrir `index.html` en el navegador (requiere internet para cargar las librerías). Todo se procesa en el navegador del usuario: los datos no se envían a ningún servidor.

## Limitaciones
- El PSI es univariado: no detecta cambios en la relación entre variables.
- La data de ejemplo usa distribuciones independientes (normal, lognormal, Poisson, gamma) con deriva programada.
