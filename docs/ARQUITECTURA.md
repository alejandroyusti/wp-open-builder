# Arquitectura

Resumen de cómo está hecho WP Open Builder. El porqué de cada decisión, con las alternativas descartadas, está en [las ADR](#decisiones).

## La idea en cinco líneas

1. Una página es un árbol de **elementos** guardado como bloques de WordPress.
2. Todo cambio, venga de donde venga, pasa por **una sola capa de operaciones** en PHP.
3. El editor, la IA y la línea de comandos son tres puertas a esa misma capa.
4. PHP dibuja la página en el sitio y también dentro del editor.
5. Permisos, escudos, historial y registro viven en la capa de operaciones, no en las puertas.

## El sistema completo

```mermaid
flowchart TB
    persona(["Persona en el editor"])
    ia(["Claude, ChatGPT y otras IA"])
    consola(["Línea de comandos"])
    visita(["Visitante del sitio"])

    subgraph puertas["Puertas de entrada"]
        editor["Editor visual<br/>React y TypeScript"]
        rest["REST de Abilities<br/>de WordPress"]
        oauth["Autorización OAuth 2.1"]
        mcp["MCP Adapter oficial<br/>plugin aparte"]
        cli["WP-CLI"]
    end

    subgraph operaciones["Capa única de operaciones"]
        permisos["Permisos y nivel<br/>de la conexión"]
        escudos["Escudos de la IA"]
        validar["Validación y control<br/>de revisión"]
        aplicar["Aplicar el cambio"]
        registro["Punto de restauración<br/>y registro"]
    end

    aprobar["Bandeja de aprobaciones<br/>solo con sesión de persona"]

    subgraph nucleo["Núcleo del constructor"]
        documento["Documento<br/>árbol de elementos"]
        elementos["Elementos<br/>block.json y render.php"]
        diseno["Diseño global<br/>variables, clases, componentes"]
        traductor["Traductor<br/>HTML y CSS a elementos"]
        css["Compilador de estilos"]
        dibujo["Dibujo en PHP"]
    end

    subgraph datos["WordPress"]
        posts[("Entradas y revisiones")]
        tablas[("Tablas propias")]
        archivos[("Hojas de estilo<br/>en uploads")]
        resto["Medios, menús, usuarios,<br/>plugins, WooCommerce"]
    end

    persona --> editor --> rest --> permisos
    ia --> oauth --> mcp --> permisos
    consola --> cli --> permisos
    permisos --> escudos --> validar --> registro --> aplicar
    escudos -- "acción delicada" --> aprobar
    persona -- "aprueba o rechaza" --> aprobar
    aprobar --> validar

    validar <-- "HTML de la IA" --> traductor
    aplicar --> documento
    aplicar --> diseno
    aplicar --> resto
    elementos --> documento
    documento --> posts
    diseno --> posts
    registro --> tablas
    documento --> css
    diseno --> css
    css --> archivos

    visita --> dibujo
    editor -- "muestra la página real" --> dibujo
    elementos --> dibujo
    posts --> dibujo
    archivos --> dibujo
```

## Cómo se guarda una página

Cada elemento es un bloque de WordPress. Los datos van en el comentario del bloque y dentro queda el HTML de respaldo:

```html
<!-- wp:wob/heading {"id":"k3f9a2","text":"Hola","level":2,"classes":["section-title"],"styles":{"base":{"default":{"color":"var(--wob-brand)"},"hover":{"color":"#111"}},"mobile":{"default":{"font-size":"28px"}}}} -->
<h2>Hola</h2>
<!-- /wp:wob/heading -->
```

- **`id`:** se crea al insertar y no cambia al mover. El editor, los estilos y la IA apuntan a él, nunca a la posición.
- **`classes`:** estilos compartidos. **`styles`:** lo propio de este elemento, por dispositivo y estado, con nombres reales de CSS.
- **Los datos mandan.** El HTML se regenera en cada guardado. Con el plugin activo no se usa; sin el plugin, es lo que se ve. Un elemento con condiciones para mostrarse no lo lleva.
- **`extensions.<plugin>`:** espacio reservado para datos de terceros. Se conserva aunque ese plugin falte.
- **Versión de formato:** un número entero por documento, independiente de la versión del plugin.
- **Revisión:** número que aumenta en cada guardado, más una huella del contenido para detectar cambios hechos por fuera. Comparar y guardar ocurre en un solo paso.

## Dónde vive cada dato

| Dato | Lugar | Por qué |
|---|---|---|
| Páginas y entradas | `post_content` | Historial, borradores, búsqueda y copias de WordPress |
| Plantillas, popups y componentes | Tipos de contenido propios, mismo formato que una página | Un solo editor y un solo motor |
| Clases compartidas | Un registro por clase, con historial | Se edita una sin pisar las demás |
| Variables | Un registro por colección, con historial | Colores, fuentes y tamaños se revierten juntos |
| Qué documento usa qué clase, variable o componente | Tabla propia | Regenerar solo las páginas afectadas |
| Envíos de formularios y métricas A/B | Tablas propias | Volumen alto y borrado por persona |
| Conexiones, tokens, aprobaciones y actividad | Tablas propias. Los tokens se guardan como huella, nunca en claro | Revocar y auditar |
| Hojas de estilo generadas | Carpeta en `uploads` | Se pueden borrar y regenerar siempre |

## Cómo viaja un cambio

1. Llega una petición por REST, MCP o WP-CLI.
2. Se identifica a la persona y, si es una IA, su conexión. El permiso efectivo es **lo que permiten a la vez** el nivel de la conexión y el usuario de WordPress.
3. Los escudos deciden: permitir, prohibir o mandar a la bandeja de aprobaciones.
4. Si llegó HTML de una IA, se limpia y se traduce a elementos. Después se valida contra la definición de cada elemento. Lo que no se entiende se devuelve como aviso con código, nunca se borra en silencio.
5. Se compara la revisión. Si alguien cambió la página, se rechaza con un conflicto y la versión actual.
6. Se guarda un punto de restauración, se aplica el cambio y se regeneran solo los estilos afectados.
7. Se registra quién, qué, antes y después, con un identificador para deshacer.

Con `dry_run`, el viaje termina en el paso 5 y devuelve qué habría pasado.

## El editor

- La página real se muestra en un marco dentro del editor. No hay una segunda versión del dibujo en JavaScript.
- **Al instante, en el navegador:** escribir, mover, cambiar estilos, deshacer.
- **Con ida al servidor:** insertar elementos o cambiar su estructura. Se pide solo ese fragmento.
- El panel derecho sale de la definición de cada elemento. No hay paneles escritos a mano salvo controles especiales.

## Elementos

Una carpeta por elemento, propio o de terceros:

```
elements/heading/
  block.json    datos, controles del panel y descripción para la IA
  render.php    el HTML
  view.js       opcional, solo si necesita comportamiento
```

De `block.json` salen solos el panel, la validación y lo que la IA puede hacer con él. El comportamiento usa primero HTML nativo (`details`, `dialog`, `popover`) y después la Interactivity API de WordPress.

## La IA

**Conexión.** El usuario pega un enlace en Claude o ChatGPT, inicia sesión en su WordPress, elige el nivel de permiso y autoriza. El plugin actúa como servidor OAuth 2.1; el transporte lo pone el MCP Adapter oficial.

**Herramientas.** Se exponen directamente unas pocas, las más usadas. El resto se descubre a pedido, para no llenar la memoria del modelo.

**Escritura.** Para crear, la IA envía HTML y CSS y el traductor los convierte en elementos editables. Para editar, envía cambios pequeños apuntando al `id`.

**Límites del token**

- Solo sirve en la ruta MCP del plugin. No abre el resto de la API de WordPress ni otros servidores MCP del sitio.
- Las capacidades que registran otros plugins están apagadas. El administrador las habilita una por una y pasan por los mismos escudos.

**Aprobaciones.** Una acción delicada queda guardada con sus datos exactos. Cuando la persona la aprueba, la ejecuta WordPress, una sola vez, tal como fue pedida. La IA solo puede consultar el estado.

## Estructura del código

```
wp-open-builder.php   arranque y cabeceras
src/                  PHP: Document, Elements, Styles, Design, Operations, Ai, Code
elements/             un elemento por carpeta
editor/               React y TypeScript
tests/                php, navegador y ataques
docs/                 requisitos, arquitectura, plan y ADR
```

Los nombres dentro del código van en inglés, para que pueda colaborar gente de cualquier país. La interfaz sale en español e inglés.

## Lo que ya da WordPress y no se construye

| Necesidad | Pieza de WordPress |
|---|---|
| Registrar operaciones con entrada, salida y permisos | Abilities API |
| Puerta REST para esas operaciones | `wp-abilities/v1` |
| Registrar elementos y dibujarlos en PHP | `block.json` con `render` |
| Historial de páginas, clases y variables | Revisiones, también para campos meta |
| Leer el HTML que envía la IA | HTML API |
| Papelera, roles, exportación y borrado de datos personales | Núcleo |
| Ofrecer actualizaciones desde fuera de WordPress.org | Cabecera `Update URI` |

## Infraestructura

| Pieza | Elección |
|---|---|
| Código | Repositorio público en GitHub, GPL v2 o posterior |
| Entorno local | `wp-env` con Docker. PHP y Composer corren dentro |
| Pruebas automáticas | GitHub Actions: WordPress 7.0 y la última, PHP 8.2 a la más nueva |
| Pruebas con IA real | Un WordPress de prueba en internet con HTTPS |
| Publicación | Versiones en GitHub, firmadas. El plugin comprueba la firma antes de instalar |
| Servidores propios | Ninguno |

## Decisiones

| ADR | Decisión |
|---|---|
| [0001](adr/0001-formato-de-guardado.md) | Bloques de WordPress con HTML de respaldo |
| [0002](adr/0002-dibujo-en-el-servidor.md) | Solo PHP dibuja los elementos |
| [0003](adr/0003-editor-en-react.md) | Editor en React propio |
| [0004](adr/0004-conexion-de-la-ia.md) | MCP Adapter oficial más OAuth propio |
| [0005](adr/0005-estilos-compartidos.md) | Clases compartidas y una hoja por página |
| [0006](adr/0006-diseno-global.md) | Diseño global en registros propios |
| [0007](adr/0007-escritura-de-la-ia.md) | HTML para crear, cambios pequeños para editar |
| [0008](adr/0008-definicion-de-elementos.md) | Una carpeta por elemento con `block.json` y `render.php` |
| [0009](adr/0009-capa-unica-de-operaciones.md) | Una sola capa de operaciones sobre Abilities |
| [0010](adr/0010-escudos-de-la-ia.md) | Escudos en el servidor |
| [0011](adr/0011-versiones-minimas.md) | WordPress 7.0 y PHP 8.2 |
| [0012](adr/0012-distribucion.md) | Un plugin, solo en GitHub, repositorio público |
| [0013](adr/0013-actualizaciones-firmadas.md) | Actualizador nativo con versiones firmadas |
| [0014](adr/0014-pruebas.md) | Docker en local y un sitio de prueba en internet |
