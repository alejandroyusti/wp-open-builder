# 0006. Diseño global

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

Colores, fuentes, variables, clases y componentes pertenecen al sitio, no a una página. El plugin debe funcionar con cualquier tema y con varias manos editando a la vez.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. Registros propios con historial** | Sobreviven al cambio de tema. Cada cambio se puede deshacer | Los colores del tema se importan aparte |
| B. Estilos globales de WordPress | Integrado con el editor nativo | Van atados al tema activo |
| C. Todo en un solo registro | Lo más simple | Dos ediciones a la vez se pisan |

## Decisión

Opción A.

- **Clases y componentes:** un registro por cada uno.
- **Variables:** un registro por colección (colores, tipografía, tamaños), para revertir juntos los cambios que van juntos.
- Todos usan las revisiones de WordPress y el mismo control de conflictos que las páginas.
- Las referencias usan un identificador propio, no el número de entrada de WordPress. Así se pueden exportar a otro sitio.

## Consecuencias

- Al instalar, el plugin ofrece importar los colores y fuentes del tema activo.
- Las variables se publican como variables CSS, y el tema o un plugin también puede usarlas.
- Un componente no puede contenerse a sí mismo. Se comprueba al guardar.
- Borrar algo en uso avisa de dónde se usa antes de seguir.
