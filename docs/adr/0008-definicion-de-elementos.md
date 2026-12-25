# 0008. Definición de elementos

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

Agregar un elemento debe ser fácil para nosotros y para terceros, y todo elemento debe poder manejarse por IA sin trabajo extra.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. Una carpeta con definición y plantilla** | Panel, validación y acceso de la IA salen solos | Un control muy especial necesita código aparte |
| B. Clases de PHP, como Elementor clásico | Estilo conocido por muchos desarrolladores | La IA no puede usar los de terceros sin un mapa hecho a mano |
| C. Cerrado a terceros al principio | Menos que mantener | Frena a la comunidad |

## Decisión

Opción A, sobre el estándar de WordPress: `block.json` para la definición y `render.php` para el HTML. Una sección propia dentro de `block.json` describe los controles del panel y ayuda a la IA a entender el elemento.

- **Pocos elementos y muchas plantillas.** Una tarjeta de precio es una composición, no un elemento.
- Las opciones de diseño son iguales en todos y no se declaran una por una.
- El comportamiento usa primero HTML nativo y después la Interactivity API de WordPress. `view.js` solo se carga si el elemento está en la página.

## Consecuencias

- Un desarrollador que ya hizo un bloque de WordPress reconoce la estructura.
- La sección propia es un contrato público pequeño, documentado y con versión. Lo demás se marca como interno.
- Si falta el plugin que trae un elemento, se muestra su respaldo HTML y un aviso en el editor. Sus datos se conservan.
- Cada elemento declara su versión y sus migraciones por el mismo mecanismo que los oficiales.

## Fuentes

- [`block.json` y la propiedad `render`](https://developer.wordpress.org/block-editor/reference-guides/block-api/block-metadata/#render)
