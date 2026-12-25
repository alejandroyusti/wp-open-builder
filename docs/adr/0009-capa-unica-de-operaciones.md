# 0009. Capa única de operaciones

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

El editor, la IA y la línea de comandos necesitan hacer lo mismo: insertar, editar, mover, borrar, publicar. Si cada uno tiene su camino, los permisos y las validaciones terminan siendo distintos, y el camino más débil es el que se ataca.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. Una capa en PHP sobre la Abilities API** | Cada acción se escribe una vez. WordPress ya la expone por REST y el MCP Adapter por MCP | El editor depende de cómo evolucione esa API |
| B. Una capa propia con rutas REST propias | Control total | Repite lo que WordPress ya trae |
| C. Lógica en el editor y herramientas aparte para la IA | Rápido al principio | Dos comportamientos distintos que mantener |

## Decisión

Opción A. Cada operación declara entrada, salida, nivel de permiso, si es delicada y si puede leer texto de desconocidos.

Todas se registran con una sola función nuestra, que envuelve la ejecución en este orden:

1. Identidad y permiso.
2. Escudos.
3. Limpieza y validación.
4. Control de revisión.
5. Punto de restauración.
6. Ejecución.
7. Registro.

No existe otra forma de registrar una operación, así que ninguna puede saltarse un paso.

## Consecuencias

- Las reglas valen para toda petición, no solo para las que dicen venir de una IA.
- Las pruebas de seguridad se hacen en un solo lugar.
- WP-CLI tiene un único comando que ejecuta cualquier operación.
- Las operaciones por lotes son una sola petición y un solo punto de restauración.

## Fuentes

- [De capacidades a agentes: el MCP Adapter](https://developer.wordpress.org/news/2026/02/from-abilities-to-ai-agents-introducing-the-wordpress-mcp-adapter/)
