# 0001. Formato de guardado

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

El formato es lo más difícil de cambiar una vez que hay sitios creados. Debe resistir años, permitir que una persona y una IA editen lo mismo y no encerrar el contenido de nadie.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. Bloques de WordPress con HTML de respaldo** | El contenido sigue visible sin el plugin. Usa historial, borradores y copias de WordPress | Hay que regenerar el respaldo en cada guardado |
| B. Datos propios en un campo aparte, como Elementor | Control total | Dos copias que pueden desajustarse. Historial y borradores propios |
| C. Bloques sin HTML, como Divi 5 | Más simple | La página queda en blanco sin el plugin |

## Decisión

Opción A, con estas reglas:

- Los datos del bloque son la única fuente. El HTML se genera a partir de ellos y nunca se lee de vuelta.
- Lo que solo ven algunas personas no lleva HTML de respaldo, ni lo que tiene dentro. El respaldo lo puede leer cualquiera.
- Cada elemento tiene un `id` estable. Contenido, estilos y comportamiento van separados.
- Dispositivo y estado son niveles de la estructura, no sufijos del nombre.
- Un número entero de versión por documento. Las migraciones convierten el documento completo una vez y lo guardan, con copia previa.
- Lo desconocido se conserva. Los datos de terceros van en `extensions.<plugin>`.
- Cada guardado aumenta un número de revisión. Si no coincide, se rechaza con un conflicto.

## Consecuencias

- Buscadores internos, traductores y copias leen texto normal.
- El texto queda dos veces en la base de datos. Se acepta por la portabilidad.
- Si cambia el HTML de un elemento, los respaldos viejos se regeneran por lotes.
- Los objetos vacíos se omiten, porque PHP y JavaScript no los distinguen igual de una lista vacía.

## Fuentes

- [Respaldo HTML en bloques dinámicos](https://developer.wordpress.org/block-editor/getting-started/fundamentals/static-dynamic-rendering/)
