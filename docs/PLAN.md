# Plan de construcción

Nueve fases en orden. Cada una termina con algo que se puede probar, y no se empieza la siguiente hasta cumplir su condición. Los identificadores (P1, S1, A1…) son los de [REQUISITOS.md](REQUISITOS.md).

La primera versión descargable es la 1.0, al final de la fase 8. Hasta entonces el repositorio es público, pero avisa que está en construcción.

**Estado:** el código de las ocho fases está escrito y probado en local. Ninguna fase de la 1 a la 8 se da por cerrada hasta comprobar lo que depende de sitios, cuentas y personas reales.

## Dónde está cada fase

| Fase | Comprobado | Falta para cerrarla |
|---|---|---|
| 0 | Todo | Nada |
| 1 | El texto se lee sin el plugin. Una IA simulada se conecta con el mismo protocolo, cambia un borrador y no puede salir de su permiso. Un token ajeno se rechaza | Conectar Claude y ChatGPT de verdad, y medir el editor en un hosting compartido |
| 2 | Conflictos, elementos desconocidos, clases que regeneran solo sus páginas y migraciones | Nada |
| 3 | Todo se puede hacer con teclado. Cerrar el navegador a mitad no pierde trabajo | Que una persona sin experiencia arme una página sin ayuda |
| 4 | Los 33 elementos, la biblioteca y un elemento de ejemplo de otro plugin | Nada |
| 5 | La batería de ataques no logra ninguna acción prohibida, ni una delicada sin aprobación. Todo cambio se puede deshacer | Que Claude y ChatGPT creen una página completa |
| 6 | "Solo contenido" no cambia el diseño por ninguna vía. Un envío con órdenes escondidas no da poder a la IA | Usarlo en un sitio real propio |
| 7 | Compra completa en WooCommerce. Los cuatro formatos se importan con muestras hechas a mano. Un paquete se instala y se revierte | Importar sitios de muestra reales de Divi y Elementor Pro, y probar los proveedores de email con cuentas reales |
| 8 | Se instala, se actualiza desde el panel, rechaza un archivo alterado, una firma falsa y una versión vieja, y se desinstala dejando el contenido legible. Funciona con Astra, Hello Elementor, GeneratePress y dos temas de WordPress, junto a Yoast, WP Super Cache, Autoptimize, ACF y Elementor | Las dos claves de firma, probar en hostings distintos y la demostración en el navegador, que necesita una versión publicada |

## Mapa

| Fase | Resultado | Requisitos |
|---|---|---|
| [0. Base](#fase-0-base) | Repositorio y pruebas automáticas funcionando | G8, G9, G11 |
| [1. Prueba de lo arriesgado](#fase-1-prueba-de-lo-arriesgado) | Tres elementos de punta a punta y ambas IA conectadas | G1, A1, A2 |
| [2. Núcleo](#fase-2-núcleo) | Datos, operaciones, estilos y diseño global | P3, P4, P5, G2, G3, G4, G5 |
| [3. Editor](#fase-3-editor) | Editor visual completo | P1, P6, G6 |
| [4. Elementos y biblioteca](#fase-4-elementos-y-biblioteca) | Todos los elementos de la etapa 1 | P2, P7 |
| [5. IA y escudos](#fase-5-ia-y-escudos) | IA con acceso a todo WordPress, protegida | A3 a A6, E1 a E9 |
| [6. Sitio completo](#fase-6-sitio-completo) | Un sitio entero hecho con el plugin | S1 a S8, G7 |
| [7. Paridad](#fase-7-paridad) | WooCommerce, importadores y el resto | T1 a T6 |
| [8. Lanzamiento](#fase-8-lanzamiento) | Versión 1.0 | A7, G10, G12 |

## Fase 0. Base

1. Repositorio público con licencia, README con aviso de obra, `SECURITY.md` y guía para colaborar.
2. Correo oculto en los commits y revisión automática de claves y datos personales.
3. Plugin vacío que comprueba versiones de PHP y WordPress antes de activarse.
4. Entorno local con Docker y las librerías con prefijo propio.
5. Pruebas automáticas de PHP, TypeScript y navegador en GitHub.

**Lista cuando:** el plugin vacío se activa sin avisos en todas las versiones previstas, y en una versión vieja explica qué falta sin romper el sitio.

## Fase 1. Prueba de lo arriesgado

Construye lo mínimo para saber si las decisiones más arriesgadas aguantan. Lo que salga mal aquí se corrige barato.

1. Tres elementos: contenedor, título y botón.
2. Guardar como bloques con respaldo y volver a leer sin perder nada.
3. Dibujar en PHP y generar la hoja de estilos de la página.
4. Editor mínimo: marco con la página real, escribir, mover, cambiar un color, insertar.
5. Una operación de lectura y una de escritura por MCP.
6. Autorización OAuth con pantalla para elegir el permiso.
7. Los escudos que hacen segura esta prueba: nivel de permiso, token limitado a su ruta, registro y botón de pausa.

**Lista cuando:**

- Al desactivar el plugin, el texto se sigue leyendo.
- En un hosting compartido real, insertar un elemento tarda habitualmente menos de medio segundo. Escribir y mover no espera nunca al servidor.
- Claude y ChatGPT se conectan al sitio de prueba y cambian un título en un borrador.
- Un token de otro sitio o de otra conexión se rechaza.

**Si algo falla:** se revisa la ADR correspondiente antes de seguir.

**Hace falta:** un subdominio vacío con HTTPS y cuentas de Claude y ChatGPT que permitan conectores propios.

## Fase 2. Núcleo

1. Documento completo: árbol, `id` estables, versión de formato, migraciones y datos de terceros conservados.
2. Capa de operaciones con todos sus pasos, incluido `dry_run`, lotes y deshacer.
3. Control de conflictos entre dos ediciones.
4. Compilador de estilos con dispositivos, estados y todas las opciones de diseño.
5. Variables, clases y componentes con historial.
6. Registro de uso para regenerar solo lo afectado.
7. Comando único de WP-CLI.

**Lista cuando:** dos ediciones a la vez avisan y no se pierde ninguna; un documento con elementos desconocidos se guarda intacto; cambiar una clase regenera solo las páginas que la usan; un documento de una versión anterior migra y se puede revertir.

## Fase 3. Editor

1. Pantalla completa: barra, elementos, capas, página y panel de tres pestañas.
2. Arrastrar y soltar, también dentro de contenedores y desde las capas.
3. Texto editable en el lugar.
4. Panel generado desde la definición de cada elemento.
5. Vista por dispositivo, estados, copiar y pegar estilos.
6. Pregunta "¿solo este o todos los iguales?".
7. Deshacer, historial, borradores automáticos y aviso de conflicto.
8. Atajos, buscador de comandos y uso completo con teclado.
9. Modo seguro para cuando otro plugin rompe el editor.

**Lista cuando:** una persona sin experiencia arma y publica una página sin ayuda; todo se puede hacer con teclado; cerrar el navegador a mitad de camino no pierde trabajo.

## Fase 4. Elementos y biblioteca

1. Los elementos que faltan de P2.
2. Biblioteca: guardar, insertar, importar y exportar.
3. Plantillas iniciales propias: portadas, precios, testimonios, equipo, preguntas, contacto.
4. Importar colores y fuentes del tema activo.
5. Guía para que un tercero cree un elemento, con un ejemplo que se prueba automáticamente.

**Lista cuando:** cada elemento pasa las pruebas de aspecto, accesibilidad y peso; una página estática no carga JavaScript del plugin; el elemento de ejemplo de un tercero aparece en el editor sin tocar el código del plugin.

## Fase 5. IA y escudos

1. Traductor de HTML y CSS a elementos.
2. Herramientas para crear, editar, leer y probar sin guardar.
3. Los cuatro niveles de permiso completos.
4. Texto de desconocidos aparte y modo cauteloso.
5. Bandeja de aprobaciones, límites y salida de datos controlada.
6. Resto de WordPress: entradas, medios, menús, categorías, usuarios, ajustes, plugins y temas.
7. Capacidades de otros plugins, apagadas hasta que el administrador las habilite.
8. Pantallas de conexiones, aprobaciones, actividad y capacidades.
9. Batería de ataques.

**Lista cuando:** ningún ataque de la batería logra una acción prohibida ni una delicada sin aprobación; Claude y ChatGPT crean una página completa que después se edita a mano sin problemas; todo cambio de la IA se puede deshacer; un sitio propio funciona con la etapa 1 completa.

## Fase 6. Sitio completo

1. Cabecera, pie y plantillas con condiciones, prioridades y exclusiones.
2. Menús y megamenú.
3. Datos dinámicos de WordPress y ACF.
4. Listados con filtros y paginación.
5. Popups y paneles laterales.
6. Formularios avanzados, registro de envíos y herramientas de datos personales.
7. Condiciones de visualización e interacciones.
8. Permisos por rol, incluido "solo contenido".

Cada pieza sale también con sus operaciones para la IA y su clasificación de riesgo.

**Lista cuando:** un sitio real propio funciona entero con el plugin; un usuario de "solo contenido" no puede cambiar el diseño ni por el editor ni por otra vía; un envío de formulario con órdenes escondidas no afecta a la IA que lo lee.

## Fase 7. Paridad

En este orden, de lo que más se pide a lo que menos depende del resto:

1. **WooCommerce:** ficha, tienda, carrito, pago y cuenta.
2. **Efectos:** scroll, elementos fijos y parallax, respetando a quien pide menos movimiento.
3. **Importadores:** Elementor clásico, Elementor nuevo, Divi 4 y Divi 5. Cada uno con informe previo y sin tocar el original.
4. **Email marketing:** los proveedores más usados y una forma documentada de agregar otros.
5. **Sitios como paquete,** con vuelta atrás.
6. **Pruebas A/B,** compatibles con la caché y sin guardar datos personales.

**Lista cuando:** una compra de prueba se completa de principio a fin; los sitios de muestra de cada formato se importan y el informe nombra todo lo que no se pudo convertir; un paquete se instala y se revierte sin dejar rastro.

## Fase 8. Lanzamiento

1. Código avanzado, apagado y con aprobación en cada uso.
2. Actualizador firmado y su prueba con archivos alterados.
3. Traducción completa a español e inglés.
4. Revisión de seguridad de todo el código, con atención a OAuth, aprobaciones, formularios e importadores.
5. Prueba en hostings distintos y junto a los plugins de caché y SEO más usados.
6. Documentación para usuarios y desarrolladores, y demostración en el navegador.
7. Revisión de versiones mínimas de PHP y WordPress.

**Lista cuando:** la 1.0 se instala desde cero, se actualiza desde el panel, rechaza un archivo alterado y se desinstala dejando el contenido legible.

## Lo que aporta el responsable del proyecto

| Cuándo | Qué |
|---|---|
| Antes de la fase 0 | Aprobar estos documentos y la creación del repositorio público |
| Fase 1 | Un subdominio vacío con HTTPS y acceso a conectores propios en Claude y ChatGPT |
| Fases 5, 6 y 7 | Sitios propios donde probar, que no sean de clientes |
| Fase 7 | Sitios de muestra hechos con Divi y Elementor, con licencias legítimas |
| Fase 8 | Generar y guardar las dos claves de firma |

## Riesgos

| Riesgo | Cómo se controla |
|---|---|
| El editor va lento en hostings baratos | Se mide en la fase 1 y hay alternativa prevista en la [ADR 0002](adr/0002-dibujo-en-el-servidor.md) |
| El MCP Adapter cambia, porque sigue en versión 0.x | Todo el contacto con él está en una sola clase |
| Salir solo con la paridad completa retrasa la opinión de usuarios reales | Sitios propios al cerrar las fases 5, 6 y 7, y repositorio abierto a comentarios |
| Un fallo de seguridad queda a la vista en el repositorio público | Sin versiones descargables hasta la 1.0 y canal privado de reporte |
| Los importadores no logran un resultado idéntico | Informe previo, original intacto y expectativas claras en la documentación |
