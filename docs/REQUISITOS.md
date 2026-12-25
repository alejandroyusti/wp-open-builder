# Requisitos

Qué debe hacer WP Open Builder y para quién. Cómo se construye está en [ARQUITECTURA.md](ARQUITECTURA.md) y en qué orden, en [PLAN.md](PLAN.md).

## 1. Qué es

Un constructor visual para WordPress, gratis y de código abierto, que se maneja igual de bien con el ratón o hablando con una IA (Claude, ChatGPT u otra compatible con MCP).

## 2. Las piezas

Un solo plugin con tres partes que se activan por separado.

| Parte | Estado inicial | Qué hace |
|---|---|---|
| Constructor | Encendida | Editor visual, elementos, diseño global y plantillas |
| Control por IA | Apagada hasta conectar | Da acceso a Claude y ChatGPT al constructor y al resto de WordPress |
| Código avanzado | Apagada | JavaScript, PHP y archivos, siempre con aprobación humana |

El conector oficial de WordPress para IA ([MCP Adapter](https://wordpress.org/plugins/mcp-adapter/)) es un plugin aparte. El botón "Conectar IA" lo instala con permiso del administrador. El constructor funciona sin él.

No hace falta un tema propio: el plugin funciona con cualquiera y trae una plantilla "lienzo en blanco".

## 3. Para quién

- **Principal:** persona sin conocimientos técnicos que quiere una web propia.
- **Primeros usuarios:** freelancers y agencias que hoy usan Divi o Elementor.
- **Terceros:** desarrolladores que agregan elementos propios.

Casos de uso clave:

1. Armar una página arrastrando elementos y publicarla sin tocar código.
2. Pedirle a la IA una página completa, revisarla en borrador y corregirla a mano.
3. Cambiar el color de marca una vez y que cambie en todo el sitio.
4. Pedirle a la IA tareas del sitio: menús, entradas, plugins, ajustes.
5. Entregar un sitio a un cliente que solo pueda editar textos e imágenes.

## 4. Qué debe hacer

Las tres etapas son el orden interno de construcción. La primera versión pública, la 1.0, las incluye todas.

### Etapa 1: páginas

| Id | Requisito |
|---|---|
| P1 | **Editor:** arrastrar y soltar, texto editable en el lugar, capas, deshacer, historial, copiar y pegar estilos, vista por dispositivo, atajos y buscador de comandos |
| P2 | **Elementos:** contenedor (flex y grid), título, texto, botón, imagen, icono, video, galería, lista, divisor, acordeón, pestañas, carrusel, mapa, formulario básico, HTML y shortcode |
| P3 | **Opciones de diseño, iguales en todos los elementos:** tipografía, color, fondo, borde, sombra, espaciado, tamaño, posición, transformación, filtros, animación de entrada, atributos y CSS propios |
| P4 | **Dispositivos y estados:** cualquier estilo puede cambiar por dispositivo y al pasar el ratón, enfocar o activar. Ocultar por dispositivo |
| P5 | **Diseño global:** colores, fuentes, variables, estilos compartidos y componentes |
| P6 | **"¿Solo este o todos los iguales?":** al cambiar un estilo compartido, el panel pregunta el alcance |
| P7 | **Biblioteca:** plantillas propias, importar y exportar. Precios, testimonios o equipo son plantillas, no elementos nuevos |

### Etapa 2: sitio completo

| Id | Requisito |
|---|---|
| S1 | Cabecera, pie y plantillas de entrada, archivo, búsqueda y 404, con condiciones |
| S2 | Menús y megamenú |
| S3 | Datos dinámicos de WordPress y ACF |
| S4 | Listados con filtros y paginación |
| S5 | Popups y paneles laterales |
| S6 | Formularios avanzados: pasos, archivos, webhooks y registro de envíos |
| S7 | Condiciones de visualización e interacciones |
| S8 | Permisos por rol, incluido "solo contenido" |

### Etapa 3: paridad

| Id | Requisito |
|---|---|
| T1 | WooCommerce: producto, tienda, carrito, pago y cuenta |
| T2 | Efectos de scroll, elementos fijos y parallax |
| T3 | Proveedores de email marketing, empezando por los más usados |
| T4 | Pruebas A/B |
| T5 | Importar desde Elementor (clásico y nuevo) y Divi (4 y 5), con informe de lo que no se pudo convertir |
| T6 | Sitios completos como paquete, con vuelta atrás |

Los módulos de terceros de Divi y Elementor no se pueden convertir. El importador los avisa uno por uno y conserva el resto.

## 5. Inteligencia artificial

| Id | Requisito |
|---|---|
| A1 | **Conexión simple:** Claude y ChatGPT con un enlace y un botón de autorizar. También Claude Code, Codex y Cursor |
| A2 | **IA del usuario:** usa su propia cuenta. Sin servidor ni créditos nuestros |
| A3 | **Todo lo que se hace en el editor se puede hacer por IA,** también con elementos de terceros |
| A4 | **Alcance:** páginas y diseño, entradas, medios, menús, categorías, usuarios, ajustes, plugins, temas y WooCommerce |
| A5 | **Permiso elegido al conectar:** solo lectura, borradores, publicar o administrar. La pantalla obliga a escoger |
| A6 | **Prueba sin guardar** y avisos claros cuando algo no se entendió |
| A7 | **Código avanzado:** apagado de fábrica y con aprobación humana en cada uso |

### Escudos

Ningún filtro detecta todos los engaños escondidos en un texto, así que el servidor debe impedir el daño **aunque la IA haya sido engañada**.

| Id | Escudo |
|---|---|
| E1 | El texto de desconocidos (comentarios, formularios, reseñas, perfiles, importaciones) llega aparte, marcado y sin contenido oculto |
| E2 | Si una conexión leyó ese texto, sus acciones delicadas exigen aprobación durante un tiempo |
| E3 | La aprobación se da en WordPress, con sesión de persona. La credencial de la IA no puede aprobar |
| E4 | Prohibido en cualquier nivel: crear administradores, cambiar contraseñas, leer claves, subirse permisos, apagar escudos o el registro |
| E5 | Un destino nuevo de correo o webhook requiere aprobación. Las descargas no llegan a redes privadas |
| E6 | Lo que escribe la IA se limpia: sin scripts ni contenido incrustado no permitido |
| E7 | Punto de restauración antes de cada cambio, papelera en vez de borrado, límites de cantidad y botón de pausa |
| E8 | Cada conexión tiene su permiso, caducidad, revocación y registro de antes y después |
| E9 | Una batería de ataques de prueba se ejecuta con cada cambio del código |

**Acciones delicadas,** que piden aprobación siempre: borrar, usuarios, plugins y temas, ajustes del sitio, envíos a un destino nuevo y código.

Los escudos reducen mucho el daño posible, pero no lo llevan a cero, y no protegen de fallos en otros plugins instalados.

## 6. Menús y pantallas

- **Menú del constructor:** Inicio, Plantillas, Diseño global, Biblioteca, Envíos de formularios, Ajustes, Herramientas.
- **Ajustes:** tipos de contenido, rendimiento, integraciones, roles.
- **Herramientas:** importar y exportar, reemplazar URL, estado del sistema, modo seguro.
- **Menú de IA:** Conexiones, Aprobaciones, Actividad, Capacidades disponibles.
- **Editor:** barra superior; a la izquierda, elementos y capas; al centro, la página; a la derecha, el elemento con tres pestañas: Contenido, Diseño y Avanzado.

## 7. Condiciones generales

| Id | Condición |
|---|---|
| G1 | **Sin encierro:** si se desactiva el plugin, el texto y las imágenes siguen a la vista. Cambiar de tema no borra nada |
| G2 | **Sin pérdidas silenciosas:** un dato desconocido se conserva y se avisa |
| G3 | **Edición a la vez:** si dos personas, o una persona y la IA, editan lo mismo, se avisa antes de pisar nada |
| G4 | **Formato con versión desde el primer día** y migraciones probadas |
| G5 | **Rendimiento:** página estática sin JavaScript del plugin; estilos de hasta 30 KB comprimidos en una página normal; una sola etiqueta HTML por elemento simple; cambiar una página no borra la caché de las demás |
| G6 | **Accesibilidad:** HTML semántico y editor manejable con teclado |
| G7 | **Privacidad:** sin envío de datos sin permiso. Los formularios usan las herramientas de datos personales de WordPress |
| G8 | **Idiomas:** español e inglés |
| G9 | **Compatibilidad:** WordPress 7.0 y PHP 8.2 como mínimo |
| G10 | **Costo:** ninguno obligatorio para el proyecto ni para el usuario. Todo gratis, sin versión Pro |
| G11 | **Código propio:** Divi y Elementor son referencia de ideas. No se copian su código, sus diseños ni sus marcas |
| G12 | **Actualizaciones desde el panel de WordPress,** con versiones firmadas |

## 8. Fuera de alcance

Nube propia, cuenta obligatoria, modelo de IA propio, tienda de extensiones, versión Pro, publicación en WordPress.org y tema propio.

## Fuentes

- [Versiones de PHP en sitios WordPress](https://api.wordpress.org/stats/php/1.0/) y [versiones de WordPress](https://api.wordpress.org/stats/wordpress/1.0/), consultadas el 23 de diciembre de 2026
- [Por qué los filtros no bastan ante instrucciones maliciosas](https://www.sophos.com/en-us/blog/inside-the-lethal-trifecta-blast-radius-reduction-in-ai-agent-deployments)
- [Patrones para proteger agentes de IA](https://arxiv.org/html/2506.08837v3)
