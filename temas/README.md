# Temas: un cliente, una carpeta

El motor (todo lo que está fuera de `temas/`) es igual para todos. Lo propio de cada negocio va en `temas/<cliente>/`, y solo hace falta lo que cambia:

| Archivo | Para qué |
|---|---|
| `config.php` | Nombre, palabras, contacto, horarios y reglas. Lo que no esté, se toma de `temas/base/config.php`. |
| `assets/img/logo.svg` | Logo. Igual para `favicon.png`, `apple-touch-icon.png` y `hero-principal.webp` (foto de portada). |
| `assets/tema.css` | Colores y estilos propios (se carga después de los del motor). |
| `assets/tema.js` | Comportamiento propio (opcional). |
| `vistas/inicio.php` | Reemplaza una página entera. También: `sede`, `contacto`, `login`, `registro`, `solicitud`, `terminos`, `footer`. |

## Armar una demo

1. Crear `temas/demo/config.php`:

```php
<?php
return [
    'NOMBRE_NEGOCIO' => 'Nombre del negocio',
    'ETIQUETA_PROFESIONAL' => 'Tatuador',
    'ETIQUETA_PROFESIONALES' => 'Tatuadores',
    'WHATSAPP_URL' => 'https://wa.me/549...',
    'TURNOS_BLOQUES' => [['10:00', '20:00']],
    'TURNOS_DIAS_CERRADOS' => [1, 7], // 1 = lunes ... 7 = domingo
];
```

2. Copiar el logo a `temas/demo/assets/img/logo.svg`.
3. Poner colores en `temas/demo/assets/tema.css`, por ejemplo:

```css
:root { --gold: #b3202a; --gold-light: #d9434d; --cream: #f4ead7; }
body.tn { --tn-gold: #b3202a; --tn-gold-d: #8d1820; --tn-cream: #f4ead7; }
```

4. En `.env`: `TEMA=demo`. Para volver a la marca neutra, dejarlo vacío. Con un tema activo, los datos de contacto y reglas que hubiera en `.env` se ignoran.

## Repositorios

Este repo (el motor) solo guarda `temas/base`. La carpeta de cada cliente queda fuera (`.gitignore`) y se versiona en un repo privado del cliente, junto con sus `uploads/`. Para actualizar a un cliente se copia el motor encima, sin tocar esas dos carpetas.

Si un cliente reemplaza una vista y el motor cambia esa página, su copia no se actualiza sola: conviene reemplazar solo lo necesario.
