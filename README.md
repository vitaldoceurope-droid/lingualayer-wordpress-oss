# LinguaLayer para WordPress — guía rápida

Este es el **plugin de WordPress** de LinguaLayer. Es un producto **aparte** del
paquete de Laravel, pero usa **el mismo Gateway y el mismo `lingua.js`**, así que
una web WordPress se traduce igual que una Laravel.

## Cómo funciona (en 3 líneas)

1. El plugin mete en cada página el selector de idiomas + el `lingua.js` **incluido en el propio plugin**.
2. El navegador pide la traducción a **dos endpoints del propio WordPress**
   (`/wp-json/lingualayer/v1/translate-dom` y `.../translate-input`).
3. Esos endpoints llaman al **Gateway** con tu **clave de licencia** (que **nunca**
   llega al navegador). Si algo falla → se ve el texto original (nunca rompe la web).

## Instalar en tu WordPress de prueba

**Opción A — subir el .zip (lo más fácil):**
1. En tu WordPress: **Plugins → Añadir nuevo → Subir plugin**.
2. Sube `lingualayer.zip`.
3. **Activar**.

**Opción B — copiar la carpeta:**
- Copia la carpeta `lingualayer/` dentro de `wp-content/plugins/` y actívalo.

## Configurar (1 minuto)

1. Ve a **Ajustes → LinguaLayer**.
2. Rellena:
   - **Gateway URL** → viene rellenado con `https://viataling.com` (el servicio gestionado); normalmente no lo tocas.
   - **License key** → tu clave `LL-XXXX-XXXX-XXXX-XXXX`.
   - **Source language** → el idioma en el que está escrita tu web (ej. `es` o `en`).
   - **Target languages** → idiomas a ofrecer (ej. `en,fr,de`). Vacío = los de tu licencia.
3. **Guardar**. Verás un aviso verde si la licencia es válida.

## Probar que funciona

1. Abre cualquier página de tu web (en una ventana **sin estar logueado** está bien).
2. Arriba a la derecha debe aparecer el **selector de idiomas**.
3. Cambia de idioma → el texto de la página debe traducirse.

## Si algo no va (qué mirar)

- **No aparece el selector** → revisa que Gateway URL + license key estén puestos y
  guardados. El plugin no inyecta nada hasta que ambos están rellenos.
- **El selector aparece pero no traduce** → abre la consola del navegador (F12 →
  Network) y mira si las llamadas a `/wp-json/lingualayer/v1/translate-dom`
  responden 200. Si dan error, dime el mensaje.
- **Tu tema usa caché** → vacía la caché del plugin de caché tras configurar.

> ⚠️ Necesitas una **licencia del Gateway** válida (la misma que en Laravel). Si usas
> una de prueba, ponla en *License key*.

## Estado

Versión **1.1.0** — servicio gestionado (modo Gateway). El cliente `lingua.js` va
**incluido en el plugin** y el `readme.txt` divulga el servicio externo — listo para
enviar a WordPress.org.
