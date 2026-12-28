# Generador de hash

Página para crear claves de API y hashes de contraseñas. Es un solo `index.html`: no necesita PHP, base de datos ni instalación.

**Verla en línea:** https://eduardovs.rbtdigitalspace.com/generador-hash/

## Para qué sirve

Un hash es la huella de una clave: permite reconocerla sin guardarla.

| Opción | Para qué | Tipo de hash | Dónde se guarda el hash |
|---|---|---|---|
| Clave de API | Que un sistema entre a otro | SHA-256 | `config.php` de la API |
| Contraseña | Que una persona entre a un login | bcrypt, costo 12 | Tabla de usuarios |

## Clave de API

1. Escribe un nombre para la llave. Es solo una etiqueta.
2. Elige si quieres crearla al azar o escribir la tuya.
3. Presiona **Crear llave** (o **Calcular hash**, si escribes la tuya).
4. Copia la **llave** y ponla en el sistema que llama, en la cabecera `X-API-Key`.
5. Copia el **renglón** y pégalo en el `config.php` de la API, dentro de `API_KEYS`:

```php
define('API_KEYS', [
    'Probador' => 'aquí va el hash',
]);
```

Si ya hay un renglón con ese nombre, reemplázalo. Si el nombre se repite, solo funciona el último.

## Contraseña

1. Escribe la contraseña y presiona **Crear hash**.
2. Copia el hash y guárdalo en la tabla de usuarios, en una columna `VARCHAR(255)`.

Da el mismo tipo de hash que este código de PHP:

```php
password_hash($contrasena, PASSWORD_BCRYPT, ['cost' => 12]);
```

En el login se revisa con `password_verify`:

```php
password_verify($contrasena, $hashGuardado);
```

**¿Por qué sale distinto cada vez?** Porque cada hash lleva adentro un valor al azar, llamado sal. `password_verify` lee esa sal del mismo hash y repite el cálculo, por eso todos funcionan con la misma contraseña.

## Comprobar si son pareja

Las dos opciones permiten pegar una clave y un hash para saber si coinciden. Sirve cuando una API responde 401 o un login no deja entrar.

## Seguridad

- Todo se calcula en el navegador. Las claves no se envían a ningún servidor ni se guardan.
- Debe abrirse con `https`.
- Del hash no se puede volver a la clave. Si la pierdes, crea otra.
- Las palabras cortas sirven solo para practicar.
- Nunca subas a GitHub una llave, una contraseña ni el `config.php` real.

## Créditos

Desarrollado por Eduardo Vásquez Soria, RBT Digital Solutions.

Usa [bcryptjs 2.4.3](https://github.com/dcodeIO/bcrypt.js) para el hash de contraseñas. Su licencia está incluida en el `index.html`.
