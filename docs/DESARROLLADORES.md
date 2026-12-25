# Guía para desarrolladores

Cómo ampliar WP Open Builder desde otro plugin, y cómo se publica una versión. Para trabajar en el código del propio plugin, empieza por [CONTRIBUTING.md](../CONTRIBUTING.md).

Todo lo de esta página está en un plugin de ejemplo que se prueba con cada cambio: [examples/wob-example](../examples/wob-example/wob-example.php).

## Contrato

Es estable lo que aparece en esta guía: la sección `wob` de `block.json`, los métodos de `Element` que se nombran aquí y los filtros y acciones de la tabla. Lo demás es interno y puede cambiar en cualquier versión.

La sección `wob` lleva `"version": 1`. Si algún día cambia de forma incompatible, ese número sube y los elementos viejos siguen funcionando.

## Un elemento propio

Es una carpeta con un `block.json` y un `render.php`. Si además tiene `style.css`, se carga solo en las páginas que lo usan.

```php
add_action(
	'wob_register_elements',
	static fn() => \WPOpenBuilder\Elements\Registry::add( __DIR__ . '/elements/rating' )
);
```

Con eso ya aparece en el editor, con su panel, y la IA puede usarlo.

### `block.json`

Es el estándar de WordPress más una sección `wob`.

| Clave de `wob` | Qué es |
|---|---|
| `version` | Siempre `1` |
| `group` | Grupo del panel Agregar: `basic`, `layout`, `media`, `interactive`, `site` o `shop` |
| `icon` | Nombre de un ícono de [Lucide](https://lucide.dev/icons) |
| `controls` | Lo que se edita en la pestaña Contenido. Cada uno tiene `name` (el atributo), `type` y `label` |
| `parts` | Partes que se pueden diseñar por separado: nombre y selector |
| `template` | Valores con los que se inserta |
| `container` | `true` si puede tener elementos dentro |
| `accepts` | Si es contenedor, qué elementos admite |
| `ai` | Una frase para la IA: cuándo usarlo y con qué cuidado |
| `requires` | Clase de PHP que tiene que existir, por ejemplo `WooCommerce` |

**Tipos de control:** `text`, `textarea`, `richtext`, `html`, `number`, `toggle`, `select`, `url`, `link`, `image`, `gallery`, `icon`, `color`, `datetime`, `items`, `post`, `taxonomy`, `query` y `menu`.

El valor se limpia según su tipo antes de guardar y antes de dibujar. Un control con `"design": true` no lo puede cambiar quien solo edita contenido.

Las opciones de color, espacio, tipografía, dispositivos y demás no se declaran: todos los elementos las tienen.

### `render.php`

Recibe `$el` y `$a`, los atributos ya limpios. Escapa lo que imprimas, como en cualquier plantilla de WordPress.

| Método | Qué devuelve |
|---|---|
| `$el->attrs( $extra )` | Los atributos de la etiqueta principal. Obligatorio: pone la clase, el id y las opciones que eligió la persona |
| `$el->text( 'nombre' )` | Un texto simple, escapado |
| `$el->rich( 'nombre' )` | Un texto con formato, limpio |
| `$el->editable( 'nombre' )` | Lo que permite escribir sobre la página. Vacío fuera del editor |
| `$el->link( $valor )` | Los atributos de un enlace |
| `$el->image( $valor )` | Una imagen con sus tamaños |
| `$el->icon( 'nombre' )` | Un ícono en SVG |
| `$el->children()` | Los elementos de dentro |
| `$el->editing()` | Si se está dibujando en el editor |

En el CSS, usa `:where()` para que el tema y la persona siempre ganen, y las variables del sitio, como `var(--wob-color-primary)`. `$tablet` y `$mobile` se reemplazan por los tamaños que eligió el sitio.

La clase principal es `wob-` más tu espacio de nombres y el nombre: `example/rating` da `.wob-example-rating`.

## Operaciones

Una operación registrada sirve a la vez para el editor, para WP-CLI y para la IA. Pasa por los mismos permisos, aprobaciones y registro que las nuestras.

```php
add_action(
	'wob_register_operations',
	static fn() => \WPOpenBuilder\Operations\Runner::add( 'example-count', array( /* … */ ) )
);
```

| Clave | Qué es |
|---|---|
| `label`, `description` | Nombre para las personas y explicación para la IA |
| `input`, `required` | Datos que recibe, en JSON Schema |
| `level` | `read`, `draft`, `publish` o `admin` |
| `can` | Función que comprueba los permisos del usuario de WordPress |
| `run` | Función que hace el trabajo. Devuelve una lista o un `WP_Error` |
| `sensitive` | `true` si una IA siempre necesita la aprobación de una persona |
| `untrusted` | `true` si devuelve texto escrito por desconocidos |
| `writes` | `false` si no cambia nada |
| `summary` | Función que explica en una frase lo que hará, para quien aprueba |

Se prueba con:

```sh
wp wob run example-count '{"type":"post"}'
```

## Filtros y acciones

| Nombre | Para qué |
|---|---|
| `wob_loaded` | El plugin terminó de cargar |
| `wob_register_elements` | Agregar elementos |
| `wob_register_operations` | Agregar operaciones |
| `wob_dynamic_sources` | Agregar datos que un texto, enlace o imagen puede mostrar |
| `wob_conditions` | Agregar condiciones para mostrar u ocultar |
| `wob_template_condition` | Decidir si una plantilla sirve para la página actual |
| `wob_template` | Cambiar la plantilla elegida |
| `wob_listing_query` | Cambiar la consulta de un listado |
| `wob_render_element` | Cambiar el HTML de un elemento |
| `wob_document_saved` | Se guardó un documento |
| `wob_form_problem` | Rechazar un envío, por ejemplo desde un filtro de spam |
| `wob_form_received` | Llegó un envío |
| `wob_marketing_providers` | Agregar un servicio de email |
| `wob_editor_scripts` | Cargar algo en el editor |
| `wob_migrations` | Actualizar los datos guardados de un elemento propio |

## Un servicio de email

`send` no envía nada: devuelve las peticiones, y el plugin las hace con sus protecciones. Cada una tiene método, dirección, cabeceras y datos.

```php
add_filter(
	'wob_marketing_providers',
	static function ( array $providers ): array {
		$providers['acme'] = array(
			'label'  => 'Acme Mail',
			'fields' => array( 'key' => 'Clave de API' ),
			'send'   => static fn( array $keys, string $list, string $email, string $name ): array => array(
				array(
					'POST',
					'https://api.example.com/lists/' . rawurlencode( $list ) . '/contacts',
					array( 'Authorization' => 'Bearer ' . $keys['key'] ),
					array( 'email' => $email, 'name' => $name ),
				),
			),
		);
		return $providers;
	}
);
```

La persona escribe la clave en **Ajustes** y elige la lista en cada formulario.

## Cómo se guarda una página

En `post_content`, como bloques de WordPress. Cada uno lleva dentro HTML normal, que es lo que se lee si el plugin no está. Los bloques ajenos se conservan byte a byte. El detalle está en la [ADR 0001](adr/0001-formato-de-guardado.md).

No escribas en `post_content` a mano: usa `document-edit` o `document-write`, que controlan los conflictos y guardan el historial.

## Publicar una versión

Solo lo hace el responsable del proyecto, en su equipo. El motivo está en la [ADR 0013](adr/0013-actualizaciones-firmadas.md).

**Una sola vez, crear las claves:**

1. `npm run release:keys -- <carpeta fuera del proyecto>`. Pide una frase y crea la clave principal y la de reserva.
2. Guardar la de reserva en otro lugar, por ejemplo una memoria USB.
3. Poner las dos claves **públicas** que muestra en `KEYS`, en [src/Updater.php](../src/Updater.php). Las privadas nunca van al repositorio.

**En cada versión:**

1. Subir `Version` en [wp-open-builder.php](../wp-open-builder.php).
2. `npm run composer install`, `npm run build` y `npm run i18n`.
3. `npm run release -- <clave privada>`. Crea `release/wp-open-builder.zip` y `release/update.json`, y no publica nada.
4. Crear en GitHub la versión `v<número>` con esos dos archivos y la huella que muestra el comando.

Para ensayar antes de que nadie la reciba, un sitio de prueba puede apuntar a otra dirección con la constante `WOB_UPDATE_SOURCE` en `wp-config.php`.
