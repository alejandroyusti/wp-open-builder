# Guía de uso

Para quien arma un sitio con WP Open Builder. No hace falta saber programar.

> El plugin está en construcción. Todavía no hay una versión para instalar en sitios reales.

- [Tu primera página](#tu-primera-página)
- [El editor](#el-editor)
- [Que todo el sitio combine](#que-todo-el-sitio-combine)
- [Cabecera, pie y plantillas](#cabecera-pie-y-plantillas)
- [Popups](#popups)
- [Formularios](#formularios)
- [Tienda](#tienda)
- [Trabajar con Claude o ChatGPT](#trabajar-con-claude-o-chatgpt)
- [Traer páginas de Elementor o Divi](#traer-páginas-de-elementor-o-divi)
- [Llevar un sitio a otro](#llevar-un-sitio-a-otro)
- [Permisos de tu equipo](#permisos-de-tu-equipo)
- [Si algo sale mal](#si-algo-sale-mal)

## Tu primera página

1. En WordPress, abre **Open Builder**.
2. Escribe el título y elige **Empezar en blanco** o uno de los diseños.
3. Pulsa cualquier texto para cambiarlo. Pulsa una imagen para elegir otra.
4. Pulsa **Publicar**. Mientras no lo hagas, nadie más la ve.

Para editar una página que ya existe, ábrela en tu sitio y pulsa **Editar con Open Builder** en la barra de arriba.

## El editor

| Zona | Para qué sirve |
|---|---|
| Izquierda, **Agregar** | Los elementos, los diseños listos y tus componentes. Arrástralos a la página o púlsalos |
| Izquierda, **Capas** | El orden de la página. Útil para seleccionar algo difícil de pulsar |
| Centro | Tu página de verdad. Se escribe y se arrastra ahí mismo |
| Derecha | Las opciones de lo que seleccionaste: **Contenido**, **Diseño** y **Avanzado** |
| Arriba | Deshacer, ver como computadora, tableta o teléfono, versiones, guardar y publicar |

**Teléfono y tableta.** Elige el dispositivo arriba y cambia lo que quieras. Ese cambio vale solo desde ese tamaño hacia abajo. Un punto marca lo que cambiaste ahí, y al pulsarlo se quita.

**Al pasar el ratón.** En Diseño, cambia el estado a **Ratón encima** y elige cómo se ve.

**Teclado.** Todo se puede hacer sin ratón. Con `?` se abre la lista de atajos, y con `Ctrl+K` un buscador de acciones.

**Tu trabajo no se pierde.** Se guarda una copia en el navegador mientras editas, y cada guardado queda en **Versiones**. Si otra persona guarda la misma página, recibes un aviso y eliges con cuál quedarte.

## Que todo el sitio combine

- **Diseño global:** los colores, las fuentes y los tamaños de todo el sitio. Se cambian una vez y cambian en todas partes. También puedes tomar los de tu tema.
- **Estilos compartidos:** el aspecto de varios elementos a la vez, por ejemplo todos los botones. Al cambiar uno, el editor pregunta si quieres cambiar solo ese o todos los iguales.
- **Componentes:** una pieza completa que se repite, por ejemplo una tarjeta. Se edita en un lugar y cada copia puede tener sus propios textos e imágenes.

Las fuentes de Google se instalan en tu sitio. Tus visitantes no se conectan con Google.

## Cabecera, pie y plantillas

En **Plantillas** se crean la cabecera, el pie y el aspecto de las entradas, los listados, la búsqueda y la página de error 404. Funcionan con cualquier tema.

Cada plantilla dice **dónde se ve** y dónde no. Si sirven varias, gana la más específica: la de una página concreta gana a la de todo el sitio.

Dentro de una plantilla, los textos pueden tomar datos reales: título, fecha, autor, imagen destacada o un campo personalizado. Usa el botón **Usar datos del sitio** que está junto a cada texto.

## Popups

En **Plantillas**, crea un popup y elige cuándo se abre: al cargar, después de unos segundos, al bajar por la página, cuando el visitante está por irse, o solo con un botón. También eliges cada cuánto lo ve la misma persona.

Para abrirlo desde un botón, elígelo en el enlace del botón.

## Formularios

Agrega el elemento **Formulario** y sus campos. Puedes recibir un email, enviar los datos a otro servicio y agregar el contacto a tu lista de email marketing. Lo que llega también queda en **Envíos y pruebas**, donde se puede descargar. Puedes apagar esa copia. Si el formulario recibe un archivo y no lo envía por email, se guarda igual, para que no se pierda.

En **Ajustes** eliges cuántos días se conservan los envíos. Después se borran solos.

## Tienda

Con WooCommerce activo aparecen los elementos de la tienda: precio, fotos, agregar al carrito, valoración, carrito, pago y cuenta. Crea una plantilla para **Producto** y otra para el listado de la tienda. El cobro lo sigue haciendo WooCommerce, así que tus formas de pago funcionan igual.

## Trabajar con Claude o ChatGPT

1. Abre **Asistentes de IA** y enciende el control con IA.
2. Copia la dirección de tu sitio.
3. En Claude, abre Ajustes, Conectores, y elige **Agregar conector personalizado**. En ChatGPT, activa el modo de desarrollador y crea un conector con OAuth.
4. Pega la dirección. Se abre tu sitio y te pregunta qué puede hacer.

| Nivel | Qué puede hacer |
|---|---|
| **Solo mirar** | Leer páginas y diseño |
| **Preparar borradores** | Crear y cambiar cosas que nadie ve todavía |
| **Publicar** | También cambiar y publicar lo que ven los visitantes |
| **Administrar el sitio** | También pedir cambios en ajustes, plugins y usuarios. Apruebas cada uno |

**Qué espera siempre tu aprobación:** borrar, los usuarios, los plugins y temas, los ajustes, el código y enviar datos a una dirección nueva. Lo apruebas en WordPress, en **Aprobaciones**.

**Qué no puede hacer nunca:** crear administradores, cambiar contraseñas, leer claves, subirse el permiso o aprobarse a sí misma.

**Por qué a veces pide más aprobaciones.** Un comentario o un formulario puede traer un texto escrito para engañar a la IA. Después de leer textos de desconocidos, lo que publique necesita tu aprobación durante un rato.

Todo queda en **Actividad** y se puede deshacer. El botón **Pausar todas las IA ahora** las detiene en el acto.

El plugin no cobra ni envía datos a nadie. La IA usa tu propia cuenta, y lo que lee de tu sitio lo recibe la empresa de esa IA, según sus condiciones.

## Traer páginas de Elementor o Divi

En **Herramientas**, **Desde Elementor o Divi**, elige una página o una plantilla exportada. El original no se toca: se crea un borrador aparte.

Si el archivo trae scripts, se quitan, porque se ejecutarían en el navegador de quien abra la página. Marca **Este archivo lo hice yo** solo cuando sea verdad.

Al terminar ves una lista de lo que no se pudo convertir igual. No esperes una copia idéntica: los textos, las imágenes y los enlaces se conservan, y el diseño se acerca. Lo que hacían otros plugins hay que rehacerlo.

## Llevar un sitio a otro

En **Herramientas**, **Copiar a otro sitio**, se crea un archivo con las páginas, las plantillas, el diseño y las imágenes. No lleva usuarios, envíos ni claves.

En el otro sitio, instala ese archivo. Antes ves lo que contiene, y después puedes deshacer toda la instalación.

## Permisos de tu equipo

En **Ajustes** eliges qué puede hacer cada rol: **todo**, **solo el contenido** (textos, imágenes y enlaces, sin tocar el diseño) o **no usar el editor**. Los administradores siempre pueden todo.

## Si algo sale mal

| Qué pasa | Qué hacer |
|---|---|
| El editor no muestra la página | Pulsa **Abrir en modo seguro**. Muestra la página sin los extras del tema ni otros plugins |
| Quieres volver atrás | **Versiones** en el editor, o **Deshacer** en la Actividad |
| Un código rompió el sitio | Se apaga solo si también falla la portada, o si lo abre quien administra. Un visitante no puede apagarlo a propósito con una dirección rara. Si no puedes entrar, agrega `define( 'WOB_NO_CODE', true );` al archivo `wp-config.php` |
| La IA no se conecta | **Asistentes de IA**, **Comprobar de nuevo**. Dice qué falta y cómo pedírselo a tu hosting |
| Vas a pedir ayuda | **Herramientas**, **Estado del sistema**, **Copiar para pedir ayuda**. No lleva claves ni datos personales |

**Si desactivas el plugin,** tus páginas siguen ahí, con sus textos, imágenes y enlaces. Pierden el diseño hasta que lo vuelvas a activar. Lo que habías puesto solo para algunas personas no se muestra a nadie. Las plantillas, los popups y el diseño global solo se borran si lo pides en Ajustes y luego borras el plugin.
