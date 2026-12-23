# Etapa 3 (Motor y temas) — plan

> Ejecutar con superpowers:executing-plans (en la sesión), con revisión final independiente.

**Objetivo:** que un cliente nuevo se arme copiando una carpeta, sin tocar el código del motor.
**Spec:** docs/superpowers/specs/2026-12-19-motor-generico-turnos-design.md (Etapa 3 y "Estructura de repos").
**Tests:** `C:\xampp\php\php.exe tests/run.php`.

## Diseño
- `.env` → `TEMA=<carpeta>` (por defecto `base`; solo `[a-z0-9_-]`; si no existe, `base`).
- `temas/<cliente>/config.php` devuelve un array (nombre, etiquetas, contacto, `TURNOS_BLOQUES`, `TURNOS_DIAS_CERRADOS`, reglas).
  Prioridad: config del cliente > `.env` (compatibilidad) > `temas/base/config.php`.
- `temas/<cliente>/vistas/<vista>.php` reemplaza a `temas/base/vistas/<vista>.php`.
- `temas/<cliente>/assets/…` reemplaza a `public/assets/…`; `assets/tema.css` y `assets/tema.js` se suman.
- El repo del motor versiona solo `temas/base`; las carpetas de clientes quedan fuera (`.gitignore`).
- URLs iguales. PHP dentro de `temas/` no se sirve directo (`.htaccess`).

## Review Focus
1. Sin tema propio y con el `.env` actual, el sitio se ve igual que antes.
2. `TEMA` con `..`, rutas o carpeta inexistente.
3. Config del cliente incompleta o con tipos erróneos (no debe romper la web ni aflojar límites).
4. Acceso directo por URL a `temas/*/config.php` o vistas.
5. Rutas de imágenes/estilos correctas desde `public/`, `public/admin/` y `public/user/`.

## Tareas
1. **Base:** `config/tema.php` (`tema_actual()`, `tema_vista(string)`, `tema_asset(string, string $prefijo='../')`, `tema_extras(string $prefijo)`, `config_valor(string)`), `temas/base/config.php`, `site.php` y `turnos_helper.php` leen de ahí. Test `tests/test_temas.php`.
2. **Vistas:** el HTML de inicio, sede, contacto, login, registro, solicitud y footer pasa a `temas/base/vistas/`; la lógica queda en `public/`. Se compara el HTML antes y después.
3. **Marca y palabras:** logo, favicon e imágenes vía `tema_asset`; menú admin único; "Barbero/Sede" escritos a mano pasan a etiquetas.
4. **Cierre:** `temas/README.md` (cómo armar una demo), `.env.example`, README, prueba en navegador, revisión independiente.
