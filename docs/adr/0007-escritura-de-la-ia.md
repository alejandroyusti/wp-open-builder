# 0007. Cómo escribe la IA

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

Los modelos escriben muy bien HTML y CSS, y se equivocan más con formatos internos que no conocen. Además, un formato interno cambia con las versiones.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. HTML y CSS para crear, cambios pequeños para editar** | Es lo que mejor saben hacer. El resultado queda editable | Hay que construir el traductor |
| B. El formato interno del constructor | Sin traductor | Más errores, y cada versión nueva confunde a la IA |
| C. Solo cambios pequeños | Muy controlado | Una página completa exige muchísimos pasos |

## Decisión

Opción A.

- **Crear:** la IA envía HTML con CSS. El traductor lo limpia y lo convierte en elementos y estilos editables.
- **Editar:** operaciones cortas y por lotes (cambiar texto, cambiar estilo, insertar, mover, borrar) que apuntan al `id`.
- **Probar sin guardar:** `dry_run` devuelve el resultado y los avisos sin tocar nada.
- **Avisos con código:** lo que no se pudo convertir se informa con un código estable y una explicación, para que la IA se corrija sola.
- El traductor se apoya en la HTML API de WordPress, no en expresiones regulares.

## Consecuencias

- El mismo traductor sirve para pegar HTML en el editor y ayuda a los importadores.
- Lo que no tiene equivalente queda en un elemento HTML limpio, con aviso. Nunca se pierde en silencio.
- Leer una página devuelve un resumen compacto del árbol, no el guardado completo, para no gastar memoria del modelo.
